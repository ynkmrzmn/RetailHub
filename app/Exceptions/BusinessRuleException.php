<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when a request is valid but breaks a business rule, for example
 * redeeming more points than a member has. Shown to the user as a 422.
 */
class BusinessRuleException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }

    /** Expected situations, not bugs, so keep them out of the error log. */
    public function report(): void
    {
        //
    }
}
