<?php

namespace App\Support;

use Exception;

/** A rule the user can act on. Rendered as {message, code} with a 4xx status. */
class BusinessException extends Exception
{
    public function __construct(string $message, public readonly string $errorCode = 'rule', public readonly int $status = 422, public readonly array $extra = [])
    {
        parent::__construct($message);
    }

    public function render() { return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode] + $this->extra, $this->status); }

    public function report(): bool { return true; } // handled; do not fill the error log
}
