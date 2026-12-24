<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class LeadSource extends Model { protected $fillable=['organization_id','name','slug','description','source_type','color','is_active','sort_order','created_by']; protected function casts(): array{return ['is_active'=>'boolean'];} public function organization():BelongsTo{return $this->belongsTo(Organization::class);} public function leads():HasMany{return $this->hasMany(Lead::class,'lead_source_id');} }
