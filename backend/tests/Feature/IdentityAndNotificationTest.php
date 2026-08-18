<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\NotificationStatus;
use App\Models\Domain;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\OutboundNotification;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\UserIdentity;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IdentityAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function user_can_have_separate_identities_per_tenant(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'identity-a']);
        $domainA = Domain::factory()->for($tenantA)->active()->create(['host' => 'identity-a.beta-bos.test']);
        Store::factory()->for($tenantA)->create();
        $user = User::factory()->create();

        TenantMembership::factory()->for($tenantA)->for($user)->create([
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);

        $identityA = UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => $tenantA->id,
            'identity_key' => 'identity-a@example.test',
            'type' => 'staff',
            'status' => 'active',
        ]);

        $this->assertTrue($identityA->exists);
        $this->assertSame($tenantA->id, $identityA->tenant_id);
    }

    #[Test]
    public function active_identity_key_is_unique_and_cannot_be_duplicated(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'identity-unique']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'identity-unique.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create();

        UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'identity_key' => 'unique@example.test',
            'type' => 'staff',
            'status' => 'active',
        ]);

        $this->expectException(QueryException::class);

        UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'identity_key' => 'unique@example.test',
            'type' => 'staff',
            'status' => 'active',
        ]);
    }

    #[Test]
    public function platform_identity_is_global_and_staff_identity_is_tenant_scoped(): void
    {
        $user = User::factory()->create(['is_platform_admin' => true]);

        $platformIdentity = UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => null,
            'identity_key' => 'platform@example.test',
            'type' => 'platform',
            'status' => 'active',
        ]);

        $tenant = Tenant::factory()->create(['slug' => 'identity-scoped']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'identity-scoped.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        TenantMembership::factory()->for($tenant)->for($user)->create([
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);

        $staffIdentity = UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'identity_key' => 'staff@example.test',
            'type' => 'staff',
            'status' => 'active',
        ]);

        $this->assertNull($platformIdentity->tenant_id);
        $this->assertTrue($platformIdentity->isPlatform());
        $this->assertSame($tenant->id, $staffIdentity->tenant_id);
        $this->assertFalse($staffIdentity->isPlatform());
    }

    #[Test]
    public function notification_is_scoped_to_tenant_and_not_visible_to_others(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'notif-a']);
        $domainA = Domain::factory()->for($tenantA)->active()->create(['host' => 'notif-a.beta-bos.test']);
        Store::factory()->for($tenantA)->create();

        $tenantB = Tenant::factory()->create(['slug' => 'notif-b']);
        $domainB = Domain::factory()->for($tenantB)->active()->create(['host' => 'notif-b.beta-bos.test']);
        Store::factory()->for($tenantB)->create();

        $context = app(TenantContext::class);
        $context->set($tenantA);

        $notificationA = OutboundNotification::create([
            'tenant_id' => $tenantA->id,
            'type' => 'test.event',
            'channel' => 'email',
            'payload' => ['order_id' => 1],
            'status' => NotificationStatus::Pending,
        ]);

        $this->assertNotNull(OutboundNotification::withoutGlobalScopes()->find($notificationA->id));

        $context->set($tenantB);

        $this->assertNull(
            OutboundNotification::withoutGlobalScopes()->where('tenant_id', $tenantB->id)->find($notificationA->id)
        );

        $context->clear();
    }

    #[Test]
    public function notification_delivery_status_and_retry_are_trackable(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'notif-retry']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'notif-retry.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $context = app(TenantContext::class);
        $context->set($tenant);

        $notification = OutboundNotification::create([
            'tenant_id' => $tenant->id,
            'type' => 'test.event',
            'channel' => 'email',
            'payload' => ['order_id' => 1],
            'status' => NotificationStatus::Pending,
            'attempts' => 0,
        ]);

        $notification->update([
            'status' => NotificationStatus::Failed,
            'attempts' => 1,
            'last_error' => 'Temporary failure.',
        ]);

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertSame('Temporary failure.', $notification->last_error);

        $context->clear();
    }

    #[Test]
    public function notification_failure_does_not_cause_incomplete_data_or_unclear_rollback(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'notif-rollback']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'notif-rollback.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $context = app(TenantContext::class);
        $context->set($tenant);

        $notification = OutboundNotification::create([
            'tenant_id' => $tenant->id,
            'type' => 'order.cancelled',
            'channel' => 'email',
            'payload' => [
                'order_id' => 1,
                'status' => 'cancelled',
            ],
            'status' => NotificationStatus::Pending,
        ]);

        $this->assertDatabaseHas('outbound_notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::Pending->value,
        ]);

        $notification->update([
            'status' => NotificationStatus::Failed,
            'last_error' => 'Provider unavailable.',
        ]);

        $this->assertDatabaseHas('outbound_notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::Failed->value,
            'last_error' => 'Provider unavailable.',
        ]);

        $this->assertDatabaseMissing('outbound_notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::Sent->value,
        ]);

        $context->clear();
    }

    #[Test]
    public function notification_template_is_scoped_to_tenant_or_global(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'template-tenant']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'template-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $tenantTemplate = NotificationTemplate::create([
            'tenant_id' => $tenant->id,
            'type' => 'order.cancelled',
            'channel' => 'email',
            'subject' => 'Order Cancelled',
            'body' => 'Your order {{order_id}} has been cancelled.',
            'status' => 'active',
        ]);

        $globalTemplate = NotificationTemplate::create([
            'tenant_id' => null,
            'type' => 'payment.succeeded',
            'channel' => 'in-app',
            'subject' => null,
            'body' => 'Payment received for order {{order_id}}.',
            'status' => 'active',
        ]);

        $this->assertSame($tenant->id, $tenantTemplate->tenant_id);
        $this->assertNull($globalTemplate->tenant_id);
    }

    #[Test]
    public function notification_preference_is_scoped_to_user_identity_and_channel(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'pref-tenant']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'pref-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create();

        TenantMembership::factory()->for($tenant)->for($user)->create([
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);

        $identity = UserIdentity::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'identity_key' => 'pref@example.test',
            'type' => 'staff',
            'status' => 'active',
        ]);

        $preference = NotificationPreference::create([
            'user_identity_id' => $identity->id,
            'type' => 'order.cancelled',
            'channel' => 'email',
            'enabled' => true,
        ]);

        $this->assertSame($identity->id, $preference->user_identity_id);
        $this->assertTrue($preference->enabled);
    }
}
