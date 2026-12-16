<?php

namespace App\Http\Request\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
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
        $quantity = $this->integer('quantity');
        $holdersRules = ['required', 'array'];

        if ($quantity >= 1 && $quantity <= 6) {
            $holdersRules[] = "size:{$quantity}";
        }

        return [
            'ticket_category_id' => ['required', 'integer', 'exists:ticket_categories,id'],
            'quantity' => ['required', 'integer', 'between:1,6'],
            'holders' => $holdersRules,
            'holders.*' => ['required', 'string', 'max:255'],
        ];
    }
}
