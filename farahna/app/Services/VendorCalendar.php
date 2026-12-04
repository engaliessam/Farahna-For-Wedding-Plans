<?php

namespace App\Services;

use App\Models\AvailabilityHold;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\VendorAppointment;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class VendorCalendar
{
    /** @var array<string, array{0: string, 1: string}> */
    private const DEFAULT_INTERVALS = [
        'daytime' => ['10:00:00', '16:00:00'],
        'evening' => ['17:00:00', '23:00:00'],
        'full_day' => ['00:00:00', '23:59:59'],
    ];

    public function conflicts(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptAppointmentId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): bool {
        return $this->appointments($vendorId, $date, $timeSlot, $exceptAppointmentId, $startsAt, $endsAt)->exists()
            || $this->bookings($vendorId, $date, $timeSlot, null, $startsAt, $endsAt)->exists()
            || $this->holds($vendorId, $date, $timeSlot, null, $startsAt, $endsAt)->exists();
    }

    /** @return array{0: string, 1: string} */
    public function normalizeInterval(string $timeSlot, ?string $startsAt = null, ?string $endsAt = null): array
    {
        if (! isset(self::DEFAULT_INTERVALS[$timeSlot])) {
            throw new InvalidArgumentException('Unsupported calendar time slot.');
        }

        // A full-day record always owns the whole date, irrespective of any
        // legacy/custom clock values stored beside it.
        if ($timeSlot === 'full_day') {
            return self::DEFAULT_INTERVALS['full_day'];
        }

        [$defaultStart, $defaultEnd] = self::DEFAULT_INTERVALS[$timeSlot];
        $start = $this->clock($startsAt) ?? $defaultStart;
        $end = $this->clock($endsAt) ?? $defaultEnd;
        if ($start >= $end) {
            throw new InvalidArgumentException('Calendar intervals must end after they start.');
        }

        return [$start, $end];
    }

    public function publiclyBookable(AvailabilitySlot $slot): bool
    {
        if ($slot->status !== 'available' || $slot->date->isBefore(today())) {
            return false;
        }

        [$startsAt, $endsAt] = $this->normalizeInterval($slot->time_slot, $slot->starts_at, $slot->ends_at);

        return ! $this->conflicts(
            $slot->vendor_id,
            $slot->date->toDateString(),
            $slot->time_slot,
            null,
            $startsAt,
            $endsAt,
        ) && ! AvailabilitySlot::query()
            ->where('vendor_id', $slot->vendor_id)
            ->whereDate('date', $slot->date)
            ->whereIn('status', ['held', 'blocked', 'booked'])
            ->whereKeyNot($slot->id)
            ->where(fn (Builder $query) => $this->overlap($query, $slot->time_slot, $startsAt, $endsAt))
            ->exists();
    }

    /**
     * Remove operational conflicts from a public slot collection with a fixed
     * number of queries, independent of how many slots are being rendered.
     */
    public function publiclyBookableSlots(Collection $slots): Collection
    {
        $candidates = $slots->filter(fn (AvailabilitySlot $slot) => $slot->status === 'available'
            && ! $slot->date->isBefore(today()))->values();

        if ($candidates->isEmpty()) {
            return $candidates;
        }

        $vendorIds = $candidates->pluck('vendor_id')->unique()->values()->all();
        $dates = $candidates->map(fn (AvailabilitySlot $slot) => $slot->date->toDateString());
        $from = $dates->min();
        $to = $dates->max();

        $obstacles = collect()
            ->concat(AvailabilitySlot::query()
                ->whereIn('vendor_id', $vendorIds)
                ->whereDate('date', '>=', $from)
                ->whereDate('date', '<=', $to)
                ->whereIn('status', ['held', 'blocked', 'booked'])
                ->get(['vendor_id', 'date', 'time_slot', 'starts_at', 'ends_at'])
                ->map(fn ($row) => $this->obstacle($row, 'date')))
            ->concat(VendorAppointment::query()
                ->whereIn('vendor_id', $vendorIds)
                ->whereDate('date', '>=', $from)
                ->whereDate('date', '<=', $to)
                ->where('status', 'scheduled')
                ->get(['vendor_id', 'date', 'time_slot', 'starts_at', 'ends_at'])
                ->map(fn ($row) => $this->obstacle($row, 'date')))
            ->concat(Booking::query()
                ->whereIn('vendor_id', $vendorIds)
                ->whereDate('event_date', '>=', $from)
                ->whereDate('event_date', '<=', $to)
                ->where(function (Builder $query) {
                    $query->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
                        ->orWhere(function (Builder $pending) {
                            $pending->where('status', 'pending')
                                ->whereHas('availabilityHold', fn (Builder $hold) => $hold->live());
                        });
                })
                ->get(['vendor_id', 'event_date', 'time_slot', 'starts_at', 'ends_at'])
                ->map(fn ($row) => $this->obstacle($row, 'event_date')))
            ->concat(AvailabilityHold::query()
                ->live()
                ->whereIn('vendor_id', $vendorIds)
                ->whereDate('event_date', '>=', $from)
                ->whereDate('event_date', '<=', $to)
                ->get(['vendor_id', 'event_date', 'time_slot', 'starts_at', 'ends_at'])
                ->map(fn ($row) => $this->obstacle($row, 'event_date')))
            ->groupBy(fn (array $row) => $row['vendor_id'].'|'.$row['date']);

        return $candidates->reject(function (AvailabilitySlot $slot) use ($obstacles) {
            $key = $slot->vendor_id.'|'.$slot->date->toDateString();

            return $obstacles->get($key, collect())->contains(fn (array $row) => $this->intervalsOverlap(
                $slot->time_slot,
                $slot->starts_at,
                $slot->ends_at,
                $row['time_slot'],
                $row['starts_at'],
                $row['ends_at'],
            ));
        })->values();
    }

    public function hasPublishedSchedule(int $vendorId, string $date): bool
    {
        return AvailabilitySlot::query()->where('vendor_id', $vendorId)->whereDate('date', $date)->exists();
    }

    public function selectedTimeIsBookable(int $vendorId, string $date, string $timeSlot): bool
    {
        return AvailabilitySlot::query()
            ->where('vendor_id', $vendorId)
            ->whereDate('date', $date)
            ->where('status', 'available')
            ->where(fn (Builder $query) => $timeSlot === 'full_day'
                ? $query->where('time_slot', 'full_day')
                : $query->whereIn('time_slot', [$timeSlot, 'full_day']))
            ->get()
            ->contains(fn (AvailabilitySlot $slot) => $this->publiclyBookable($slot));
    }

    public function operationalConflict(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptSlotId = null,
        ?int $exceptBookingId = null,
        ?int $exceptHoldId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): bool {
        return AvailabilitySlot::query()
            ->where('vendor_id', $vendorId)
            ->whereDate('date', $date)
            ->whereIn('status', ['held', 'blocked', 'booked'])
            ->when($exceptSlotId, fn (Builder $query) => $query->whereKeyNot($exceptSlotId))
            ->where(fn (Builder $query) => $this->overlap($query, $timeSlot, $startsAt, $endsAt))
            ->exists()
            || $this->appointments($vendorId, $date, $timeSlot, null, $startsAt, $endsAt)->exists()
            || $this->bookings($vendorId, $date, $timeSlot, $exceptBookingId, $startsAt, $endsAt)->exists()
            || $this->holds($vendorId, $date, $timeSlot, $exceptHoldId, $startsAt, $endsAt)->exists();
    }

    /**
     * Apply an exact half-open [start, end) overlap predicate. Adjacent periods
     * therefore do not conflict. A full-day record deliberately conflicts with
     * every interval on that date.
     */
    public function overlap(
        Builder $query,
        string $timeSlot,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): Builder {
        [$start, $end] = $this->normalizeInterval($timeSlot, $startsAt, $endsAt);
        if ($timeSlot === 'full_day') {
            return $query->whereIn('time_slot', array_keys(self::DEFAULT_INTERVALS));
        }

        $startExpression = "COALESCE(starts_at, CASE time_slot WHEN 'daytime' THEN '10:00:00' WHEN 'evening' THEN '17:00:00' ELSE '00:00:00' END)";
        $endExpression = "COALESCE(ends_at, CASE time_slot WHEN 'daytime' THEN '16:00:00' WHEN 'evening' THEN '23:00:00' ELSE '23:59:59' END)";

        return $query->where(function (Builder $overlap) use ($start, $end, $startExpression, $endExpression) {
            $overlap->where('time_slot', 'full_day')
                ->orWhere(function (Builder $interval) use ($start, $end, $startExpression, $endExpression) {
                    $interval->whereRaw("{$startExpression} < ?", [$end])
                        ->whereRaw("{$endExpression} > ?", [$start]);
                });
        });
    }

    public function intervalsOverlap(
        string $leftSlot,
        ?string $leftStart,
        ?string $leftEnd,
        string $rightSlot,
        ?string $rightStart,
        ?string $rightEnd,
    ): bool {
        if ($leftSlot === 'full_day' || $rightSlot === 'full_day') {
            return true;
        }

        [$leftStart, $leftEnd] = $this->normalizeInterval($leftSlot, $leftStart, $leftEnd);
        [$rightStart, $rightEnd] = $this->normalizeInterval($rightSlot, $rightStart, $rightEnd);

        return $leftStart < $rightEnd && $leftEnd > $rightStart;
    }

    /** @return array{vendor_id: int, date: string, time_slot: string, starts_at: ?string, ends_at: ?string} */
    private function obstacle(object $row, string $dateColumn): array
    {
        $date = $row->{$dateColumn};
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10);

        return [
            'vendor_id' => (int) $row->vendor_id,
            'date' => $date,
            'time_slot' => $row->time_slot,
            'starts_at' => $row->starts_at,
            'ends_at' => $row->ends_at,
        ];
    }

    private function appointments(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): Builder {
        return VendorAppointment::query()
            ->where('vendor_id', $vendorId)->whereDate('date', $date)->where('status', 'scheduled')
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(fn (Builder $query) => $this->overlap($query, $timeSlot, $startsAt, $endsAt));
    }

    private function bookings(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): Builder {
        return Booking::query()
            ->where('vendor_id', $vendorId)->whereDate('event_date', $date)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(function (Builder $query) {
                $query->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
                    ->orWhere(function (Builder $pending) {
                        $pending->where('status', 'pending')
                            ->whereHas('availabilityHold', fn (Builder $hold) => $hold->live());
                    });
            })
            ->where(fn (Builder $query) => $this->overlap($query, $timeSlot, $startsAt, $endsAt));
    }

    private function holds(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): Builder {
        return AvailabilityHold::query()->live()
            ->where('vendor_id', $vendorId)->whereDate('event_date', $date)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(fn (Builder $query) => $this->overlap($query, $timeSlot, $startsAt, $endsAt));
    }

    private function clock(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = substr($value, 0, 8);

        return strlen($value) === 5 ? $value.':00' : $value;
    }
}
