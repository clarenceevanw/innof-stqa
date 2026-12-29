<?php

namespace App\Models;

use App\Enum\StatusRegistration;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventRegistration extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'event_registrations';

    protected $casts = [
        'draft_data' => 'array',
        'status' => StatusRegistration::class,
    ];

    protected $fillable = [
        'user_id',
        'event_id',
        'verified_by',
        'draft_data',
        'payment_proof',
        'status',
        'rejection_reason',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(EventTicket::class, 'event_registration_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'verified_by', 'id');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(Evaluation::class, 'event_registration_id', 'id');
    }
}
