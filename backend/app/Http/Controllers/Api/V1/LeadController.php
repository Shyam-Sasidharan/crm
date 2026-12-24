<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadContactOutcome;
use App\Models\LeadInterest;
use App\Models\LeadNote;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OrganizationContext;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LeadController extends Controller
{
    public function __construct(private readonly OrganizationContext $orgContext, private readonly AuditLogger $audit) {}

    private function organizationId(User $actor): int
    {
        $id = $this->orgContext->id() ?? $actor->organization_id;
        abort_unless($id, 422, 'Select an organization before managing leads.');
        return (int) $id;
    }

    private function visible(Builder $query, User $actor, int $organizationId): Builder
    {
        $query->where('organization_id', $organizationId);
        if (! $actor->can('leads.view_all')) $query->where(fn (Builder $q) => $q->where('assigned_to', $actor->id)->orWhere('created_by', $actor->id));
        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */ $actor = $request->user(); abort_unless($actor->can('leads.view'), 403);
        $org = $this->organizationId($actor);
        $query = $this->visible(Lead::query()->with(['source','status','assignee','interests']), $actor, $org);
        if ($request->boolean('archived')) $query->whereNotNull('archived_at'); else $query->whereNull('archived_at');
        if ($search = trim((string) $request->input('search'))) $query->where(fn (Builder $q) => $q->where('lead_number','like',"%$search%")->orWhere('display_name','like',"%$search%")->orWhere('company_name','like',"%$search%")->orWhere('email','like',"%$search%")->orWhere('phone','like',"%$search%")->orWhere('city','like',"%$search%")->orWhere('external_lead_id','like',"%$search%"));
        foreach (['lead_source_id','lead_status_id','priority','interest_level','assigned_to','country_code','state','city','budget_currency'] as $field) if ($request->filled($field)) $query->where($field, $request->input($field));
        if ($request->filled('interest_id')) $query->whereHas('interests', fn (Builder $q) => $q->whereKey($request->input('interest_id'))->where('organization_id', $org));
        if ($request->boolean('unassigned')) $query->whereNull('assigned_to');
        if ($request->filled('from')) $query->whereDate('created_at','>=',$request->input('from'));
        if ($request->filled('to')) $query->whereDate('created_at','<=',$request->input('to'));
        if ($request->filled('created_from')) $query->whereDate('created_at','>=',$request->input('created_from'));
        if ($request->filled('created_to')) $query->whereDate('created_at','<=',$request->input('created_to'));
        if ($request->filled('contacted_from')) $query->whereDate('last_contacted_at','>=',$request->input('contacted_from'));
        if ($request->filled('contacted_to')) $query->whereDate('last_contacted_at','<=',$request->input('contacted_to'));
        if ($request->filled('budget_min')) $query->where('estimated_budget_max','>=',$request->input('budget_min'));
        if ($request->filled('budget_max')) $query->where('estimated_budget_min','<=',$request->input('budget_max'));
        $sort = in_array($request->input('sort'), ['created_at','display_name','priority','lead_number','last_contacted_at'], true) ? $request->input('sort') : 'created_at';
        $page = $query->orderBy($sort, $request->input('direction') === 'asc' ? 'asc' : 'desc')->paginate(min(max((int) $request->input('per_page', 20), 1), 100));
        return ApiResponse::paginated($page, $page->items(), 'Leads retrieved successfully.');
    }

    public function dashboard(Request $request): JsonResponse
    {
        /** @var User $actor */ $actor = $request->user(); abort_unless($actor->can('leads.view'), 403); $org = $this->organizationId($actor);
        $base = $this->visible(Lead::query()->whereNull('archived_at'), $actor, $org);
        if ($request->filled('from')) $base->whereDate('created_at','>=',$request->input('from'));
        if ($request->filled('to')) $base->whereDate('created_at','<=',$request->input('to'));
        $recent = (clone $base)->with(['source','status','assignee'])->latest()->limit(10)->get();
        $staff = (clone $base)->whereNotNull('assigned_to')->select('assigned_to',DB::raw('count(*) as assigned_leads'))->groupBy('assigned_to')->with('assignee')->get();
        return ApiResponse::success(['metrics'=>[
            'total_active'=>(clone $base)->count(),
            'new'=>(clone $base)->whereHas('status', fn($q)=>$q->where('slug','new'))->count(),
            'assigned'=>(clone $base)->whereNotNull('assigned_to')->count(),
            'qualified'=>(clone $base)->whereHas('status', fn($q)=>$q->where('lifecycle_category','qualified'))->count(),
            'unassigned'=>(clone $base)->whereNull('assigned_to')->count(),
            'disqualified'=>(clone $base)->whereHas('status', fn($q)=>$q->where('lifecycle_category','disqualified'))->count(),
        ], 'by_status'=>(clone $base)->select('lead_status_id', DB::raw('count(*) as total'))->groupBy('lead_status_id')->with('status')->get(), 'by_source'=>(clone $base)->select('lead_source_id', DB::raw('count(*) as total'))->groupBy('lead_source_id')->with('source')->get(), 'by_priority'=>(clone $base)->select('priority', DB::raw('count(*) as total'))->groupBy('priority')->get(), 'by_interest'=>(clone $base)->select('interest_level', DB::raw('count(*) as total'))->groupBy('interest_level')->get(), 'recent_leads'=>$recent, 'staff_performance'=>$staff], 'Lead dashboard retrieved.');
    }

    public function checkDuplicates(Request $request): JsonResponse
    {
        /** @var User $actor */ $actor = $request->user(); abort_unless($actor->can('leads.create'), 403); $org = $this->organizationId($actor);
        $email = $this->email($request->input('email')); $phone = $this->phone($request->input('phone'));
        $matches = $this->visible(Lead::query(), $actor, $org)->where(fn($q)=>$email ? $q->where('normalized_email',$email) : $q->whereRaw('1=0'))->orWhere(fn($q)=>$phone ? $q->where('normalized_phone',$phone)->where('organization_id',$org) : $q->whereRaw('1=0'))->limit(10)->get(['id','lead_number','display_name','company_name','email','phone']);
        return ApiResponse::success($matches, 'Duplicate check completed.');
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $actor */ $actor = $request->user(); abort_unless($actor->can('leads.create'), 403); $org = $this->organizationId($actor); $data = $this->validated($request);
        $lead = DB::transaction(function () use ($data, $actor, $org, $request) {
            $organization = Organization::query()->lockForUpdate()->findOrFail($org);
            $status = LeadStatus::query()->where('organization_id',$org)->where('is_active',true)->whereKey($data['lead_status_id'] ?? 0)->first() ?? LeadStatus::query()->where('organization_id',$org)->where('is_default',true)->firstOrFail();
            $source = LeadSource::query()->where('organization_id',$org)->where('is_active',true)->whereKey($data['lead_source_id'] ?? 0)->firstOrFail();
            $number = 'LD-'.now()->format('Y').'-'.str_pad((string) ((int) Lead::query()->where('organization_id',$org)->whereYear('created_at',now()->year)->count()+1), 6, '0', STR_PAD_LEFT);
            while (Lead::query()->where('organization_id',$org)->where('lead_number',$number)->exists()) $number = 'LD-'.now()->format('Y').'-'.str_pad((string) random_int(1,999999), 6, '0', STR_PAD_LEFT);
            $lead = Lead::query()->create([...$data,'organization_id'=>$organization->id,'lead_number'=>$number,'lead_source_id'=>$source->id,'lead_status_id'=>$status->id,'display_name'=>$data['display_name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')),'normalized_email'=>$this->email($data['email'] ?? null),'normalized_phone'=>$this->phone($data['phone'] ?? null),'created_by'=>$actor->id,'updated_by'=>$actor->id]);
            if (!empty($data['interest_ids'])) $lead->interests()->sync(LeadInterest::query()->where('organization_id',$org)->whereIn('id',$data['interest_ids'])->pluck('id'));
            if (!empty($data['initial_note'])) LeadNote::query()->create(['organization_id'=>$org,'lead_id'=>$lead->id,'user_id'=>$actor->id,'content'=>strip_tags(trim($data['initial_note']))]);
            $this->audit->log(AuditAction::LeadCreated,$actor,$lead,newValues:['lead_number'=>$lead->lead_number,'display_name'=>$lead->display_name],organizationId:$org,request:$request);
            return $lead->load(['source','status','assignee','interests','notes']);
        });
        return ApiResponse::created($lead, 'Lead created successfully.');
    }

    public function show(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); return ApiResponse::success($lead->load(['source','status','assignee','interests','notes.user','assignments','statusHistory','sourceMetadata','contactOutcomes']), 'Lead retrieved successfully.'); }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($request,$lead); /** @var User $actor */ $actor=$request->user(); abort_unless($actor->can('leads.update'),403); $data=$this->validated($request,true); $old=$lead->only(array_keys($data));
        if (isset($data['lead_source_id'])) abort_unless(LeadSource::query()->where('organization_id',$lead->organization_id)->where('is_active',true)->whereKey($data['lead_source_id'])->exists(),422,'Invalid lead source.');
        if (isset($data['lead_status_id'])) abort_unless(LeadStatus::query()->where('organization_id',$lead->organization_id)->where('is_active',true)->whereKey($data['lead_status_id'])->exists(),422,'Invalid lead status.');
        $data['normalized_email']=$this->email($data['email']??$lead->email); $data['normalized_phone']=$this->phone($data['phone']??$lead->phone); $data['updated_by']=$actor->id; $lead->fill($data)->save(); if(array_key_exists('interest_ids',$data)) $lead->interests()->sync(LeadInterest::query()->where('organization_id',$lead->organization_id)->whereIn('id',$data['interest_ids'])->pluck('id')); $this->audit->log(AuditAction::LeadUpdated,$actor,$lead,oldValues:$old,newValues:$lead->only(array_keys($data)),request:$request); return ApiResponse::success($lead->fresh(['source','status','assignee','interests']),'Lead updated successfully.');
    }

    public function assign(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($request,$lead); /** @var User $actor */ $actor=$request->user(); abort_unless($actor->can('leads.assign'),403); $org=$lead->organization_id; $user=User::query()->where('organization_id',$org)->where('status','active')->findOrFail($request->input('assigned_to')); $old=$lead->assigned_to;
        DB::transaction(function()use($lead,$user,$actor,$request,$org){$lead->refresh(); LeadAssignment::query()->create(['organization_id'=>$org,'lead_id'=>$lead->id,'previous_user_id'=>$lead->assigned_to,'assigned_user_id'=>$user->id,'assigned_by'=>$actor->id,'assignment_reason'=>$request->input('reason'),'assigned_at'=>now()]); $lead->update(['assigned_to'=>$user->id,'assigned_by'=>$actor->id,'assigned_at'=>now(),'updated_by'=>$actor->id]); $this->audit->log(AuditAction::LeadAssigned,$actor,$lead,newValues:['assigned_to'=>$user->id,'reason'=>$request->input('reason')],request:$request);});
        return ApiResponse::success($lead->fresh(['assignee']),'Lead assigned successfully.');
    }

    public function status(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.change_status'),403);$status=LeadStatus::query()->where('organization_id',$lead->organization_id)->where('is_active',true)->findOrFail($request->input('lead_status_id'));$old=$lead->lead_status_id; if($status->lifecycle_category==='disqualified')abort_unless($request->filled('disqualification_reason_id'),422,'A disqualification reason is required.');$lead->update(['lead_status_id'=>$status->id,'disqualification_reason_id'=>$request->input('disqualification_reason_id'),'disqualification_notes'=>$request->input('disqualification_notes'),'updated_by'=>$actor->id]);$lead->statusHistory()->create(['organization_id'=>$lead->organization_id,'previous_status_id'=>$old,'new_status_id'=>$status->id,'changed_by'=>$actor->id,'change_reason'=>$request->input('reason'),'notes'=>$request->input('notes'),'created_at'=>now()]);$this->audit->log(AuditAction::LeadStatusChanged,$actor,$lead,oldValues:['lead_status_id'=>$old],newValues:['lead_status_id'=>$status->id,'reason'=>$request->input('reason')],request:$request);return ApiResponse::success($lead->fresh(['status']),'Lead status updated successfully.'); }

    public function priority(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.change_priority'),403);$request->validate(['priority'=>'required|in:low,medium,high,urgent']);$old=$lead->priority;$lead->update(['priority'=>$request->priority,'updated_by'=>$actor->id]);$this->audit->log(AuditAction::LeadPriorityChanged,$actor,$lead,oldValues:['priority'=>$old],newValues:['priority'=>$lead->priority],request:$request);return ApiResponse::success($lead->fresh(),'Lead priority updated successfully.'); }

    public function qualification(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.qualify'),403);$data=$request->validate(['qualification_score'=>'nullable|integer|min:0|max:100','requirement_summary'=>'nullable|string|max:10000','estimated_budget_min'=>'nullable|numeric|min:0','estimated_budget_max'=>'nullable|numeric|min:0|gte:estimated_budget_min','budget_currency'=>'nullable|string|size:3','expected_start_date'=>'nullable|date','expected_completion_date'=>'nullable|date|after_or_equal:expected_start_date','decision_maker'=>'nullable|string|max:180']);$data['updated_by']=$actor->id;$lead->update($data);$this->audit->log(AuditAction::LeadQualificationChanged,$actor,$lead,newValues:$data,request:$request);return ApiResponse::success($lead->fresh(),'Lead qualification updated successfully.'); }

    public function archive(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.archive'),403);$lead->update(['archived_at'=>now(),'archived_by'=>$actor->id]);$this->audit->log(AuditAction::LeadArchived,$actor,$lead,request:$request);return ApiResponse::success(null,'Lead archived successfully.'); }
    public function restore(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.archive'),403);$lead->update(['archived_at'=>null,'archived_by'=>null,'updated_by'=>$actor->id]);$this->audit->log(AuditAction::LeadRestored,$actor,$lead,request:$request);return ApiResponse::success($lead->fresh(),'Lead restored successfully.'); }
    public function notes(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead);return ApiResponse::success($lead->notes()->with('user')->latest()->get(),'Lead notes retrieved successfully.'); }
    public function addNote(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.notes'),403);$data=$request->validate(['content'=>'required|string|max:10000']);$note=$lead->notes()->create(['organization_id'=>$lead->organization_id,'user_id'=>$actor->id,'content'=>strip_tags($data['content'])]);$this->audit->log(AuditAction::LeadNoteCreated,$actor,$lead,newValues:['note_id'=>$note->id],request:$request);return ApiResponse::created($note->load('user'),'Lead note added successfully.'); }
    public function contactOutcome(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead); /** @var User $actor */$actor=$request->user();abort_unless($actor->can('leads.contact_outcomes'),403);$data=$request->validate(['outcome'=>'required|in:contacted_successfully,not_reachable,no_response,callback_requested,interested,not_interested,requirement_collected','notes'=>'nullable|string|max:10000','contacted_at'=>'nullable|date']);$outcome=$lead->contactOutcomes()->create(['organization_id'=>$lead->organization_id,'user_id'=>$actor->id,'outcome'=>$data['outcome'],'notes'=>isset($data['notes'])?strip_tags($data['notes']):null,'contacted_at'=>$data['contacted_at']??now()]);$lead->update(['first_contacted_at'=>$lead->first_contacted_at??$outcome->contacted_at,'last_contacted_at'=>$outcome->contacted_at,'updated_by'=>$actor->id]);$this->audit->log(AuditAction::LeadContactRecorded,$actor,$lead,newValues:['outcome'=>$outcome->outcome],request:$request);return ApiResponse::created($outcome,'Contact outcome recorded successfully.'); }
    public function history(Request $request, Lead $lead): JsonResponse { $this->authorizeLead($request,$lead);return ApiResponse::success(['status_history'=>$lead->statusHistory()->latest('created_at')->get(),'assignments'=>$lead->assignments()->latest('assigned_at')->get(),'audit'=>\App\Models\AuditLog::query()->where('subject_type','lead')->where('subject_id',$lead->id)->latest()->get()],'Lead history retrieved successfully.'); }

    public function bulk(Request $request, string $operation): JsonResponse
    {
        /** @var User $actor */ $actor=$request->user(); abort_unless($actor->can('leads.bulk'),403); $data=$request->validate(['lead_ids'=>'required|array|min:1|max:500','lead_ids.*'=>'integer','assigned_to'=>'nullable|integer','lead_status_id'=>'nullable|integer','priority'=>'nullable|in:low,medium,high,urgent']); $org=$this->organizationId($actor); $leads=$this->visible(Lead::query()->whereIn('id',$data['lead_ids']),$actor,$org)->get();
        DB::transaction(function()use($operation,$leads,$data,$actor,$request,$org){foreach($leads as $lead){if($operation==='assign'){ $user=User::query()->where('organization_id',$org)->where('status','active')->findOrFail($data['assigned_to']); LeadAssignment::query()->create(['organization_id'=>$org,'lead_id'=>$lead->id,'previous_user_id'=>$lead->assigned_to,'assigned_user_id'=>$user->id,'assigned_by'=>$actor->id,'assignment_reason'=>'Bulk assignment','assigned_at'=>now()]);$lead->update(['assigned_to'=>$user->id,'assigned_by'=>$actor->id,'assigned_at'=>now()]); } elseif($operation==='status'){ $status=LeadStatus::query()->where('organization_id',$org)->findOrFail($data['lead_status_id']);$old=$lead->lead_status_id;$lead->update(['lead_status_id'=>$status->id]);$lead->statusHistory()->create(['organization_id'=>$org,'previous_status_id'=>$old,'new_status_id'=>$status->id,'changed_by'=>$actor->id,'change_reason'=>'Bulk status update','created_at'=>now()]); } elseif($operation==='priority') $lead->update(['priority'=>$data['priority']]); elseif($operation==='archive')$lead->update(['archived_at'=>now(),'archived_by'=>$actor->id]); }$this->audit->log(AuditAction::LeadBulkOperation,$actor,null,newValues:['operation'=>$operation,'count'=>$leads->count()],organizationId:$org,request:$request);}); return ApiResponse::success(['affected'=>$leads->count()],'Bulk lead operation completed.');
    }

    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        /** @var User $actor */ $actor=$request->user();abort_unless($actor->can('leads.export'),403);$org=$this->organizationId($actor);$query=$this->visible(Lead::query()->with(['source','status','assignee']),$actor,$org);if($request->filled('ids'))$query->whereIn('id',(array)$request->input('ids'));$leads=$query->whereNull('archived_at')->cursor();$this->audit->log(AuditAction::LeadExported,$actor,null,newValues:['organization_id'=>$org,'format'=>$request->input('format','csv')],organizationId:$org,request:$request);$headers=['lead_number','display_name','company_name','email','phone','source','status','priority','assigned_to','external_lead_id'];if($request->input('format')==='xlsx')return response()->streamDownload(function()use($leads,$headers){$book=new Spreadsheet();$sheet=$book->getActiveSheet();$sheet->fromArray([$headers]);$row=2;foreach($leads as $lead){$sheet->fromArray([array_map(fn($value)=>$this->safeSpreadsheetValue($value),[$lead->lead_number,$lead->display_name,$lead->company_name,$lead->email,$lead->phone,$lead->source?->name,$lead->status?->name,$lead->priority,$lead->assignee?->name,$lead->external_lead_id])],null,'A'.$row++);} (new Xlsx($book))->save('php://output');},'leads-'.now()->format('Ymd-His').'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);return response()->streamDownload(function()use($leads,$headers){$out=fopen('php://output','w');fputcsv($out,$headers);foreach($leads as $lead)fputcsv($out,array_map(fn($value)=>$this->safeSpreadsheetValue($value),[$lead->lead_number,$lead->display_name,$lead->company_name,$lead->email,$lead->phone,$lead->source?->name,$lead->status?->name,$lead->priority,$lead->assignee?->name,$lead->external_lead_id]));fclose($out);},'leads-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv']);
    }

    private function safeSpreadsheetValue(mixed $value): mixed { if (! is_string($value)) return $value; return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value; }

    private function authorizeLead(Request $request, Lead $lead): void { /** @var User $actor */$actor=$request->user();abort_unless($lead->organization_id===$this->organizationId($actor),404);abort_unless($actor->can('leads.view') && ($actor->can('leads.view_all') || $lead->assigned_to===$actor->id || $lead->created_by===$actor->id),403,'You do not have access to this lead.'); }
    private function validated(Request $request, bool $partial=false): array { $rules=['first_name'=>'nullable|string|max:120','last_name'=>'nullable|string|max:120','display_name'=>'nullable|string|max:240','company_name'=>'nullable|string|max:180','designation'=>'nullable|string|max:160','email'=>'nullable|email|max:255','phone'=>'nullable|string|max:50','alternate_phone'=>'nullable|string|max:50','whatsapp_number'=>'nullable|string|max:50','website'=>'nullable|url|max:255','business_type'=>'nullable|string|max:120','industry'=>'nullable|string|max:120','address'=>'nullable|string|max:5000','city'=>'nullable|string|max:120','state'=>'nullable|string|max:120','country_code'=>'nullable|string|size:2','postal_code'=>'nullable|string|max:30','preferred_language'=>'nullable|string|max:20','preferred_contact_method'=>'nullable|string|max:30','lead_source_id'=>'nullable|integer','lead_status_id'=>'nullable|integer','priority'=>'nullable|in:low,medium,high,urgent','interest_level'=>'nullable|in:cold,warm,hot,unknown','interest_ids'=>'nullable|array','interest_ids.*'=>'integer','requirement_summary'=>'nullable|string|max:10000','estimated_budget_min'=>'nullable|numeric|min:0','estimated_budget_max'=>'nullable|numeric|min:0|gte:estimated_budget_min','budget_currency'=>'nullable|string|size:3','expected_start_date'=>'nullable|date','expected_completion_date'=>'nullable|date|after_or_equal:expected_start_date','decision_maker'=>'nullable|string|max:180','external_source'=>'nullable|string|max:80','external_lead_id'=>'nullable|string|max:180','initial_note'=>'nullable|string|max:10000']; if(!$partial){$rules['display_name']='nullable|string|max:240';$rules['lead_source_id']='required|integer';}return $request->validate($rules); }
    private function email(?string $value): ?string { return $value ? mb_strtolower(trim($value)) : null; }
    private function phone(?string $value): ?string { if(!$value)return null; $value=trim($value); $prefix=str_starts_with($value,'+')?'+':''; return $prefix.preg_replace('/\D+/','',$value); }
}
