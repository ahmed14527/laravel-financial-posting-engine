<?php

namespace App\Http\Requests;

use App\Enums\TaxTreatment;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StoreInvoiceRequest extends FormRequest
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
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'issue_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price' => ['required_without:lines.*.unit_price_minor', 'nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'lines.*.unit_price_minor' => ['required_without:lines.*.unit_price', 'nullable', 'integer', 'min:1'],
            'lines.*.account_code' => [
                'required',
                'string',
                Rule::exists('accounts', 'code')
                    ->where('is_active', true)
                    ->where('is_selectable_for_invoice_line', true),
            ],
            'lines.*.cost_center' => ['required', 'string', 'max:64'],
            'lines.*.tax_treatment' => ['required', Rule::enum(TaxTreatment::class)],
            'lines.*.vat_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'lines.*.is_passthrough' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $lines = $this->input('lines', []);
                if (! is_array($lines)) {
                    return;
                }

                $ownerPayablesCode = (string) config('financial.accounts.owner_payables', '2190');

                foreach ($lines as $index => $line) {
                    if (! is_array($line)) {
                        continue;
                    }

                    if (isset($line['unit_price']) && $line['unit_price'] !== '') {
                        try {
                            $minor = Money::parseToMinor((string) $line['unit_price']);
                            if ($minor <= 0) {
                                $validator->errors()->add("lines.{$index}.unit_price", 'سعر الوحدة يجب أن يكون أكبر من صفر.');
                            }
                        } catch (InvalidArgumentException) {
                            $validator->errors()->add("lines.{$index}.unit_price", 'صيغة سعر الوحدة غير صالحة.');
                        }
                    }

                    $accountCode = (string) ($line['account_code'] ?? '');
                    $isPassthrough = filter_var($line['is_passthrough'] ?? ($accountCode === $ownerPayablesCode), FILTER_VALIDATE_BOOLEAN);

                    if ($accountCode === $ownerPayablesCode && ! $isPassthrough) {
                        $validator->errors()->add("lines.{$index}.is_passthrough", 'حساب مستحقات الملاك (2190) يجب أن يكون مبلغاً عابراً.');
                    }

                    if ($isPassthrough && $accountCode !== '' && $accountCode !== $ownerPayablesCode) {
                        $validator->errors()->add("lines.{$index}.account_code", 'البنود العابرة يجب ربطها بحساب مستحقات الملاك (2190).');
                    }

                    $treatment = TaxTreatment::tryFrom((string) ($line['tax_treatment'] ?? ''));
                    if ($treatment !== null && ! $treatment->isTaxable() && isset($line['vat_rate_bps']) && (int) $line['vat_rate_bps'] > 0) {
                        $validator->errors()->add("lines.{$index}.vat_rate_bps", 'نسبة الضريبة يجب أن تكون 0 للبنود غير الخاضعة للضريبة.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'customer_id' => 'العميل',
            'issue_date' => 'تاريخ الإصدار',
            'due_date' => 'تاريخ الاستحقاق',
            'lines' => 'بنود الفاتورة',
            'lines.*.description' => 'وصف البند',
            'lines.*.quantity' => 'الكمية',
            'lines.*.unit_price' => 'سعر الوحدة',
            'lines.*.account_code' => 'رقم الحساب',
            'lines.*.cost_center' => 'مركز التكلفة',
            'lines.*.tax_treatment' => 'المعاملة الضريبية',
        ];
    }
}
