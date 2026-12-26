<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The CRM's one outgoing mail server. Read it through App\Services\Mail\MailSettings. */
class MailSetting extends Model
{
    protected $fillable = [
        'enabled', 'provider', 'host', 'port', 'username', 'password', 'encryption',
        'from_address', 'from_name', 'test_recipient', 'updated_by',
    ];

    protected $hidden = ['password'];

    /** Checks the stored value without decrypting it. */
    public function hasPassword(): bool
    {
        return $this->getRawOriginal('password') !== null;
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'port' => 'integer',
            'password' => 'encrypted',
            'last_tested_at' => 'datetime',
        ];
    }
}
