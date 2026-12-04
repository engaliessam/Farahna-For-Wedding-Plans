<?php

namespace App\Http\Requests;

use App\Models\Package;
use App\Models\Vendor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Must be authenticated AND phone-verified to submit an inquiry
        // (Deliverable 4, US-C-10 / US-C-11).
        return $this->user() !== null && $this->user()->phone_verified_at !== null;
    }

    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'event_type' => ['required', 'in:wedding,engagement,henna,katb_ktab,other'],
            'event_date' => ['nullable', 'date', 'after:today'],
            'time_slot' => ['required', 'in:daytime,evening,full_day,flexible'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'budget_min' => ['nullable', 'numeric', 'min:0'],
            'budget_max' => ['nullable', 'numeric', 'gte:budget_min'],
            'message' => ['nullable', 'string', 'max:2000'],
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9]{7,15}$/'],
            'contact_consent' => ['required', 'accepted'],
            'source' => ['required', 'in:web,mobile,referral,campaign'],
            'idempotency_key' => ['nullable', 'string', 'min:8', 'max:128', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // A previously verified account phone is the only contact number
            // accepted here. Arbitrary form overrides are not proof of control.
            'contact_phone' => $this->normalizePhone($this->user()?->phone),
            'source' => $this->normalizedSource(),
            'idempotency_key' => $this->normalizedIdempotencyKey(),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('vendor_id')) {
                return;
            }

            $vendor = Vendor::query()
                ->publiclyVisible()
                ->whereKey($this->integer('vendor_id'))
                ->first();

            if (! $vendor) {
                $validator->errors()->add('vendor_id', 'The selected vendor is not available in the marketplace.');

                return;
            }

            if ($this->filled('package_id') && ! Package::query()
                ->whereKey($this->integer('package_id'))
                ->where('vendor_id', $vendor->id)
                ->where('is_active', true)
                ->exists()) {
                $validator->errors()->add('package_id', 'The selected package is not an active package for this vendor.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'event_date.after' => 'The event date must be in the future.',
            'contact_phone.regex' => 'The contact phone must contain 7 to 15 digits and may start with +.',
        ];
    }

    private function normalizePhone(mixed $phone): ?string
    {
        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        $trimmed = trim($phone);
        if (preg_match('/[^0-9\s()+.\-]/', $trimmed)) {
            return $trimmed;
        }
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if ($digits === '') {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '00')) {
            return '+'.substr($digits, 2);
        }
        if (str_starts_with($trimmed, '+')) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '01') && strlen($digits) === 11) {
            return '+20'.substr($digits, 1);
        }
        if (str_starts_with($digits, '20') && strlen($digits) === 12) {
            return '+'.$digits;
        }

        return $digits;
    }

    private function normalizedSource(): string
    {
        $source = strtolower(trim((string) $this->header('X-Client', 'web')));

        return match ($source) {
            'mobile', 'ios', 'android', 'app' => 'mobile',
            'referral' => 'referral',
            'campaign' => 'campaign',
            default => 'web',
        };
    }

    private function normalizedIdempotencyKey(): ?string
    {
        $key = trim((string) $this->header('Idempotency-Key', ''));

        return $key === '' ? null : $key;
    }
}
