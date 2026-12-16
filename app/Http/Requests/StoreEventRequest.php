<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Event details from the web calendar (used for both adding and editing).
 */
class StoreEventRequest extends FormRequest
{
    public const Reminders = [5 => '5 minutes before', 10 => '10 minutes before', 15 => '15 minutes before', 30 => '30 minutes before', 60 => '1 hour before', 120 => '2 hours before', 1440 => '1 day before'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'attendees' => array_values(array_filter(preg_split('/[\s,;]+/', (string) $this->input('attendees_text', '')))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'calendar' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'all_day' => ['boolean'],
            'start_time' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'end_time' => ['exclude_if:all_day,true', 'required', 'date_format:H:i', 'after:start_time'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'reminder' => ['nullable', 'integer', Rule::in(array_keys(self::Reminders))],
            'attendees' => ['array', 'max:100'],
            'attendees.*' => ['email:filter', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['attendees.*.email' => '":input" is not a valid email address.'];
    }
}
