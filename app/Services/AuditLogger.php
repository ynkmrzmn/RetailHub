<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes the audit trail: who did what, to which record, from which IP address.
 */
class AuditLogger
{
    /** Never copy these into the audit trail, even by accident. */
    private const REDACTED = ['password', 'remember_token', 'token'];

    public function log(
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        ?User $user = null,
        ?int $branchId = null,
    ): AuditLog {
        $request = request();
        $user ??= $request?->user();

        return AuditLog::create([
            'user_id' => $user?->id,
            'branch_id' => $branchId ?? $subject?->getAttribute('branch_id') ?? $user?->branch_id,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old),
            'new_values' => $this->clean($new),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
        ]);
    }

    private function clean(array $values): ?array
    {
        $values = Arr::except($values, self::REDACTED);

        return $values === [] ? null : $values;
    }
}
