<?php

namespace Tests\Feature;

use Tests\TestCase;
use Sofa\ModelLocking\ServiceProvider;
use Illuminate\Support\Facades\Artisan;

class ServiceProviderTest extends TestCase
{
    private $stubs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stubs = realpath(__DIR__ . '/../../published');
    }

    public function test_flush_command_is_registered()
    {
        $this->assertArrayHasKey('locks:flush', Artisan::all());
    }

    public function test_config_is_published_under_its_tag()
    {
        $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'model-locking-config');

        $this->assertSame(config_path('model_locking.php'), $paths[$this->stubs . '/config.stub'] ?? null);
    }

    public function test_migration_is_published_under_its_tag()
    {
        $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'model-locking-migrations');

        $this->assertArrayHasKey($this->stubs . '/migration.stub', $paths);
        $this->assertMatchesRegularExpression(
            '#database/migrations/\d{4}_\d{2}_\d{2}_\d{6}_create_model_locks_table\.php$#',
            $paths[$this->stubs . '/migration.stub']
        );
    }

    public function test_provider_group_publishes_both_files()
    {
        $paths = ServiceProvider::pathsToPublish(ServiceProvider::class);

        $this->assertArrayHasKey($this->stubs . '/config.stub', $paths);
        $this->assertArrayHasKey($this->stubs . '/migration.stub', $paths);
    }

    public function test_migration_is_registered_as_a_publishable_migration()
    {
        $this->assertContains($this->stubs . '/migration.stub', ServiceProvider::publishableMigrationPaths());
    }
}
