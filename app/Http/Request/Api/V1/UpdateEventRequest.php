<?php

namespace App\Http\Request\Api\V1;

use App\Enums\EventCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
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
        $endsAtRules = ['sometimes', 'nullable', 'date'];

        if ($this->filled('starts_at')) {
            $endsAtRules[] = 'after:starts_at';
        }

        return [
            'venue_id' => ['sometimes', 'integer', 'exists:venues,id'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'category' => ['sometimes', Rule::enum(EventCategory::class)],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => $endsAtRules,
        ];
    }
}

