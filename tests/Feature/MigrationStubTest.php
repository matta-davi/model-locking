<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Migrations\Migration;

class MigrationStubTest extends TestCase
{
    private function stub()
    {
        return require __DIR__ . '/../../published/migration.stub';
    }

    public function testStubReturnsAnonymousMigrationInstance()
    {
        $this->assertInstanceOf(Migration::class, $this->stub());
    }

    public function testUpCreatesModelLocksTableWithExpectedColumns()
    {
        $columns = ['id', 'model_type', 'model_id', 'token', 'locked_until', 'user_id', 'created_at', 'updated_at'];

        $this->assertTrue(Schema::hasTable('model_locks'));
        $this->assertTrue(Schema::hasColumns('model_locks', $columns));
        $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing('model_locks'));
    }

    public function testUserIdAcceptsNull()
    {
        $now = now()->toDateTimeString();

        $this->app['db']->table('model_locks')->insert([
            'model_type' => 'post',
            'model_id' => 1,
            'token' => 'abc',
            'locked_until' => $now,
            'user_id' => null,
        ]);

        $this->assertNull($this->app['db']->table('model_locks')->first()->user_id);
    }

    public function testDownDropsTableAndIsIdempotent()
    {
        $migration = $this->stub();

        $migration->down();
        $this->assertFalse(Schema::hasTable('model_locks'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('model_locks'));
    }
}
