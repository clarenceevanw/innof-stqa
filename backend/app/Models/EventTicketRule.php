<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventTicketRule extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'event_id',
        'condition_type',
        'condition_value',
        'max_tickets',
    ];
    
    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}
