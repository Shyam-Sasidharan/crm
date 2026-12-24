<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadImportBatch extends Model { protected $fillable=['organization_id','imported_by','original_filename','total_rows','valid_rows','imported_rows','duplicate_rows','failed_rows','status','error_summary','started_at','completed_at']; protected function casts():array{return ['started_at'=>'datetime','completed_at'=>'datetime'];} }
