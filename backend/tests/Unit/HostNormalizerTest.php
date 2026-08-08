<?php

namespace Tests\Unit;

use App\Tenancy\HostNormalizer;
use PHPUnit\Framework\TestCase;

class HostNormalizerTest extends TestCase
{
    public function test_it_normalizes_a_domain_name(): void
    {
        $normalizer = new HostNormalizer;

        $this->assertSame('store.beta-bos.test', $normalizer->normalize('Store.Beta-Bos.Test.'));
    }

    public function test_it_rejects_invalid_or_ip_hosts(): void
    {
        $normalizer = new HostNormalizer;

        $this->assertNull($normalizer->normalize('bad host'));
        $this->assertNull($normalizer->normalize('127.0.0.1'));
    }
}
