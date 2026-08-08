<?php

namespace Tests\Feature;

use App\Services\MediaStorageService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Mockery;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class MediaStorageFailureTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_false_storage_write_is_rejected_before_any_catalog_mutation(): void
    {
        [$tenant] = $this->setUpTenantMember();
        app(TenantContext::class)->set($tenant);

        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturnFalse();
        Storage::shouldReceive('disk')->once()->with('local')->andReturn($disk);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to write uploaded file.');

        app(MediaStorageService::class)->prepareUpload(UploadedFile::fake()->image('write-fails.jpg'));
    }
}
