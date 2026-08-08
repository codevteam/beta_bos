<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Enums\MembershipRole;
use App\Http\Controllers\Controller;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * List active and pending members of the resolved tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $members = TenantMembership::query()
            ->where('tenant_id', $tenantId)
            ->with('user', 'inviter')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'user_name' => $m->user?->name,
                'user_email' => $m->user?->email,
                'role' => $m->role->value,
                'status' => $m->status,
                'invited_by' => $m->inviter?->only('id', 'name'),
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['members' => $members]);
    }

    /**
     * Invite a new member to the tenant.
     *
     * If the user exists by email, a membership is created directly.
     * If the user does not exist yet, a pending membership is created and the
     * user must register/login later to activate it (invitation link flow).
     *
     * Only TenantOwner may invite members.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', 'in:store_manager,order_operator,content_editor'],
        ]);

        $membership = $request->attributes->get('currentMembership');
        $tenantId = $membership->tenant_id;
        $inviter = $request->user();

        $email = mb_strtolower($data['email']);
        $role = MembershipRole::from($data['role']);

        // Cannot invite someone who already has a membership in this tenant.
        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser) {
            $alreadyMember = TenantMembership::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $existingUser->getKey())
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'email' => ['This user is already a member of this store.'],
                ]);
            }
        }

        return DB::transaction(function () use ($email, $existingUser, $role, $tenantId, $inviter, $request): JsonResponse {
            // Create the user first when none exists, so the membership always
            // has a non-null user_id. The placeholder user activates later via
            // an invitation link (first login sets a real password).
            $user = $existingUser ?? User::create([
                'name' => 'Pending',
                'email' => $email,
                'password' => bcrypt(Str::random(32)),
                'status' => 'active',
            ]);

            $newMembership = TenantMembership::create([
                'tenant_id' => $tenantId,
                'user_id' => $user->getKey(),
                'role' => $role,
                'status' => $existingUser ? 'active' : 'pending',
                'invited_by' => $inviter->getKey(),
            ]);

            $this->audit->log(
                'member.invited',
                TenantMembership::class,
                $newMembership->getKey(),
                null,
                [
                    'tenant_id' => $tenantId,
                    'user_email' => $email,
                    'role' => $newMembership->role->value,
                    'status' => $newMembership->status,
                ],
                $request,
            );

            return response()->json([
                'id' => $newMembership->id,
                'user_email' => $email,
                'role' => $newMembership->role->value,
                'status' => $newMembership->status,
            ], 201);
        });
    }

    /**
     * Change a member's role or deactivate them.
     *
     * The last TenantOwner cannot be removed or demoted.
     * Only TenantOwner may modify memberships.
     */
    public function update(Request $request, TenantMembership $membership): JsonResponse
    {
        $currentMembership = $request->attributes->get('currentMembership');
        if ($membership->tenant_id !== $currentMembership->tenant_id) {
            abort(404);
        }

        $data = $request->validate([
            'role' => ['sometimes', 'string', 'in:tenant_owner,store_manager,order_operator,content_editor'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ]);

        $before = $membership->only(['role', 'status']);

        // Prevent demoting or deactivating the last owner.
        if (isset($data['role']) && $data['role'] !== MembershipRole::TenantOwner->value
            || isset($data['status']) && $data['status'] !== 'active'
        ) {
            if ($membership->role === MembershipRole::TenantOwner) {
                $ownerCount = TenantMembership::query()
                    ->where('tenant_id', $membership->tenant_id)
                    ->where('role', MembershipRole::TenantOwner)
                    ->where('status', 'active')
                    ->count();

                if ($ownerCount <= 1) {
                    throw ValidationException::withMessages([
                        'role' => ['Cannot remove or demote the last tenant owner.'],
                    ]);
                }
            }
        }

        if (isset($data['role'])) {
            $membership->role = MembershipRole::from($data['role']);
        }
        if (isset($data['status'])) {
            $membership->status = $data['status'];
        }
        $membership->save();

        $after = $membership->only(['role', 'status']);

        $this->audit->log(
            'member.updated',
            TenantMembership::class,
            $membership->getKey(),
            $before,
            $after,
            $request,
        );

        return response()->json([
            'id' => $membership->id,
            'user_id' => $membership->user_id,
            'role' => $membership->role->value,
            'status' => $membership->status,
        ]);
    }
}
