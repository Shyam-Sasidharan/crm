<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class LeadNote extends Model { protected $fillable=['organization_id','lead_id','user_id','content']; public function user():BelongsTo{return $this->belongsTo(User::class);} }
