<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadNote extends Model { protected $fillable=['organization_id','lead_id','user_id','content']; }
