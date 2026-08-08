<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Enums\MembershipRole;
use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * List all settings for the resolved tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $settings = StoreSetting::query()
            ->where('tenant_id', $tenantId)
            ->get()
            ->map(fn ($s) => [
                'key' => $s->key,
                'value' => $s->value_json,
                'updated_at' => $s->updated_at?->toIso8601String(),
            ]);

        return response()->json(['settings' => $settings]);
    }

    /**
     * Update (or create) a setting key.
     *
     * Only TenantOwner and StoreManager may modify settings.
     * Sensitive keys (payment credentials, API keys) should be stored in
     * notification_channels or encrypted columns.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $data = $request->validate([
            'value' => ['required', 'array'],
        ]);

        $membership = $request->attributes->get('currentMembership');

        if (! in_array($membership->role, [MembershipRole::TenantOwner, MembershipRole::StoreManager], true)) {
            abort(403);
        }

        $before = StoreSetting::query()
            ->where('tenant_id', $membership->tenant_id)
            ->where('key', $key)
            ->first();

        $setting = DB::transaction(function () use ($membership, $key, $data, $before, $request): StoreSetting {
            $setting = StoreSetting::updateOrCreate(
                ['tenant_id' => $membership->tenant_id, 'key' => $key],
                [
                    'value_json' => $data['value'],
                    'updated_by' => $request->user()->getKey(),
                ],
            );

            $this->audit->log(
                'store_setting.updated',
                StoreSetting::class,
                $membership->tenant_id.':'.$setting->key,
                $before ? $before->only(['key', 'value_json']) : null,
                ['key' => $setting->key, 'value_json' => $setting->value_json],
                $request,
            );

            return $setting;
        });

        return response()->json([
            'key' => $setting->key,
            'value' => $setting->value_json,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ]);
    }
}
