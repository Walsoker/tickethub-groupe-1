<?php

namespace App\DTOs;

use App\Enums\EventCategory;

readonly class EventFilters
{
    public function __construct(
        public ?string $city = null,
        public ?EventCategory $category = null,
        public ?string $startsAfter = null,
        public ?string $startsBefore = null,
        public int $perPage = 15,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): self
    {
        /** @var array<string, mixed> $filter */
        $filter = is_array($validated['filter'] ?? null) ? $validated['filter'] : [];

        $category = isset($filter['category']) && is_string($filter['category'])
            ? EventCategory::from($filter['category'])
            : null;

        return new self(
            city: isset($filter['city']) && is_string($filter['city']) ? $filter['city'] : null,
            category: $category,
            startsAfter: isset($filter['starts_after']) && is_string($filter['starts_after']) ? $filter['starts_after'] : null,
            startsBefore: isset($filter['starts_before']) && is_string($filter['starts_before']) ? $filter['starts_before'] : null,
            perPage: isset($validated['per_page']) ? (int) $validated['per_page'] : 15,
        );
    }
}
