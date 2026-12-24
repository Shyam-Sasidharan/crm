<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'group',
        'key',
        'value',
        'type',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function typedValue(): mixed
    {
        return match ($this->type) {
            'integer', 'int' => $this->value !== null ? (int) $this->value : null,
            'boolean', 'bool' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json', 'array' => $this->value !== null ? json_decode($this->value, true) : null,
            default => $this->value,
        };
    }
}
