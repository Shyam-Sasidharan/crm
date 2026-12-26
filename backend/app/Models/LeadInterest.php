<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class LeadInterest extends Model { protected $fillable=['organization_id','name','slug','description','color','is_active','sort_order']; protected function casts():array{return ['is_active'=>'boolean'];} public function organization():BelongsTo{return $this->belongsTo(Organization::class);} public function leads():BelongsToMany{return $this->belongsToMany(Lead::class,'lead_interest_assignments');} }
