<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class LeadImportBatch extends Model { protected $fillable=['organization_id','imported_by','original_filename','total_rows','valid_rows','imported_rows','updated_rows','duplicate_rows','failed_rows','status','temp_path','mapping','error_summary','started_at','completed_at']; protected function casts():array{return ['started_at'=>'datetime','completed_at'=>'datetime','mapping'=>'array'];} public function importer():BelongsTo{return $this->belongsTo(User::class,'imported_by');} public function errors():HasMany{return $this->hasMany(LeadImportError::class,'import_batch_id');} }
