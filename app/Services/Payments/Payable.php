<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Enums\SalesStatus;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a payment request or an online payment pays toward: an inquiry, or
 * one of its out-of-scope back jobs. Both keep the inquiry: the cards go to
 * its thread, and the client is its client.
 *
 * - **An inquiry** is billed on its contract total (or, billed before that
 *   was asked for, its quoted total), and its payments go to its ledger
 *   (`payment_transactions`).
 * - **A back job** is billed on its own contract total, and its payments go
 *   to `back_job_payments`, apart from the inquiry's figures and the sales
 *   reports. Only the request cards in the chat reach the client: a client
 *   never opens a back job's page.
 */
final class Payable
{
    private function __construct(
        public readonly Inquiry $inquiry,
        public readonly ?BackJob $backJob,
    ) {}

    public static function ofInquiry(Inquiry $inquiry): self
    {
        return new self($inquiry, null);
    }

    /** @param  Inquiry|null  $inquiry  Its inquiry, when already at hand; read from the back job otherwise. */
    public static function ofBackJob(BackJob $backJob, ?Inquiry $inquiry = null): self
    {
        return new self($inquiry ?? $backJob->inquiry, $backJob);
    }

    public static function forRequest(PaymentRequest $request): self
    {
        $request->loadMissing(['inquiry', 'backJob']);

        return $request->back_job_id === null
            ? self::ofInquiry($request->inquiry)
            : self::ofBackJob($request->backJob, $request->inquiry);
    }

    public static function forPayment(OnlinePayment $payment): self
    {
        $payment->loadMissing(['inquiry', 'backJob']);

        return $payment->back_job_id === null
            ? self::ofInquiry($payment->inquiry)
            : self::ofBackJob($payment->backJob, $payment->inquiry);
    }

    public function isBackJob(): bool
    {
        return $this->backJob !== null;
    }

    /** INQ-… for an inquiry, BJ-… for a back job. */
    public function reference(): string
    {
        return $this->backJob->reference ?? $this->inquiry->reference;
    }

    /** The inquiry's name, or the back job's title. */
    public function name(): string
    {
        return $this->backJob->title ?? $this->inquiry->name;
    }

    /** "inquiry INQ-…" or "back job BJ-…", as a sentence names it. */
    public function describe(): string
    {
        return ($this->isBackJob() ? 'back job ' : 'inquiry ').$this->reference();
    }

    /**
     * The same, read again holding its row lock: the back job's, or the
     * inquiry's. Every balance check and payment on it runs under this lock.
     */
    public function lockForUpdate(): self
    {
        if ($this->backJob !== null) {
            $backJob = BackJob::query()->whereKey($this->backJob->id)->lockForUpdate()->firstOrFail();
            $backJob->setRelation('inquiry', $this->inquiry);

            return new self($this->inquiry, $backJob);
        }

        return new self(Inquiry::query()->whereKey($this->inquiry->id)->lockForUpdate()->firstOrFail(), null);
    }

    /**
     * Whether it can be paid now: the client approved the quotation (sales
     * `won`) and accounting has billed it and is still collecting (payment
     * `awaiting` or `partial`); for a back job, also not cancelled.
     */
    public function isPayable(): bool
    {
        $subject = $this->backJob ?? $this->inquiry;

        return $subject->sales_status === SalesStatus::Won
            && in_array($subject->payment_status, [PaymentStatus::Awaiting, PaymentStatus::Partial], true)
            && ! ($this->backJob?->isCancelled() ?? false);
    }

    /** What it is billed at, in centavos, or null before it has an amount. */
    public function totalCentavos(): ?int
    {
        $total = $this->backJob !== null
            ? $this->backJob->contract_total
            : $this->inquiry->contract_total ?? $this->inquiry->quoted_total;

        return $total === null ? null : (int) round((float) $total * 100);
    }

    /**
     * Narrow a query on `payment_requests` or `online_payments` to the rows
     * for this: the back job's, or the inquiry's own (not its back jobs').
     *
     * @template TModel of PaymentRequest|OnlinePayment
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query): Builder
    {
        return $this->backJob !== null
            ? $query->where('back_job_id', $this->backJob->id)
            : $query->where('inquiry_id', $this->inquiry->id)->whereNull('back_job_id');
    }

    /** @return array{inquiry_id: int, back_job_id: int|null} */
    public function keys(): array
    {
        return ['inquiry_id' => $this->inquiry->id, 'back_job_id' => $this->backJob?->id];
    }
}
