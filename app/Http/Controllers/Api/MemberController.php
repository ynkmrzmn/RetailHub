<?php

namespace App\Http\Controllers\Api;

use App\Enums\MemberTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Member;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $members = Member::search($request->string('search')->trim()->value())
            ->when($request->filled('tier'), fn ($q) => $q->where('tier', $request->input('tier')))
            ->latest('id')
            ->paginate($this->perPage($request, 20));

        return MemberResource::collection($members);
    }

    /** Find a member at the till by phone number or card number. */
    public function lookup(Request $request): MemberResource
    {
        $request->validate(['q' => ['required', 'string', 'max:20']]);
        $q = $request->string('q')->trim()->value();
        $phone = StoreMemberRequest::normalisePhone($q);

        $member = Member::where('member_no', strtoupper($q))
            ->when($phone !== '', fn ($query) => $query->orWhere('phone', $phone))
            ->firstOrFail();

        return (new MemberResource($member))->withContact();
    }

    public function store(StoreMemberRequest $request, AuditLogger $audit): MemberResource
    {
        $member = Member::create([
            ...$request->validated(),
            'tier' => MemberTier::Silver,
            'registered_branch_id' => $request->user()->branch_id,
        ]);

        $audit->log('member.registered', $member, [], $member->only(['member_no', 'name']));

        return (new MemberResource($member->refresh()))->withContact();
    }

    public function show(Member $member): MemberResource
    {
        $this->authorize('view', $member);

        $member->load(['pointTransactions' => fn ($q) => $q->limit(25)]);

        return (new MemberResource($member))->withContact();
    }
}
