<?php

namespace App\Services;

use App\Data\EventDTO;
use App\Enum\StatusRegistration;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EventService
{
    protected Event $event;

    public function __construct(Event $event)
    {
        $this->event = $event;
    }

    public function getEventByKey(string $key, ?User $user = null): Event
    {
        $query = $this->applyRegistrationCounts($this->event->where('is_active', true));

        if (Str::isUuid($key)) {
            $query->where('id', $key);
        } else {
            $query->where('slug', $key);
        }

        $event = $query->firstOrFail();
        $this->hydrateDynamicMaxTickets(collect([$event]), $user);

        return $event;
    }

    /**
     * @return Collection<int, Event>
     */
    public function getEvents(?User $user = null): Collection
    {
        $events = $this->applyRegistrationCounts($this->event->where('is_active', true))
            ->latest()
            ->get();

        $this->hydrateDynamicMaxTickets($events, $user);

        return $events;
    }

    public function createEvent(EventDTO $dto, ?User $user = null): Event
    {
        $event = $this->event->create([
            'title' => $dto->title,
            'slug' => Str::slug($dto->title) . '-' . Str::random(6),
            'category' => $dto->category,
            'description' => $dto->description,
            'price' => $dto->price,
            'quota' => $dto->quota,
            'max_tickets_per_user' => $dto->max_tickets_per_user,
            'venue' => $dto->venue,
            'wa_link' => $dto->wa_link,
            'bank_name' => $dto->bank_name,
            'bank_account_name' => $dto->bank_account_name,
            'bank_account_number' => $dto->bank_account_number,
            'transfer_note_format' => $dto->transfer_note_format,
            'start_time' => $dto->start_time,
            'close_registration_at' => $dto->close_registration_at,
            'is_active' => $dto->is_active,
        ]);

        $event->loadCount($this->registrationCountRelations());
        $this->hydrateDynamicMaxTickets(collect([$event]), $user);

        return $event;
    }

    public function updateEvent(Event $event, EventDTO $dto, ?User $user = null): Event
    {
        $dataToUpdate = [
            'title' => $dto->title,
            'category' => $dto->category,
            'description' => $dto->description,
            'price' => $dto->price,
            'quota' => $dto->quota,
            'max_tickets_per_user' => $dto->max_tickets_per_user,
            'venue' => $dto->venue,
            'wa_link' => $dto->wa_link,
            'bank_name' => $dto->bank_name,
            'bank_account_name' => $dto->bank_account_name,
            'bank_account_number' => $dto->bank_account_number,
            'transfer_note_format' => $dto->transfer_note_format,
            'start_time' => $dto->start_time,
            'close_registration_at' => $dto->close_registration_at,
            'is_active' => $dto->is_active,
        ];

        if ($dto->title !== $event->title) {
            $dataToUpdate['slug'] = Str::slug($dto->title) . '-' . Str::random(6);
        }

        $event->update($dataToUpdate);
        $event->loadCount($this->registrationCountRelations());
        $this->hydrateDynamicMaxTickets(collect([$event]), $user);

        return $event;
    }

    public function delete(Event $event): void
    {
        $event->is_active = false;
        $event->save();
    }

    private function applyRegistrationCounts(Builder $query): Builder
    {
        return $query->withCount($this->registrationCountRelations());
    }

    /**
     * @return array<string, \Closure>
     */
    private function registrationCountRelations(): array
    {
        return [
            'eventTickets' => function ($query) {
                $query->where('event_registrations.status', '!=', StatusRegistration::DRAFT)
                    ->where('event_registrations.status', '!=', StatusRegistration::REJECTED);
            },
            'eventRegistrations' => function ($query) {
                $query->where('status', '!=', StatusRegistration::DRAFT)
                    ->where('status', '!=', StatusRegistration::REJECTED);
            },
        ];
    }

    /**
     * @param  Collection<int, Event>  $events
     */
    private function hydrateDynamicMaxTickets(Collection $events, ?User $user): void
    {
        $maxTicketsMap = TicketRuleService::calculateMaxTicketsMap($events, $user);

        foreach ($events as $event) {
            $event->setAttribute('dynamic_max_tickets_per_user', $maxTicketsMap[$event->id] ?? ($event->max_tickets_per_user ?? 1));
        }
    }
}