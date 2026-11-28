<?php

namespace App\Http\Requests\Admin;

use App\Support\Admin\AdminPermission;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AdminPermission::can(Auth::guard('admin')->user(), 'stock.receipt');
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(
            redirect()->to(url('admin/stock-receipts'))->with('message_fail', 'Bạn không có quyền tạo phiếu nhập kho.')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string'],
            'variant_id' => ['nullable', 'array'],
            'variant_id.*' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'array'],
            'qty' => ['nullable', 'array'],
            'unit_cost' => ['nullable', 'array'],
            'unit_cost_basis' => ['nullable', 'array'],
            'size' => ['nullable', 'array'],
            'color' => ['nullable', 'array'],
            'margin_confirm' => ['nullable', 'array'],
            'margin_confirm.*' => ['integer'],
            'margin_confirm_basis' => ['nullable', 'array'],
            'margin_confirm_basis.*' => ['numeric'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Vui lòng chọn nhà cung cấp trước khi nhập kho.',
            'supplier_id.integer' => 'Vui lòng chọn nhà cung cấp trước khi nhập kho.',
            'supplier_id.min' => 'Vui lòng chọn nhà cung cấp trước khi nhập kho.',
        ];
    }

    /**
     * @return list<int>
     */
    public function marginConfirmations(): array
    {
        $raw = (array) $this->input('margin_confirm', []);

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn (int $id) => $id > 0)));
    }

    /**
     * @return array<int, float> variant_id => giá bán khi người dùng xác nhận cảnh báo
     */
    public function marginConfirmBases(): array
    {
        $raw = (array) $this->input('margin_confirm_basis', []);
        $out = [];
        foreach ($raw as $key => $value) {
            $variantId = (int) $key;
            if ($variantId <= 0) {
                continue;
            }
            $out[$variantId] = (float) $value;
        }

        return $out;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException(
            $validator,
            redirect()->back()->with('message_fail', (string) $validator->errors()->first())
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lines(): array
    {
        $variantIds = (array) $this->input('variant_id', []);
        $productIds = (array) $this->input('product_id', []);
        $sizes = (array) $this->input('size', []);
        $colors = (array) $this->input('color', []);
        $qtys = (array) $this->input('qty', []);
        $costs = (array) $this->input('unit_cost', []);
        $bases = (array) $this->input('unit_cost_basis', []);
        $rows = $variantIds !== [] ? $variantIds : $productIds;
        $lines = [];

        foreach ($rows as $i => $_) {
            $line = [
                'qty' => $qtys[$i] ?? 0,
                'unit_cost' => $costs[$i] ?? 0,
                'unit_cost_basis' => array_key_exists($i, $bases) ? $bases[$i] : null,
            ];
            if (! empty($variantIds[$i])) {
                $line['variant_id'] = (int) $variantIds[$i];
            } else {
                $line['product_id'] = (int) ($productIds[$i] ?? 0);
                $line['size'] = (string) ($sizes[$i] ?? '');
                $line['color'] = (string) ($colors[$i] ?? '');
            }
            if (! empty($line['variant_id']) || ! empty($line['product_id'])) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
