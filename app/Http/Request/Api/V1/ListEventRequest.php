<?php

namespace App\Http\Request\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
