<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class LeadDisqualificationReason extends Model { protected $fillable=['organization_id','name','slug','description','color','is_active','sort_order']; protected function casts():array{return ['is_active'=>'boolean'];} public function leads():HasMany{return $this->hasMany(Lead::class,'disqualification_reason_id');} }
