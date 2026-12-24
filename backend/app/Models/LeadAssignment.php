<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadAssignment extends Model { public $timestamps=false; protected $fillable=['organization_id','lead_id','previous_user_id','assigned_user_id','assigned_by','assignment_reason','assigned_at']; protected function casts():array{return ['assigned_at'=>'datetime'];} }
