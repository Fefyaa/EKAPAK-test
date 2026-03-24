<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id'            => ['required', 'integer', 'exists:customers,id'],
            'items'                  => ['required', 'array', 'min:1'],
            'items.*.product_id'     => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity'       => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.exists'         => 'Customer not found.',
            'items.required'             => 'At least one item is required.',
            'items.*.product_id.exists'  => 'Product :input not found.',
            'items.*.quantity.min'       => 'Quantity must be at least 1.',
        ];
    }
}
