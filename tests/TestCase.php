<?php

namespace Tests;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function makeEvent(array $attrs = []): Event
    {
        return Event::create($attrs + [
            'slug' => 'event-'.Str::lower(Str::random(6)),
            'name' => 'Test Night',
            'venue' => 'Sala Test',
            'city' => 'Iquique',
            'starts_at' => now()->addDays(3),
            'capacity' => 10,
            'price_clp' => 5000,
            'max_per_order' => 4,
        ]);
    }

    protected function makeStaff(bool $admin = false): User
    {
        return User::create([
            'name' => $admin ? 'Admin' : 'Door',
            'email' => Str::random(8).'@example.com',
            'password' => 'secret-pass-123',
            'is_admin' => $admin,
        ]);
    }
}
