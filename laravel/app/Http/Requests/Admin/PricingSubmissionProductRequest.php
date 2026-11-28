<?php

namespace App\Http\Requests\Admin;

use App\Support\Admin\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class PricingSubmissionProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AdminPermission::can($this->user('admin'), 'product.price');
    }

    protected function prepareForValidation(): void
    {
        $price = str_replace(',', '', (string) $this->input('price', ''));
        $this->merge([
            'price_value' => is_numeric($price) ? (int) $price : $price,
        ]);
        foreach (['submission_status', 'sale_price_status', 'status', 'name', 'catalog_id', 'content'] as $key) {
            $this->request->remove($key);
        }
    }

    public function rules(): array
    {
        return [
            'price' => ['required'],
            'price_value' => ['integer', 'min:1'],
            'discount' => ['nullable'],
            'variant' => ['nullable', 'array'],
            'variant.*.cost_price' => ['nullable'],
            'variant.*.sale_price' => ['nullable'],
        ];
    }
}