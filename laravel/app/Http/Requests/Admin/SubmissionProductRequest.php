<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SubmissionProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['price', 'discount', 'status', 'submission_status', 'sale_price_status'] as $key) {
            $this->request->remove($key);
        }
        if (is_array($this->input('variant'))) {
            $variant = $this->input('variant');
            foreach ($variant as $id => $fields) {
                if (is_array($fields)) {
                    unset($fields['sale_price'], $fields['price']);
                    $variant[$id] = $fields;
                }
            }
            $this->merge(['variant' => $variant]);
        }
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
            'name' => ['required', 'string', 'max:255'],
            'catalog_id' => ['required', 'integer', 'exists:categories,id'],
            'content' => ['nullable', 'string'],
            'color' => ['nullable', 'array'],
            'color.*' => ['string', 'max:64'],
            'color_sizes' => ['nullable', 'array'],
            'color_sizes.*' => ['nullable', 'array'],
            'color_sizes.*.*' => ['string', 'max:32'],
            'size' => ['nullable', 'array'],
            'size.*' => ['string', 'max:32'],
            'image' => ['nullable', 'file', 'max:5120'],
            'list_image' => ['nullable', 'array'],
            'list_image.*' => ['file', 'max:5120'],
            'intent' => ['nullable', 'in:draft,submit'],
            'common_cost_price' => ['nullable'],
            'variant' => ['nullable', 'array'],
            'variant.*.cost_price' => ['nullable'],
        ];
    }
}