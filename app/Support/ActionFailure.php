<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use RuntimeException;
use Throwable;

final class ActionFailure
{
    public static function message(Throwable $exception): string
    {
        if ($exception instanceof ValidationException) {
            return $exception->validator->errors()->first() ?: 'Please check the submitted values.';
        }

        if ($exception instanceof AuthorizationException) {
            return $exception->getMessage() ?: 'This action is unauthorized.';
        }

        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() >= 400 && $exception->getStatusCode() < 500) {
            return $exception->getMessage() ?: 'The requested action is not available.';
        }

        if ($exception::class === RuntimeException::class && str_starts_with($exception->getMessage(), 'Site verification failed for strategy [')) {
            return 'Site verification failed. Check the verification instructions and try again.';
        }

        report($exception);

        return 'The action could not be completed. Please try again.';
    }
}
