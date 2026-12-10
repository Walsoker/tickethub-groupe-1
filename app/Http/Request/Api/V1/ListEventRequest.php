<?php

namespace App\Http\Request\Api\V1;

use App\DTOs\EventFilters;
use App\Enums\EventCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListEventRequest extends FormRequest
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
        $startsBeforeRules = ['sometimes', 'date'];

        if ($this->filled('filter.starts_after')) {
            $startsBeforeRules[] = 'after_or_equal:filter.starts_after';
        }

        return [
            'filter' => ['sometimes', 'array:city,category,starts_after,starts_before,price_max,available'],
            'filter.city' => ['sometimes', 'string', 'max:100'],
            'filter.category' => ['sometimes', Rule::enum(EventCategory::class)],
            'filter.starts_after' => ['sometimes', 'date'],
            'filter.starts_before' => $startsBeforeRules,
            'filter.price_max' => ['sometimes', 'integer', 'min:0'],
            'filter.available' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'min:3', 'max:100'],
            'sort' => ['sometimes', Rule::in(['starts_at', '-starts_at', 'title', '-title', 'price', '-price'])],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function toFilters(): EventFilters
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return EventFilters::fromValidated($validated);
    }
}
