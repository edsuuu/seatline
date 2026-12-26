<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Sem destinatário, assunto ou texto: tudo é montado da reserva ou da entrada da fila na hora da entrega.
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->enum('kind', ['reservation_confirmed', 'reservation_cancelled', 'waitlist_joined', 'waitlist_called']);
            $table->enum('status', ['pending', 'sent', 'failed', 'link_only'])->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('next_attempt_at');
            $table->string('last_error')->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained();
            $table->foreignId('waitlist_entry_id')->nullable()->constrained();
            $table->unsignedBigInteger('sent_at')->nullable();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
