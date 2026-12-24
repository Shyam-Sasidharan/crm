<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadSourceMetadata extends Model { protected $table='lead_source_metadata'; protected $fillable=['organization_id','lead_id','platform','campaign_id','campaign_name','ad_set_id','ad_set_name','ad_id','ad_name','form_id','form_name','original_submission_at','utm_source','utm_medium','utm_campaign','utm_content','utm_term','attribution_type','sanitized_metadata']; protected function casts():array{return ['original_submission_at'=>'datetime','sanitized_metadata'=>'array'];} }
