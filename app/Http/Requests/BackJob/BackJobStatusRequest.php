<?php

namespace App\Http\Requests\BackJob;

use App\Enums\BackJobDocumentType;
use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentMethod;
use App\Services\BackJobStatusRules;
use App\Services\QuotationApprovalRequests;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * A back job's sales or payment move (release 2): the target, a note, the
 * PDFs it takes by document type (`files[{type}][]`), and its amount. Which
 * files and amount a target needs is BackJobService's, by
 * BackJobStatusRules.
 */
class BackJobStatusRequest extends FormRequest
{
    /** The route middleware and BackJobPolicy decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $limits = config('inquiry.limits');
        $documents = array_values(array_diff(BackJobDocumentType::values(), [BackJobDocumentType::ConcernPhoto->value]));
        $money = ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'];

        return [
            'track' => ['required', Rule::in([InquiryStatusTrack::Sales->value, InquiryStatusTrack::Payment->value])],
            'to' => ['required', 'string', 'max:20'],
            'note' => ['required', 'string', 'max:'.BackJobStatusRules::NOTE_MAX_LENGTH],
            'files' => ['nullable', 'array:'.implode(',', $documents)],
            'files.*' => ['array', 'max:'.$limits['files']],
            'files.*.*' => ['file', 'mimes:pdf', 'max:'.$limits['file_kilobytes']],
            BackJobStatusRules::QUOTED_TOTAL => $money,
            BackJobStatusRules::CONTRACT_TOTAL => $money,
            BackJobStatusRules::AMOUNT_RECEIVED => $money,
            BackJobStatusRules::PAYMENT_METHOD => ['nullable', 'required_with:'.BackJobStatusRules::AMOUNT_RECEIVED, Rule::in(PaymentMethod::manualValues())],
            QuotationApprovalRequests::APPROVER => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'note.required' => 'Add a note on what changed.',
            'files.*.*.mimes' => 'Documents must be PDFs.',
            BackJobStatusRules::PAYMENT_METHOD.'.required_with' => 'Choose how the payment was made.',
            BackJobStatusRules::PAYMENT_METHOD.'.in' => 'Choose cash, bank transfer or check.',
        ];
    }

    public function track(): InquiryStatusTrack
    {
        return InquiryStatusTrack::from((string) $this->validated('track'));
    }

    public function to(): string
    {
        return (string) $this->validated('to');
    }

    public function note(): string
    {
        return trim((string) $this->validated('note'));
    }

    /** @return array<string, list<UploadedFile>> */
    public function uploads(): array
    {
        $uploads = [];

        foreach ((array) $this->file('files', []) as $type => $files) {
            $uploads[(string) $type] = array_values(array_filter((array) $files, fn ($file): bool => $file instanceof UploadedFile));
        }

        return array_filter($uploads);
    }

    /** The owner a quotation asks to approve it, when the move is a quote (QuotationApprovalRequests::pickApprover()). */
    public function approverId(): ?int
    {
        $value = $this->track() === InquiryStatusTrack::Sales && BackJobStatusRules::isQuote($this->to()) ? $this->validated(QuotationApprovalRequests::APPROVER) : null;

        return $value === null ? null : (int) $value;
    }

    /** The amount the move carries, by its field, or null. */
    public function amount(): ?string
    {
        $field = BackJobStatusRules::extraField($this->track(), $this->to());
        $value = $field === null ? null : $this->validated($field);

        return $value === null ? null : (string) $value;
    }

    /** How the payment the move records was made, when it records one. */
    public function paymentMethod(): ?PaymentMethod
    {
        $value = BackJobStatusRules::extraField($this->track(), $this->to()) === BackJobStatusRules::AMOUNT_RECEIVED
            ? $this->validated(BackJobStatusRules::PAYMENT_METHOD)
            : null;

        return $value === null ? null : PaymentMethod::from((string) $value);
    }
}
