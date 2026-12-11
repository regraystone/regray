<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Inquiry;
use App\Models\QuotationLetter;
use App\Models\User;

/**
 * Quotation letters are sales' work: whoever may move an inquiry's sales
 * status (and so upload its quotation) drafts, opens and changes them, for
 * an inquiry they read (Inquiry::isVisibleTo()). The controller answers 404
 * for a letter refused here, as for an inquiry outside the reader's scope.
 */
class QuotationLetterPolicy
{
    public function create(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesStatusSales->value) && $inquiry->isVisibleTo($user);
    }

    public function view(User $user, QuotationLetter $letter): bool
    {
        return $user->can(Permission::InquiriesStatusSales->value) && $letter->inquiry->isVisibleTo($user);
    }

    public function update(User $user, QuotationLetter $letter): bool
    {
        return $this->view($user, $letter);
    }
}
