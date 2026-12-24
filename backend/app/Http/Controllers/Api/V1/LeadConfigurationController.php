<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LeadDisqualificationReason;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Services\AuditLogger;
use App\Services\OrganizationContext;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LeadConfigurationController extends Controller
{
    public function __construct(private readonly OrganizationContext $context, private readonly AuditLogger $audit) {}
    private function org(Request $request): int { return (int) ($this->context->id() ?? $request->user()->organization_id); }
    private function list(Request $request, string $type): JsonResponse { abort_unless($request->user()->can('leads.view'),403); $model=$this->model($type); return ApiResponse::success($model::query()->where('organization_id',$this->org($request))->withCount('leads')->orderBy('sort_order')->orderBy('name')->get(),'Lead configuration retrieved.'); }
    public function sources(Request $request): JsonResponse{return $this->list($request,'source');}
    public function statuses(Request $request): JsonResponse{return $this->list($request,'status');}
    public function interests(Request $request): JsonResponse{return $this->list($request,'interest');}
    public function reasons(Request $request): JsonResponse{return $this->list($request,'reason');}
    public function store(Request $request, string $type): JsonResponse { $actor=$request->user();abort_unless($actor->can('leads.configuration'),403);$data=$request->validate(['name'=>'required|string|max:120','description'=>'nullable|string|max:1000','color'=>'nullable|string|max:20','sort_order'=>'nullable|integer|min:0','lifecycle_category'=>'nullable|in:new,open,qualified,on_hold,disqualified']);$model=$this->model($type);$org=$this->org($request);$item=$model::query()->create([...$data,'organization_id'=>$org,'slug'=>Str::slug($data['name']),'is_active'=>true,'is_system'=>false,'is_default'=>false]);$this->audit->log($this->action($type),$actor,$item,newValues:['name'=>$item->name],organizationId:$org,request:$request);return ApiResponse::created($item,'Lead configuration created.'); }
    public function update(Request $request, string $type, int $id): JsonResponse { $actor=$request->user();abort_unless($actor->can('leads.configuration'),403);$model=$this->model($type);$item=$model::query()->where('organization_id',$this->org($request))->findOrFail($id);$data=$request->validate(['name'=>'sometimes|required|string|max:120','description'=>'nullable|string|max:1000','color'=>'nullable|string|max:20','sort_order'=>'nullable|integer|min:0','is_active'=>'sometimes|boolean','lifecycle_category'=>'nullable|in:new,open,qualified,on_hold,disqualified']);if($item->is_system && array_key_exists('is_active',$data)&&!$data['is_active'])abort(409,'System lead configuration cannot be deactivated.');if(isset($data['name']))$data['slug']=Str::slug($data['name']);$item->update($data);$this->audit->log($this->action($type),$actor,$item,newValues:$data,organizationId:$item->organization_id,request:$request);return ApiResponse::success($item,'Lead configuration updated.'); }
    private function model(string $type): string { return match($type){'source'=>LeadSource::class,'status'=>LeadStatus::class,'interest'=>LeadInterest::class,'reason'=>LeadDisqualificationReason::class,default=>abort(404)}; }
    private function action(string $type): AuditAction { return match($type){'source'=>AuditAction::LeadSourceUpdated,'status'=>AuditAction::LeadStatusConfigUpdated,default=>AuditAction::LeadInterestUpdated}; }
}
