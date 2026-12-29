<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackTest extends TestCase
{
    use DatabaseMigrations;

    public function test_all_migrations_can_be_rolled_back_and_run_again(): void
    {
        $columns = Schema::getColumnListing('courses');

        $this->artisan('migrate:reset')->assertExitCode(0);
        $this->assertFalse(Schema::hasTable('courses'));

        $this->artisan('migrate')->assertExitCode(0);
        $this->assertSame($columns, Schema::getColumnListing('courses'));
    }
}
