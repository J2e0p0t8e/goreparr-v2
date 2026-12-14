<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $hiddenPath = config('bot.hidden_admin_path', 'work');

        $this->get('/')->assertStatus(404);
        $this->get("/{$hiddenPath}")->assertRedirect("/{$hiddenPath}/login");
        $this->get('/ping')->assertStatus(200);
    }
}
