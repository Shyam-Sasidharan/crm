<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadImportError extends Model { public $timestamps=false; protected $fillable=['organization_id','import_batch_id','row_number','error_message','sanitized_row_data','created_at']; protected function casts():array{return ['sanitized_row_data'=>'array','created_at'=>'datetime'];} }
