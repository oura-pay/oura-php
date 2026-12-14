<?php

declare(strict_types=1);

namespace OuraPayment;

/** Raised for every non-2xx API response and transport failure. */
class OuraError extends \Exception
{
    public string $errorCode;
    /** HTTP status, or 0 for connection errors. */
    public int $status;
    /** @var mixed */
    public $details;
    public ?string $requestId;

    /** @param mixed $details */
    public function __construct(string $code, string $message, int $status, $details = null, ?string $requestId = null)
    {
        parent::__construct($message);
        $this->errorCode = $code;
        $this->status = $status;
        $this->details = $details;
        $this->requestId = $requestId;
    }
}
