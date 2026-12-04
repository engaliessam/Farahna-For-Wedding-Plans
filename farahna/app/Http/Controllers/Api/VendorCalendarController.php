<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityHold;
use App\Models\AvailabilitySlot;
use App\Models\Vendor;
use App\Models\VendorAppointment;
use App\Services\VendorCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorCalendarController extends Controller
{
    public function publicIndex(Request $request, Vendor $vendor, VendorCalendar $calendar)
    {
        Vendor::query()->publiclyVisible()->whereKey($vendor->id)->firstOrFail();
        [$from, $to] = $this->range($request, 60);

        $slots = $vendor->availabilitySlots()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->where('status', 'available')->orderBy('date')->orderBy('time_slot')->get()
            ->pipe(fn ($slots) => $calendar->publiclyBookableSlots($slots))
            ->values()->map(fn (AvailabilitySlot $slot) => $this->publicSlotPayload($slot));

        return response()->json(['data' => [
            'vendor_id' => $vendor->id,
            'timezone' => config('app.timezone'),
            'from' => $from,
            'to' => $to,
            'slots' => $slots,
        ]]);
    }

    public function index(Request $request)
    {
        $vendor = $this->ownedVendor($request);
        [$from, $to] = $this->range($request, 45);

        $slots = $vendor->availabilitySlots()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->orderBy('date')->orderBy('time_slot')->get()->map(fn (AvailabilitySlot $slot) => $this->slotPayload($slot));
        $appointments = $vendor->appointments()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->orderBy('date')->orderBy('starts_at')->get()->map(fn (VendorAppointment $appointment) => $this->appointmentPayload($appointment));
        $reservations = $vendor->bookings()->with('user:id,name,phone', 'package:id,name')
            ->whereDate('event_date', '>=', $from)->whereDate('event_date', '<=', $to)
            ->whereNotIn('status', ['cancelled', 'refunded'])->orderBy('event_date')->get();
        $holds = AvailabilityHold::query()->live()->with('quoteVersion:id,total_amount,currency')
            ->where('vendor_id', $vendor->id)->whereDate('event_date', '>=', $from)->whereDate('event_date', '<=', $to)->orderBy('event_date')->get();

        return response()->json(['data' => [
            'vendor' => $vendor->only(['id', 'business_name']),
            'timezone' => config('app.timezone'),
            'from' => $from,
            'to' => $to,
            'availability' => $slots,
            'appointments' => $appointments,
            'reservations' => $reservations,
            'holds' => $holds,
        ]]);
    }

    public function storeAvailability(Request $request, VendorCalendar $calendar)
    {
        $vendor = $this->ownedVendor($request);
        $data = $this->normalizeCalendarData($this->availabilityData($request), $calendar);

        [$slot, $created] = DB::transaction(function () use ($vendor, $data, $calendar) {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $slot = AvailabilitySlot::query()->firstOrNew([
                'vendor_id' => $vendor->id,
                'date' => $data['date'],
                'time_slot' => $data['time_slot'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
            ]);
            $created = ! $slot->exists;
            if ($data['status'] === 'available' && $calendar->operationalConflict(
                $vendor->id,
                $data['date'],
                $data['time_slot'],
                $slot->id,
                null,
                null,
                $data['starts_at'],
                $data['ends_at'],
            )) {
                throw ValidationException::withMessages(['availability' => ['This time conflicts with an appointment, hold, reservation, or blocked period.']]);
            }
            $slot->fill($data)->save();

            return [$slot->fresh(), $created];
        }, 3);

        return response()->json(['data' => $this->slotPayload($slot)], $created ? 201 : 200);
    }

    public function updateAvailability(Request $request, AvailabilitySlot $availabilitySlot, VendorCalendar $calendar)
    {
        $this->authorizeSlot($request, $availabilitySlot);
        $data = $this->normalizeCalendarData($this->availabilityData($request), $calendar);

        $slot = DB::transaction(function () use ($availabilitySlot, $data, $calendar) {
            Vendor::query()->lockForUpdate()->findOrFail($availabilitySlot->vendor_id);
            $duplicate = AvailabilitySlot::query()->where('vendor_id', $availabilitySlot->vendor_id)
                ->whereDate('date', $data['date'])->where('time_slot', $data['time_slot'])
                ->where('starts_at', $data['starts_at'])->where('ends_at', $data['ends_at'])
                ->whereKeyNot($availabilitySlot->id)->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['time_slot' => ['That availability period already exists.']]);
            }
            if ($data['status'] === 'available' && $calendar->operationalConflict(
                $availabilitySlot->vendor_id,
                $data['date'],
                $data['time_slot'],
                $availabilitySlot->id,
                null,
                null,
                $data['starts_at'],
                $data['ends_at'],
            )) {
                throw ValidationException::withMessages(['availability' => ['This time conflicts with an appointment, hold, reservation, or blocked period.']]);
            }
            $availabilitySlot->update($data);

            return $availabilitySlot->fresh();
        }, 3);

        return response()->json(['data' => $this->slotPayload($slot)]);
    }

    public function destroyAvailability(Request $request, AvailabilitySlot $availabilitySlot)
    {
        $this->authorizeSlot($request, $availabilitySlot);
        $availabilitySlot->delete();

        return response()->noContent();
    }

    public function storeAppointment(Request $request, VendorCalendar $calendar)
    {
        $vendor = $this->ownedVendor($request);
        $data = $this->normalizeCalendarData($this->appointmentData($request), $calendar);
        $appointment = $this->saveAppointment($vendor, new VendorAppointment, $data, $calendar);

        return response()->json(['data' => $this->appointmentPayload($appointment)], 201);
    }

    public function updateAppointment(Request $request, VendorAppointment $vendorAppointment, VendorCalendar $calendar)
    {
        $this->authorizeAppointment($request, $vendorAppointment);
        $data = $this->normalizeCalendarData($this->appointmentData($request, true), $calendar);
        $appointment = $this->saveAppointment($vendorAppointment->vendor, $vendorAppointment, $data, $calendar);

        return response()->json(['data' => $this->appointmentPayload($appointment)]);
    }

    public function destroyAppointment(Request $request, VendorAppointment $vendorAppointment)
    {
        $this->authorizeAppointment($request, $vendorAppointment);
        $vendorAppointment->delete();

        return response()->noContent();
    }

    private function saveAppointment(Vendor $vendor, VendorAppointment $appointment, array $data, VendorCalendar $calendar): VendorAppointment
    {
        return DB::transaction(function () use ($vendor, $appointment, $data, $calendar) {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            if ($data['status'] === 'scheduled') {
                $blocked = AvailabilitySlot::query()->where('vendor_id', $vendor->id)->whereDate('date', $data['date'])
                    ->whereIn('status', ['held', 'blocked', 'booked'])
                    ->where(fn (Builder $query) => $calendar->overlap(
                        $query,
                        $data['time_slot'],
                        $data['starts_at'],
                        $data['ends_at'],
                    ))->exists();
                if ($blocked || $calendar->conflicts(
                    $vendor->id,
                    $data['date'],
                    $data['time_slot'],
                    $appointment->id,
                    $data['starts_at'],
                    $data['ends_at'],
                )) {
                    throw ValidationException::withMessages(['appointment' => ['This time conflicts with another appointment, hold, reservation, or blocked period.']]);
                }
            }
            $appointment->fill($data + ['vendor_id' => $vendor->id])->save();

            return $appointment->fresh();
        }, 3);
    }

    private function ownedVendor(Request $request): Vendor
    {
        $query = Vendor::query()->where('user_id', $request->user()->id);
        if ($request->filled('vendor_id')) {
            $query->whereKey($request->integer('vendor_id'));
        }

        return $query->firstOrFail();
    }

    private function authorizeSlot(Request $request, AvailabilitySlot $slot): void
    {
        abort_unless($slot->vendor()->where('user_id', $request->user()->id)->exists(), 404);
    }

    private function authorizeAppointment(Request $request, VendorAppointment $appointment): void
    {
        abort_unless($appointment->vendor()->where('user_id', $request->user()->id)->exists(), 404);
    }

    private function availabilityData(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', 'in:daytime,evening,full_day'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
            'status' => ['required', 'in:available,blocked'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function appointmentData(Request $request, bool $updating = false): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'client_name' => ['nullable', 'string', 'max:120'],
            'client_phone' => ['nullable', 'string', 'max:30'],
            'date' => $updating
                ? ['required', 'date']
                : ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', 'in:daytime,evening,full_day'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
            'status' => ['required', 'in:scheduled,completed,cancelled'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['status'] === 'scheduled' && Carbon::parse($data['date'])->isBefore(today())) {
            throw ValidationException::withMessages(['date' => ['A scheduled appointment cannot be moved into the past.']]);
        }

        return $data;
    }

    private function normalizeCalendarData(array $data, VendorCalendar $calendar): array
    {
        [$data['starts_at'], $data['ends_at']] = $calendar->normalizeInterval(
            $data['time_slot'],
            $data['starts_at'] ?? null,
            $data['ends_at'] ?? null,
        );

        return $data;
    }

    private function range(Request $request, int $defaultDays): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($data['from'] ?? today())->startOfDay();
        $to = Carbon::parse($data['to'] ?? $from->copy()->addDays($defaultDays))->startOfDay();
        if ($from->diffInDays($to) > 120) {
            throw ValidationException::withMessages(['to' => ['Calendar ranges cannot exceed 120 days.']]);
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    private function slotPayload(AvailabilitySlot $slot): array
    {
        $defaults = match ($slot->time_slot) {
            'daytime' => ['10:00', '16:00'],
            'evening' => ['17:00', '23:00'],
            default => ['00:00', '23:59'],
        };

        return [
            'id' => $slot->id,
            'date' => $slot->date->toDateString(),
            'time_slot' => $slot->time_slot,
            'starts_at' => $slot->starts_at ? substr($slot->starts_at, 0, 5) : $defaults[0],
            'ends_at' => $slot->ends_at ? substr($slot->ends_at, 0, 5) : $defaults[1],
            'status' => $slot->status,
            'price_override' => $slot->price_override,
            'note' => $slot->note,
        ];
    }

    private function publicSlotPayload(AvailabilitySlot $slot): array
    {
        $payload = $this->slotPayload($slot);
        unset($payload['note']);

        return $payload;
    }

    private function appointmentPayload(VendorAppointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'title' => $appointment->title,
            'client_name' => $appointment->client_name,
            'client_phone' => $appointment->client_phone,
            'date' => $appointment->date->toDateString(),
            'time_slot' => $appointment->time_slot,
            'starts_at' => $appointment->starts_at ? substr($appointment->starts_at, 0, 5) : null,
            'ends_at' => $appointment->ends_at ? substr($appointment->ends_at, 0, 5) : null,
            'status' => $appointment->status,
            'notes' => $appointment->notes,
        ];
    }
}
