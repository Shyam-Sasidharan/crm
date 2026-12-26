<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id','lead_number','first_name','last_name','display_name','company_name','designation','email','normalized_email','phone','normalized_phone','alternate_phone','whatsapp_number','website','business_type','industry','address','city','state','country_code','postal_code','preferred_language','preferred_contact_method','lead_source_id','lead_status_id','priority','interest_level','qualification_score','assigned_to','assigned_by','assigned_at','created_by','updated_by','requirement_summary','estimated_budget_min','estimated_budget_max','budget_currency','expected_start_date','expected_completion_date','decision_maker','external_source','external_lead_id','first_contacted_at','last_contacted_at','disqualification_reason_id','disqualification_notes','archived_at','archived_by',
    ];

    protected function casts(): array
    {
        return ['assigned_at'=>'datetime','expected_start_date'=>'date','expected_completion_date'=>'date','first_contacted_at'=>'datetime','last_contacted_at'=>'datetime','archived_at'=>'datetime','estimated_budget_min'=>'decimal:2','estimated_budget_max'=>'decimal:2','qualification_score'=>'integer'];
    }

    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    public function source(): BelongsTo { return $this->belongsTo(LeadSource::class, 'lead_source_id'); }
    public function status(): BelongsTo { return $this->belongsTo(LeadStatus::class, 'lead_status_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function disqualificationReason(): BelongsTo { return $this->belongsTo(LeadDisqualificationReason::class, 'disqualification_reason_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function interests(): BelongsToMany { return $this->belongsToMany(LeadInterest::class, 'lead_interest_assignments')->withTimestamps(); }
    public function assignments(): HasMany { return $this->hasMany(LeadAssignment::class); }
    public function statusHistory(): HasMany { return $this->hasMany(LeadStatusHistory::class); }
    public function notes(): HasMany { return $this->hasMany(LeadNote::class); }
    public function sourceMetadata(): HasMany { return $this->hasMany(LeadSourceMetadata::class); }
    public function contactOutcomes(): HasMany { return $this->hasMany(LeadContactOutcome::class); }
    public function scopeForOrganization(Builder $query, int $organizationId): Builder { return $query->where('organization_id', $organizationId); }
    public function scopeActive(Builder $query): Builder { return $query->whereNull('archived_at'); }
}
