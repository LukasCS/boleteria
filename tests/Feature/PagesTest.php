<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages(): void
    {
        $event = $this->makeEvent(['name' => 'Cumbia Night', 'city' => 'Arica', 'price_clp' => 15000]);
        $this->makeEvent(['name' => 'Rock Night', 'city' => 'Calama']);

        $this->get('/')->assertOk()->assertSee('Cumbia Night')->assertSee('Rock Night')->assertSee('$15.000');
        $this->get('/?city=Arica')->assertOk()->assertSee('Cumbia Night')->assertDontSee('Rock Night');
        $this->get(route('events.show', $event))->assertOk()->assertSee('Get tickets')->assertSee('10 of 10 left');
        $this->get('/login')->assertOk();
        $this->get('/up')->assertOk();
    }

    public function test_sign_in_and_rate_limit(): void
    {
        $staff = $this->makeStaff();

        $this->post('/login', ['email' => $staff->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass-123'])->assertRedirect(route('staff.index'));
        $this->get(route('staff.index'))->assertOk();
        $this->post('/logout')->assertRedirect('/');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $staff->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass-123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
