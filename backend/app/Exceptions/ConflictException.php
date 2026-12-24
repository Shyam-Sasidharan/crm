<?php

namespace App\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ConflictException extends RuntimeException
{
    public function __construct(
        string $message = 'The request conflicts with the current state of the resource.',
        public readonly int $statusCode = Response::HTTP_CONFLICT,
    ) {
        parent::__construct($message, $statusCode);
    }
}
