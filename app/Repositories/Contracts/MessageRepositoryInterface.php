<?php

namespace App\Repositories\Contracts;

use App\Enums\InquiryStatus;
use App\Enums\MessageType;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\SalesStatus;
use App\Models\Message;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

interface MessageRepositoryInterface
{
    /**
     * A page of a conversation's messages, oldest first, removed ones included.
     *
     * With `$before`, the newest `$limit` messages older than it, and `hasMore`
     * says whether anything older is left. With `$after`, the oldest `$limit`
     * messages newer than it, and `hasMore` says whether anything newer is left.
     * With neither, the newest `$limit`.
     *
     * @return array{messages: Collection<int, Message>, hasMore: bool}
     */
    public function page(int $conversationId, ?int $before, ?int $after, int $limit): array;

    public function find(int $id): ?Message;

    /** A message by id, removed ones included. */
    public function findWithTrashed(int $id): ?Message;

    public function findByClientKey(int $conversationId, string $clientKey): ?Message;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Message;

    /**
     * Record the files sent with a message. They are already on the disk.
     *
     * @param  list<array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int}>  $files
     */
    public function addAttachments(Message $message, array $files): void;

    public function updateBody(Message $message, string $body, CarbonInterface $editedAt): Message;

    public function remove(Message $message): Message;

    /**
     * Post an inquiry card once: a snapshot of the inquiry's display status and
     * its three role statuses, NULL for a stage that has not started. Returns
     * null when the same snapshot is already in the conversation, which is what a retried listener will find. Posted now
     * unless `$postedAt` says when.
     */
    public function createInquiryCardOnce(
        int $conversationId,
        int $inquiryId,
        InquiryStatus $status,
        ?SalesStatus $salesStatus,
        ?PaymentStatus $paymentStatus,
        ?ProcessStatus $processStatus,
        ?CarbonInterface $postedAt = null,
    ): ?Message;

    /**
     * Post a schedule card once per status and revision, with the appointment's
     * arrival and reason as that change left them. Returns null when the same
     * card is already in the conversation, which is what a retried listener
     * will find.
     */
    public function createScheduleCardOnce(int $conversationId, int $scheduleId, string $announcedStatus, int $revision, CarbonInterface $arrivalAt, ?string $reason): ?Message;

    /**
     * Post a quotation card once per conversation and quotation document, with
     * what it shows (QuotationCardSnapshot). Returns null when that document's
     * card is already in the conversation, which is what a retried listener
     * will find. Posted now unless `$postedAt` says when.
     *
     * @param  array{fileName: string, storedName: string, sizeBytes: int, revision: int|null, materialCount: int, inquiryName: string, reference: string}  $snapshot  QuotationCardSnapshot::of()
     */
    public function createQuotationCardOnce(int $conversationId, int $inquiryId, int $inquiryFileId, array $snapshot, ?CarbonInterface $postedAt = null): ?Message;

    /**
     * Post a payment request card (its request) or a payment receipt card
     * (its online payment) once per conversation and subject. Returns null
     * when that card is already in the conversation, which is what a retried
     * listener will find.
     */
    public function createPaymentCardOnce(int $conversationId, int $inquiryId, MessageType $type, int $subjectId): ?Message;

    /**
     * The cards that show a payment request, in whichever threads they were
     * posted, for telling those threads it changed.
     *
     * @return Collection<int, Message>
     */
    public function paymentRequestCards(int $paymentRequestId): Collection;

    /** Whether the message belongs to the conversation. */
    public function belongsTo(int $messageId, int $conversationId): bool;

    /** Load what a message resource reads. */
    public function loadForDisplay(Message $message): Message;
}
