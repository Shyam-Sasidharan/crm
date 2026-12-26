<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class LeadStatusHistory extends Model { protected $table='lead_status_history'; public $timestamps=false; protected $fillable=['organization_id','lead_id','previous_status_id','new_status_id','changed_by','change_reason','notes','created_at']; protected function casts():array{return ['created_at'=>'datetime'];} public function previousStatus():BelongsTo{return $this->belongsTo(LeadStatus::class,'previous_status_id');} public function newStatus():BelongsTo{return $this->belongsTo(LeadStatus::class,'new_status_id');} public function changer():BelongsTo{return $this->belongsTo(User::class,'changed_by');} }
