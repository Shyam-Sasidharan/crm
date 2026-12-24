<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadImportError;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Services\AuditLogger;
use App\Services\OrganizationContext;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LeadImportController extends Controller
{
    public function __construct(private readonly OrganizationContext $context, private readonly AuditLogger $audit) {}
    private function org(Request $request): int { return (int)($this->context->id() ?? $request->user()->organization_id); }
    private function allowed(Request $request, string $permission): int { abort_unless($request->user()->can($permission),403); return $this->org($request); }

    public function preview(Request $request): JsonResponse
    {
        $org=$this->allowed($request,'leads.import'); $request->validate(['file'=>'required|file|mimes:csv,txt,xlsx|max:10240']); $file=$request->file('file');
        $path=$file->store('imports','local'); $rows=$this->rows(Storage::disk('local')->path($path)); $headers=array_keys($rows[0]??[]); $mapping=$this->suggestMapping($headers); $valid=0;$invalid=0;$duplicates=0;$errors=[];
        foreach($rows as $index=>$row){$error=$this->rowError($row,$org);if($error){$invalid++;$errors[]=['row'=>$index+2,'error'=>$error];}else{$valid++;if($this->duplicate($row,$org))$duplicates++;}}
        $batch=LeadImportBatch::query()->create(['organization_id'=>$org,'imported_by'=>$request->user()->id,'original_filename'=>$file->getClientOriginalName(),'total_rows'=>count($rows),'valid_rows'=>$valid,'duplicate_rows'=>$duplicates,'failed_rows'=>$invalid,'status'=>'previewed','temp_path'=>$path,'mapping'=>$mapping,'error_summary'=>json_encode(['errors'=>array_slice($errors,0,100)])]);
        return ApiResponse::success(['batch_id'=>$batch->id,'headers'=>$headers,'mapping'=>$mapping,'sample'=>array_slice($rows,0,10),'total_rows'=>count($rows),'valid_rows'=>$valid,'invalid_rows'=>$invalid,'possible_duplicates'=>$duplicates],'Import preview generated.');
    }

    public function confirm(Request $request): JsonResponse
    {
        $org=$this->allowed($request,'leads.import'); $data=$request->validate(['batch_id'=>'required|integer','duplicate_policy'=>'nullable|in:skip,update,create','mapping'=>'nullable|array']); $claimed=LeadImportBatch::query()->where('organization_id',$org)->whereKey($data['batch_id'])->whereIn('status',['previewed','validated'])->update(['status'=>'processing','started_at'=>now()]); abort_unless($claimed===1,409,'This import has already been processed.'); $batch=LeadImportBatch::query()->where('organization_id',$org)->findOrFail($data['batch_id']); abort_unless($batch->temp_path && Storage::disk('local')->exists($batch->temp_path),410,'The import file is no longer available.'); $mapping=$data['mapping']??$batch->mapping??[]; $rows=$this->rows(Storage::disk('local')->path($batch->temp_path)); $policy=$data['duplicate_policy']??'skip'; $batch->update(['mapping'=>$mapping]); $imported=0;$updated=0;$skipped=0;$failed=0;
        DB::transaction(function()use($rows,$mapping,$policy,$org,$request,$batch,&$imported,&$updated,&$skipped,&$failed){foreach($rows as $index=>$row){$mapped=$this->mapRow($row,$mapping);$error=$this->rowError($mapped,$org);if($error){$failed++;LeadImportError::query()->create(['organization_id'=>$org,'import_batch_id'=>$batch->id,'row_number'=>$index+2,'error_message'=>$error,'sanitized_row_data'=>$this->safeRow($row),'created_at'=>now()]);continue;}$existing=$this->duplicate($mapped,$org);if($existing&&$policy==='skip'){$skipped++;continue;}if($existing&&$policy==='update'){ $existing->fill($this->nonEmpty($mapped));$existing->save();$updated++;continue;}if($existing&&$policy==='create'&&!$request->user()->can('leads.override_duplicates')){ $skipped++;continue;}$lead=$this->createLead($mapped,$org,$request->user()->id);$imported++;} });
        $batch->update(['status'=>'completed','imported_rows'=>$imported,'updated_rows'=>$updated,'duplicate_rows'=>$skipped,'failed_rows'=>$failed,'completed_at'=>now()]); if($batch->temp_path)Storage::disk('local')->delete($batch->temp_path);$this->audit->log(AuditAction::LeadImported,$request->user(),$batch,newValues:['imported'=>$imported,'updated'=>$updated,'skipped'=>$skipped,'failed'=>$failed],organizationId:$org,request:$request);return ApiResponse::success(['batch_id'=>$batch->id,'imported'=>$imported,'updated'=>$updated,'skipped'=>$skipped,'failed'=>$failed],'Lead import completed.');
    }

    public function history(Request $request): JsonResponse { $org=$this->allowed($request,'leads.import');return ApiResponse::success(LeadImportBatch::query()->where('organization_id',$org)->with('importer')->latest()->paginate(20),'Import history retrieved.'); }
    public function errors(Request $request, LeadImportBatch $batch): JsonResponse { $org=$this->allowed($request,'leads.import');abort_unless($batch->organization_id===$org,404);return ApiResponse::success($batch->errors()->latest()->paginate(100),'Import errors retrieved.'); }
    public function template(string $format): \Symfony\Component\HttpFoundation\Response { abort_unless(in_array($format,['csv','xlsx'],true),404);$headers=['full_name','email','phone_number','company_name','city','country_code','lead_source','campaign_name','external_lead_id','requirement_summary'];$sample=['Synthetic Example','example@example.test','+919000000000','Example Company','Bengaluru','IN','Website Enquiry','Example Campaign','synthetic-001','Example requirement'];if($format==='csv')return response()->streamDownload(function()use($headers,$sample){$out=fopen('php://output','w');fputcsv($out,$headers);fputcsv($out,$sample);fclose($out);},'lead-import-template.csv',['Content-Type'=>'text/csv']);$sheet=(new Spreadsheet())->getActiveSheet();$sheet->fromArray([$headers,$sample]);$writer=new Xlsx($sheet->getParent());return response()->streamDownload(fn()=>$writer->save('php://output'),'lead-import-template.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']); }
    private function rows(string $path): array { if(strtolower(pathinfo($path,PATHINFO_EXTENSION))==='csv'||strtolower(pathinfo($path,PATHINFO_EXTENSION))==='txt'){ $handle=fopen($path,'rb');$header=fgetcsv($handle);$headers=array_map(fn($v)=>strtolower(trim((string)$v)), $header?:[]);$out=[];while(($values=fgetcsv($handle))!==false){$item=[];foreach($headers as $i=>$header)if($header!=='')$item[$header]=(string)($values[$i]??'');if(count(array_filter($item,fn($v)=>trim($v)!=='')))$out[]=$item;}fclose($handle);return $out;} $sheet=IOFactory::load($path)->getActiveSheet();$raw=$sheet->toArray(null,true,true,true);$headers=array_map(fn($v)=>strtolower(trim((string)$v)),array_shift($raw)??[]);$out=[];foreach($raw as $row){$values=array_values($row);$item=[];foreach($headers as $i=>$header)if($header!=='')$item[$header]=(string)($values[$i]??'');if(count(array_filter($item,fn($v)=>trim($v)!=='')))$out[]=$item;}return $out; }
    private function suggestMapping(array $headers): array { $map=[];$aliases=['full_name'=>'display_name','name'=>'display_name','email'=>'email','phone_number'=>'phone','phone'=>'phone','company_name'=>'company_name','city'=>'city','state'=>'state','country_code'=>'country_code','lead_source'=>'lead_source_name','campaign_name'=>'campaign_name','external_lead_id'=>'external_lead_id','id'=>'external_lead_id','created_time'=>'original_submission_at','requirement'=>'requirement_summary','requirement_summary'=>'requirement_summary'];foreach($headers as $header)if(isset($aliases[$header]))$map[$header]=$aliases[$header];return $map; }
    private function mapRow(array $row,array $mapping):array{$out=[];foreach($row as $key=>$value)$out[$mapping[$key]??$key]=trim((string)$value);if(isset($out['full_name'])&&!isset($out['display_name']))$out['display_name']=$out['full_name'];if(isset($out['phone_number'])&&!isset($out['phone']))$out['phone']=$out['phone_number'];return $out;}
    private function rowError(array $row,int $org):?string {if(empty($row['display_name'])&&!empty($row['full_name']))$row['display_name']=$row['full_name'];if(empty($row['display_name'])&&!empty($row['company_name']))$row['display_name']=$row['company_name'];if(empty($row['display_name']))return 'A name or company is required.';if(empty($row['email'])&&empty($row['phone'])&&empty($row['phone_number']))return 'An email or phone is required.';if(!empty($row['email'])&&!filter_var($row['email'],FILTER_VALIDATE_EMAIL))return 'Invalid email address.';return null;}
    private function duplicate(array $row,int $org):?Lead{$email=!empty($row['email'])?strtolower(trim($row['email'])):null;$phone=!empty($row['phone'])?'+'.preg_replace('/\D+/','',$row['phone']):null;$query=Lead::query()->where('organization_id',$org);if($email)$query->where('normalized_email',$email);elseif($phone)$query->where('normalized_phone',$phone);elseif(!empty($row['external_lead_id']))$query->where('external_lead_id',$row['external_lead_id']);else return null;return $query->first();}
    private function createLead(array $row,int $org,int $userId):Lead{$source=LeadSource::query()->where('organization_id',$org)->where('is_active',true)->where('name',$row['lead_source_name']??'Manual Entry')->first()??LeadSource::query()->where('organization_id',$org)->where('is_active',true)->firstOrFail();$status=LeadStatus::query()->where('organization_id',$org)->where('is_default',true)->firstOrFail();$lead=Lead::query()->create(['organization_id'=>$org,'lead_number'=>'LD-'.now()->format('Y').'-'.str_pad((string)(Lead::query()->where('organization_id',$org)->count()+1),6,'0',STR_PAD_LEFT),'display_name'=>$row['display_name']??$row['company_name'],'company_name'=>$row['company_name']??null,'email'=>$row['email']??null,'normalized_email'=>!empty($row['email'])?strtolower(trim($row['email'])):null,'phone'=>$row['phone']??null,'normalized_phone'=>!empty($row['phone'])?'+'.preg_replace('/\D+/','',$row['phone']):null,'city'=>$row['city']??null,'state'=>$row['state']??null,'country_code'=>$row['country_code']??null,'requirement_summary'=>$row['requirement_summary']??null,'external_lead_id'=>$row['external_lead_id']??null,'lead_source_id'=>$source->id,'lead_status_id'=>$status->id,'created_by'=>$userId,'updated_by'=>$userId]);return $lead;}
    private function nonEmpty(array $row):array{return array_filter($row,fn($v)=>$v!==null&&$v!=='');}
    private function safeRow(array $row):array{return array_map(fn($v)=>is_string($v)?mb_substr($v,0,500):$v,$row);}
}
