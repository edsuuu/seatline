<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Instantes (*_at) são inteiros em UTC, como nas outras tabelas.
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->text('token_encrypted')->nullable();
            $table->enum('source', ['door', 'staff']);
            $table->string('guest_name')->nullable();
            $table->string('guest_email')->nullable();
            $table->string('guest_phone')->nullable();
            $table->rawColumn('party_size', 'integer check (party_size > 0)');
            $table->date('business_date');
            $table->enum('status', ['waiting', 'called', 'seated', 'left', 'removed', 'no_show'])->default('waiting');
            $table->unsignedBigInteger('joined_at');
            $table->unsignedBigInteger('called_at')->nullable();
            $table->unsignedBigInteger('call_expires_at')->nullable();
            $table->unsignedBigInteger('seated_at')->nullable();
            $table->unsignedBigInteger('closed_at')->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained();
            $table->unsignedSmallInteger('quoted_low_minutes')->nullable();
            $table->unsignedSmallInteger('quoted_high_minutes')->nullable();
            $table->boolean('quote_is_initial')->default(false);

            $table->index(['business_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
