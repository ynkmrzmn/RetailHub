<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('view-audit-logs');

        $logs = AuditLog::query()
            ->with('user')
            ->when($this->branchScope($request), fn ($q, $branchId) => $q->where('branch_id', $branchId))
            // e.g. "auth" matches auth.login, auth.failed and auth.logout
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', $request->input('action').'%'))
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->latest('id')
            ->paginate($this->perPage($request, 30));

        return AuditLogResource::collection($logs);
    }
}
