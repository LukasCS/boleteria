<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('venue');
            $table->string('city');
            $table->dateTime('starts_at')->index();
            $table->unsignedInteger('capacity');
            // Tickets sold so far. Only ever changed by one conditional
            // UPDATE (see TicketSales), so it can never pass capacity.
            $table->unsignedInteger('sold')->default(0);
            $table->unsignedInteger('price_clp')->default(0);
            $table->unsignedTinyInteger('max_per_order')->default(6);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('public_id', 40)->unique();
            $table->string('buyer_name');
            $table->string('buyer_email');
            $table->unsignedTinyInteger('quantity');
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('code', 26)->unique();
            $table->unsignedInteger('number');
            $table->dateTime('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'number']);
            $table->index(['event_id', 'checked_in_at']);
        });

        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 20);
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scans');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('events');
    }
};
