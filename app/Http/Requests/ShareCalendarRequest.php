<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShareCalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'calendar' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::exists('accounts', 'email')->where('is_active', true), Rule::notIn([$this->user()->email])],
            'access' => ['required', Rule::in(['read', 'readwrite'])],
        ];
    }
}
