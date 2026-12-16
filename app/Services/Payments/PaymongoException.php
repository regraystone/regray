<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * A PayMongo call that did not succeed: the API refused it, or could not be
 * reached. The message carries PayMongo's error codes only, never a payload.
 */
class PaymongoException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
