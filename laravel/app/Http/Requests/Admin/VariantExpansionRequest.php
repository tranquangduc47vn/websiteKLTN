<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class VariantExpansionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('common_cost_price')) {
            $raw = str_replace(',', '', (string) $this->input('common_cost_price', ''));
            $this->merge([
                'common_cost_price' => $raw === '' ? '' : $raw,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'color' => ['nullable', 'array'],
            'color.*' => ['string', 'max:64'],
            'color_sizes' => ['nullable', 'array'],
            'color_sizes.*' => ['nullable', 'array'],
            'color_sizes.*.*' => ['string', 'max:32'],
            'common_cost_price' => ['required'],
        ];
    }

    public function messages(): array
    {
        return [
            'common_cost_price.required' => 'Vui lòng nhập giá vốn cho biến thể mới.',
        ];
    }
}