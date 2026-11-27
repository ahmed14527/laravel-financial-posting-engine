<?php

namespace Tests\Feature;

use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $this->withoutVite();
        $this->seed(AccountSeeder::class);

        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
