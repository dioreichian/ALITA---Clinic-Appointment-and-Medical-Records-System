<?php
declare(strict_types=1);

function safeErrorMessage(Throwable $error): string
{
    if ($error instanceof ClinicException || $error instanceof InvalidArgumentException) {
        return $error->getMessage();
    }

    error_log('ALITA request error: ' . get_class($error) . ': ' . $error->getMessage());
    return 'Unable to complete this request. Please try again.';
}
