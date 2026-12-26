<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class LeadAssignment extends Model { public $timestamps=false; protected $fillable=['organization_id','lead_id','previous_user_id','assigned_user_id','assigned_by','assignment_reason','assigned_at']; protected function casts():array{return ['assigned_at'=>'datetime'];} public function previousUser():BelongsTo{return $this->belongsTo(User::class,'previous_user_id');} public function assignedUser():BelongsTo{return $this->belongsTo(User::class,'assigned_user_id');} public function assigner():BelongsTo{return $this->belongsTo(User::class,'assigned_by');} }
