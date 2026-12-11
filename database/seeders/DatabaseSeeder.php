<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\User;
use App\Services\DoorCheck;
use App\Services\TicketSales;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data. Every event, venue and buyer here is made up.
 * Sign in as admin@example.com or door@example.com, password boleteria-demo.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::exists()) {
            $this->command?->info('Demo data already present, nothing to do.');

            return;
        }
        mt_srand(61);

        $admin = User::create(['name' => 'Admin Demo', 'email' => 'admin@example.com', 'password' => 'boleteria-demo', 'is_admin' => true]);
        User::create(['name' => 'Door Demo', 'email' => 'door@example.com', 'password' => 'boleteria-demo']);

        $events = [
            ['Noche de Cumbia en el Puerto', 'Sala Muelle', 'Iquique', 3, 300, 8000],
            ['Festival Rock del Desierto', 'Galpón Salitre', 'Antofagasta', 6, 800, 15000],
            ['Jazz bajo la Camanchaca', 'Club Faro', 'Arica', 9, 120, 12000],
            ['Stand-up en Calama', 'Centro Cultural Cobre', 'Calama', 12, 250, 10000],
            ['Folclor Andino', 'Casa Llareta', 'San Pedro de Atacama', 15, 90, 0],
            ['Metal Pampino', 'Bar Socavón', 'Iquique', 20, 200, 9000],
            ['Electrónica en la Duna', 'Mirador Duna', 'Copiapó', 27, 600, 18000],
            ['Pequeño recital acústico', 'Bodega Oasis', 'La Serena', 4, 40, 5000],
        ];

        $sales = app(TicketSales::class);
        $door = app(DoorCheck::class);
        $first = ['Camila', 'Diego', 'Valentina', 'Matías', 'Fernanda', 'Tomás', 'Javiera', 'Benjamín', 'Antonia', 'Vicente', 'Josefa', 'Martín'];
        $last = ['Rojas', 'Muñoz', 'Díaz', 'Pérez', 'Soto', 'Contreras', 'Silva', 'Torres', 'Araya', 'Flores'];

        foreach ($events as $i => [$name, $venue, $city, $days, $capacity, $price]) {
            $event = Event::create([
                'slug' => Str::slug($name),
                'name' => $name,
                'venue' => $venue,
                'city' => $city,
                'starts_at' => now()->addDays($days)->setTime(21, 0),
                'capacity' => $capacity,
                'price_clp' => $price,
                'max_per_order' => 6,
                'description' => 'Demo event. The name, venue and line-up are made up.',
            ]);

            // Sell between about a third and all of the seats.
            $target = $i === 7 ? $capacity : (int) ($capacity * mt_rand(35, 85) / 100);
            while ($event->sold < $target) {
                $q = min(mt_rand(1, 4), $target - $event->sold);
                $buyer = $first[mt_rand(0, count($first) - 1)].' '.$last[mt_rand(0, count($last) - 1)];
                $sales->buy($event, $buyer, Str::slug($buyer, '.').mt_rand(1, 999).'@example.com', $q);
            }

            // The first event already has people inside.
            if ($i === 0) {
                foreach ($event->tickets()->orderBy('number')->limit(60)->get() as $ticket) {
                    $door->scan($event, $ticket->payload(), $admin);
                }
            }
        }

        $this->command?->info('Seeded '.Event::count().' events, '.\App\Models\Order::count().' orders, '.\App\Models\Ticket::count().' tickets.');
        $this->command?->info('Staff sign-ins: admin@example.com and door@example.com, password boleteria-demo');
    }
}
