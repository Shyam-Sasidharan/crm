<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadContactOutcome extends Model { protected $fillable=['organization_id','lead_id','user_id','outcome','notes','contacted_at']; protected function casts():array{return ['contacted_at'=>'datetime'];} }
