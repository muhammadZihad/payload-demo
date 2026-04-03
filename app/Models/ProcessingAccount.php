<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProcessingAccount extends Model
{
    /** @use HasFactory<\Database\Factories\ProcessingAccountFactory> */
    use HasFactory;

    public const STATUS_NOT_STARTED = 'not_started';
    public const STATUS_INCOMPLETE = 'incomplete';
    public const STATUS_PENDING = 'pending_verification';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_RESTRICTED = 'restricted';

    protected $fillable = [
        'provider',
        'status',
        'payload_account_id',
        'onboarding_url',
        'verified_at',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function accountable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }
}
