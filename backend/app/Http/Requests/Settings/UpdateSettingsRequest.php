<?php

namespace App\Http\Requests\Settings;

use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.update') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'general' => ['sometimes', 'array'],
            'general.name' => ['sometimes', 'required', 'string', 'max:255'],
            'general.email' => ['nullable', 'string', 'email', 'max:255'],
            'general.phone' => ['nullable', 'string', 'max:50'],
            'general.website' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'general.address' => ['nullable', 'string', 'max:500'],
            'general.city' => ['nullable', 'string', 'max:120'],
            'general.state' => ['nullable', 'string', 'max:120'],
            'general.country' => ['nullable', 'string', 'max:100'],
            'general.postal_code' => ['nullable', 'string', 'max:30'],

            'regional' => ['sometimes', 'array'],
            'regional.country' => ['sometimes', 'required', 'string', 'max:100'],
            'regional.state' => ['nullable', 'string', 'max:120'],
            'regional.timezone' => ['sometimes', 'required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'regional.currency' => ['sometimes', 'required', 'string', 'size:3', 'alpha'],
            'regional.date_format' => ['sometimes', 'required', 'string', Rule::in(['d/m/Y', 'm/d/Y', 'Y-m-d', 'd-M-Y'])],
            'regional.time_format' => ['sometimes', 'required', 'string', Rule::in(['h:i A', 'H:i'])],
            'regional.financial_year_start_month' => ['sometimes', 'required', 'integer', 'min:1', 'max:12'],

            'preferences' => ['sometimes', 'array'],
            'preferences.default_pagination_size' => ['sometimes', 'required', 'integer', Rule::in([10, 20, 25, 50, 100])],
            'preferences.app_display_name' => ['sometimes', 'required', 'string', 'max:120'],
            'preferences.theme' => ['sometimes', 'required', 'string', Rule::in(['light', 'dark', 'system'])],
        ];
    }
}
