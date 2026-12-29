<?php

namespace Tests\Feature\Deployment;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeder_rejects_production_before_creating_records(): void
    {
        $this->app['env'] = 'production';
        try {
            app(DatabaseSeeder::class)->run();
            $this->fail('Fictional production data must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('DatabaseSeeder contains fictional data and may only run locally or in tests.', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('studios', 0);
        $this->assertDatabaseCount('concerts', 0);
    }

    public function test_default_seeder_remains_available_in_tests(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseHas('users', ['email' => 'test.user@dancepro.test']);
        $this->assertDatabaseHas('studios', ['slug' => 'dancepro-demo-studio']);
        $this->assertDatabaseHas('concerts', ['slug' => 'a-night-in-motion']);
    }
}
