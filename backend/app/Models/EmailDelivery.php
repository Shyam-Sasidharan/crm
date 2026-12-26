<?php

namespace App\Models;

use App\Enums\EmailDeliveryStatus;
use Illuminate\Database\Eloquent\Model;

class EmailDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'organization_id', 'type', 'recipient', 'status', 'error'];

    protected function casts(): array
    {
        return ['status' => EmailDeliveryStatus::class];
    }

    /** @return array{type: string, recipient: string, status: string, error: string|null, created_at: string|null} */
    public function summary(): array
    {
        return [
            'type' => $this->type,
            'recipient' => $this->recipient,
            'status' => $this->status->value,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
