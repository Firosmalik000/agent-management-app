<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_renders_the_welcome_inertia_page(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('canRegister')
        );
    }

    public function test_authenticated_home_uses_branded_chat_workspace(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user->fresh())->get('/')->assertRedirect('/chat');
        $this->get('/chat')->assertInertia(fn (Assert $page) => $page->component('chat/workspace')->where('name', 'Personal AI OS'));
    }
}
