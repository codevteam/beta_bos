<?php

namespace Tests\Feature;

use App\Services\ActivityEventService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class ActivityEventTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_activity_event_is_created_with_hash_chain(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $context = app(TenantContext::class);
        $context->set($tenant);

        $event = app(ActivityEventService::class)->record(
            'user.login.v1',
            'User',
            $user->id,
            metadata: ['ip' => '127.0.0.1'],
        );

        $this->assertNotNull($event->id);
        $this->assertSame($tenant->id, $event->tenant_id);
        $this->assertSame('user.login.v1', $event->name);
        $this->assertNull($event->previous_hash); // First record has no previous.

        $this->assertDatabaseHas('activity_events', [
            'tenant_id' => $tenant->id,
            'name' => 'user.login.v1',
            'actor_type' => 'User',
            'actor_id' => $user->id,
        ]);

        $context->clear();
    }

    public function test_subsequent_events_have_previous_hash(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();

        $context = app(TenantContext::class);
        $context->set($tenant);

        $service = app(ActivityEventService::class);

        $first = $service->record('user.login.v1', 'User', $user->id);
        $second = $service->record('product.viewed.v1', 'User', $user->id, metadata: ['product_id' => 42]);

        $this->assertNotNull($second->previous_hash);
        $this->assertNotSame($first->previous_hash, $second->previous_hash);

        $context->clear();
    }

    public function test_activity_events_are_append_only(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();

        $context = app(TenantContext::class);
        $context->set($tenant);

        $event = app(ActivityEventService::class)->record('user.login.v1', 'User', $user->id);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('append-only');

        $event->name = 'tampered';
        $event->save();

        $context->clear();
    }

    public function test_activity_event_requires_tenant_context(): void
    {
        $service = app(ActivityEventService::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('tenant context');

        $service->record('user.login.v1');
    }
}
