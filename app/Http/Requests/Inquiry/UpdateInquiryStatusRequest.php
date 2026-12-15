<?php

namespace App\Http\Requests\Inquiry;

use App\Enums\DocumentType;
use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentMethod;
use App\Services\InquiryStatusRules;
use App\Services\QuotationApprovalRequests;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * One Update Status from the Inquiry list: the track, where it moves, the
 * note, the files by document type (`files[quotation][]` and so on), the
 * amount the target needs (with how a payment was made), and the service coordinator a close names
 * (`coordinatorId`). The shapes are checked here; whether the move and
 * what it carries are right is InquiryStatusUpdateService's.
 */
class UpdateInquiryStatusRequest extends FormRequest
{
    /** The route middleware and InquiryPolicy decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $limits = config('inquiry.limits');
        $staffDocuments = array_values(array_diff(DocumentType::values(), [DocumentType::ClientAttachment->value]));

        return [
            'track' => ['required', Rule::in(array_column(InquiryStatusTrack::cases(), 'value'))],
            'to' => ['required', 'string', 'max:20'],
            'note' => ['required', 'string', 'max:'.InquiryStatusRules::NOTE_MAX_LENGTH],
            'files' => ['nullable', 'array:'.implode(',', $staffDocuments)],
            'files.*' => ['array', 'max:'.$limits['files']],
            // Staff documents are PDF only, whatever a client may attach.
            'files.*.*' => ['file', 'mimes:pdf', 'max:'.$limits['file_kilobytes']],
            InquiryStatusRules::QUOTED_TOTAL => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            InquiryStatusRules::AMOUNT_RECEIVED => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            InquiryStatusRules::PAYMENT_METHOD => ['nullable', 'required_with:'.InquiryStatusRules::AMOUNT_RECEIVED, Rule::in(PaymentMethod::manualValues())],
            InquiryStatusRules::CONTRACT_TOTAL => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            InquiryStatusRules::AMOUNT_REFUNDED => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            InquiryStatusRules::COORDINATOR => ['nullable', 'integer'],
            QuotationApprovalRequests::APPROVER => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'note.required' => 'Add a note explaining this change.',
            'note.max' => 'Keep the note to 500 characters.',
            'to.required' => 'Choose the status to move to.',
            'files.*.*.mimes' => 'Documents must be PDFs.',
            InquiryStatusRules::PAYMENT_METHOD.'.required_with' => 'Choose how the payment was made.',
            InquiryStatusRules::PAYMENT_METHOD.'.in' => 'Choose cash, bank transfer or check.',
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
        return (string) $this->validated('note');
    }

    /** @return array<string, list<UploadedFile>> */
    public function uploads(): array
    {
        $files = [];

        foreach ((array) $this->file('files', []) as $type => $uploads) {
            $files[(string) $type] = array_values(array_filter(
                is_array($uploads) ? $uploads : [$uploads],
                fn ($upload): bool => $upload instanceof UploadedFile,
            ));
        }

        return $files;
    }

    /** The service coordinator a close names, when the move takes one (InquiryStatusRules::requiresCoordinator()). */
    public function coordinatorId(): ?int
    {
        $value = InquiryStatusRules::requiresCoordinator($this->track(), $this->to()) ? $this->validated(InquiryStatusRules::COORDINATOR) : null;

        return $value === null ? null : (int) $value;
    }

    /** The owner a quotation asks to approve it, when the move is a quote (QuotationApprovalRequests::pickApprover()). */
    public function approverId(): ?int
    {
        $value = $this->track() === InquiryStatusTrack::Sales && InquiryStatusRules::isQuote($this->to()) ? $this->validated(QuotationApprovalRequests::APPROVER) : null;

        return $value === null ? null : (int) $value;
    }

    /** The amount the target carries: the quoted total, the contract total, the amount received or the amount refunded. */
    public function amount(): ?string
    {
        $field = InquiryStatusRules::extraField($this->track(), $this->to());
        $value = $field === null ? null : $this->validated($field);

        return $value === null ? null : (string) $value;
    }

    /** How the payment the move records was made, when it records one. */
    public function paymentMethod(): ?PaymentMethod
    {
        $value = $this->amount() !== null && InquiryStatusRules::extraField($this->track(), $this->to()) === InquiryStatusRules::AMOUNT_RECEIVED
            ? $this->validated(InquiryStatusRules::PAYMENT_METHOD)
            : null;

        return $value === null ? null : PaymentMethod::from((string) $value);
    }
}
