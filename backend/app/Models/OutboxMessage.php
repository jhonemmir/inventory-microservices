<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class OutboxMessage extends Model
{
    protected $fillable = [
        'event_type',
        'payload',
        'status',
        'attempts',
        'available_at',
        'publishing_at',
        'published_at',
        'last_error',
    ];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'available_at' => 'datetime',
        'publishing_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeDue($query)
    {
        return $query->where(function ($query) {
            $query->whereNull('available_at')
                ->orWhere('available_at', '<=', now());
        });
    }

    public function markAsPublished(): void
    {
        $this->update([
            'status' => 'published',
            'published_at' => now(),
            'publishing_at' => null,
            'last_error' => null,
        ]);
    }

    public function markAsFailed(string $error): void
    {
        $attempts = $this->attempts + 1;
        $delay = min(300, 5 * (2 ** min($attempts, 6)));

        $this->update([
            'status' => 'pending',
            'publishing_at' => null,
            'attempts' => $attempts,
            'available_at' => now()->addSeconds($delay),
            'last_error' => Str::limit($error, 1000),
        ]);
    }
}
