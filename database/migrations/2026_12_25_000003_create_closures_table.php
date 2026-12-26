<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // As datas são do dia de serviço. Sem turno, o bloqueio vale para o dia inteiro.
    public function up(): void
    {
        Schema::create('closures', function (Blueprint $table): void {
            $table->id();
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->foreignId('service_period_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closures');
    }
};
