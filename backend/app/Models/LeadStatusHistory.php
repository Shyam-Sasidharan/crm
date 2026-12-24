<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadStatusHistory extends Model { protected $table='lead_status_history'; public $timestamps=false; protected $fillable=['organization_id','lead_id','previous_status_id','new_status_id','changed_by','change_reason','notes','created_at']; protected function casts():array{return ['created_at'=>'datetime'];} }
