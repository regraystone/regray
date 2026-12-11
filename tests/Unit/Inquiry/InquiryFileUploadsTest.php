<?php

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Policies\InquiryFileUploads;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function (): void {
    seedInquiryCatalog();
    $this->client = inquiryClient();
    $this->inquiry = makeInquiry($this->client);
    $this->uploads = new InquiryFileUploads;
});

it('lets only whoever moves sales upload a quotation or a job order: sales, and the admin', function (DocumentType $type): void {
    expect($this->uploads->allows(inquiryClient(Role::Sales), $type, $this->inquiry))->toBeTrue()
        ->and($this->uploads->allows(inquiryClient(Role::Admin), $type, $this->inquiry))->toBeTrue();

    foreach ([Role::Client, Role::Owner, Role::Marketing, Role::Accounting, Role::Technical, Role::Logistics] as $role) {
        $user = inquiryClient($role);

        expect($this->uploads->allows($user, $type, $this->inquiry))->toBeFalse("{$role->value} {$type->value}")
            ->and(fn () => $this->uploads->authorize($user, $type, $this->inquiry))->toThrow(AuthorizationException::class);
    }

    expect($this->uploads->allows($this->client, $type, $this->inquiry))->toBeFalse();
})->with([
    'quotation' => [DocumentType::Quotation],
    'job order' => [DocumentType::JobOrder],
]);

it('lets only whoever moves payment upload its documents: accounting, and the admin', function (DocumentType $type, string $message): void {
    expect($this->uploads->allows(inquiryClient(Role::Accounting), $type, $this->inquiry))->toBeTrue()
        ->and($this->uploads->allows(inquiryClient(Role::Admin), $type, $this->inquiry))->toBeTrue();

    foreach ([Role::Client, Role::Owner, Role::Marketing, Role::Sales, Role::Technical, Role::Logistics] as $role) {
        $user = inquiryClient($role);

        expect($this->uploads->allows($user, $type, $this->inquiry))->toBeFalse($role->value)
            ->and(fn () => $this->uploads->authorize($user, $type, $this->inquiry))->toThrow(AuthorizationException::class, $message);
    }
})->with([
    'billing statement' => [DocumentType::BillingStatement, 'Only accounting can upload a billing statement.'],
    'receipt' => [DocumentType::Receipt, 'Only accounting can upload a receipt.'],
    'invoice' => [DocumentType::Invoice, 'Only accounting can upload an invoice.'],
]);

it('lets the inquiry\'s client, and staff who may create inquiries, attach files to it', function (): void {
    $attach = fn ($user): bool => $this->uploads->allows($user, DocumentType::ClientAttachment, $this->inquiry);

    expect($attach($this->client))->toBeTrue()
        // Another client, never.
        ->and($attach(inquiryClient()))->toBeFalse()
        // Staff who may create inquiries (inquiries.create): admin, marketing and sales.
        ->and($attach(inquiryClient(Role::Sales)))->toBeTrue()
        ->and($attach(inquiryClient(Role::Marketing)))->toBeTrue()
        ->and($attach(inquiryClient(Role::Admin)))->toBeTrue();

    foreach ([Role::Owner, Role::Accounting, Role::Technical, Role::Logistics] as $role) {
        $user = inquiryClient($role);

        expect($attach($user))->toBeFalse($role->value)
            ->and(fn () => $this->uploads->authorize($user, DocumentType::ClientAttachment, $this->inquiry))
            ->toThrow(AuthorizationException::class, 'Only the inquiry\'s client, or staff who may create inquiries, can attach files to it.');
    }
});

it('asks for inquiries.create, not inquiries.edit, before staff attach', function (): void {
    $staff = inquiryClient(Role::Technical);
    $staff->givePermissionTo(Permission::InquiriesEdit->value);

    expect($this->uploads->allows($staff->fresh(), DocumentType::ClientAttachment, $this->inquiry))->toBeFalse();

    $staff->givePermissionTo(Permission::InquiriesCreate->value);

    expect($this->uploads->allows($staff->fresh(), DocumentType::ClientAttachment, $this->inquiry))->toBeTrue();
});
