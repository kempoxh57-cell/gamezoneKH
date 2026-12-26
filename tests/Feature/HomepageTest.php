<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_empty_store_renders_without_promotions(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
