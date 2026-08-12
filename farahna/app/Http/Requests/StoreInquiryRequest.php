<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'event_type' => ['required', 'in:wedding,engagement,henna,katb_ktab,other'],
            'event_date' => ['nullable', 'date', 'after:today'],
            'time_slot' => ['required', 'in:daytime,evening,full_day,flexible'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'budget_min' => ['nullable', 'numeric', 'min:0'],
            'budget_max' => ['nullable', 'numeric', 'gte:budget_min'],
            'message' => ['nullable', 'string', 'max:2000'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'event_date.after' => 'The event date must be in the future.',
        ];
    }
}
