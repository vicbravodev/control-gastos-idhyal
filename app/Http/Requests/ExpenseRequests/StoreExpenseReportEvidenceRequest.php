<?php

namespace App\Http\Requests\ExpenseRequests;

use App\Enums\EvidenceKind;
use App\Models\ExpenseReport;
use App\Services\Materiality\ExpenseEvidenceRequirements;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreExpenseReportEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ExpenseReport $report */
        $report = $this->route('expenseReport');

        return ExpenseEvidenceRequirements::canEdit($this->user(), $report);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::enum(EvidenceKind::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'file' => [
                'nullable',
                'file',
                'mimes:'.config('expense_requests.submission_attachments_mime_extensions'),
                'max:'.(int) config('expense_requests.submission_attachments_max_kb'),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->file('file') === null && trim((string) $this->input('note')) === '') {
                $validator->errors()->add('file', __('Adjunta un archivo o escribe una nota.'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => __('La evidencia debe ser PDF o imagen (JPG, PNG, WEBP).'),
        ];
    }
}
