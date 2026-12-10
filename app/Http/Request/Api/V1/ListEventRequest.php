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
            /** Ville du lieu de l'événement. */
            'filter.city' => ['sometimes', 'string', 'max:100'],
            /** Catégorie de l'événement. */
            'filter.category' => ['sometimes', Rule::enum(EventCategory::class)],
            /** Événements commençant à partir de cette date (incluse). */
            'filter.starts_after' => ['sometimes', 'date'],
            /** Événements commençant au plus tard à cette date (incluse), postérieure ou égale à starts_after. */
            'filter.starts_before' => $startsBeforeRules,
            /** Budget maximal en XOF : au moins une catégorie de billets à ce prix ou moins. */
            'filter.price_max' => ['sometimes', 'integer', 'min:0'],
            /** 1 : au moins une catégorie de billets a encore des places (combiné avec price_max, sur la même catégorie). */
            'filter.available' => ['sometimes', 'boolean'],
            /** Recherche plein texte sur le titre et la description (3 caractères minimum). */
            'q' => ['sometimes', 'string', 'min:3', 'max:100'],
            /** Tri ; le préfixe « - » inverse l'ordre. Par défaut : starts_at. Tri secondaire sur id. */
            'sort' => ['sometimes', Rule::in(['starts_at', '-starts_at', 'title', '-title', 'price', '-price'])],
            /** Nombre d'éléments par page (15 par défaut). */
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
