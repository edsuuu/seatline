<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Instantes são inteiros em UTC: segundos em *_at, quartos de hora (segundos / 900) em *slot.
     *
     * O construtor do Laravel não tem CHECK e o SQLite não aceita incluir um depois da tabela criada. Por isso o
     * CHECK vai na definição da coluna, que os três bancos aceitam. O que compara duas colunas o MySQL só aceita
     * na tabela, e lá entra no fim.
     */
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('timezone');
            $table->rawColumn('offer_interval_minutes', 'integer check (offer_interval_minutes in (15, 30))')->default(30);
            $table->unsignedSmallInteger('min_notice_minutes')->default(60);
            $table->unsignedSmallInteger('horizon_days')->default(60);
            $table->unsignedSmallInteger('max_party_online')->default(8);
            $table->unsignedSmallInteger('cancel_until_minutes')->default(60);
            $table->unsignedSmallInteger('reservation_tolerance_minutes')->default(15);
            $table->unsignedSmallInteger('call_tolerance_minutes')->default(10);
            $table->boolean('auto_no_show')->default(true);
            $table->rawColumn('stay_minutes_small', 'integer check (stay_minutes_small > 0)')->default(90);
            $table->rawColumn('stay_minutes_medium', 'integer check (stay_minutes_medium > 0)')->default(105);
            $table->rawColumn('stay_minutes_large', 'integer check (stay_minutes_large > 0)')->default(120);
            $table->rawColumn('stay_minutes_xlarge', 'integer check (stay_minutes_xlarge > 0)')->default(150);
            $table->unsignedSmallInteger('max_active_per_contact')->default(2);
            $table->unsignedSmallInteger('retention_days')->default(90);
            $table->json('fixtures')->nullable();
            $table->unsignedBigInteger('booking_sequence')->default(0);
            $table->unsignedBigInteger('last_tick_at')->nullable();
        });

        Schema::create('service_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->rawColumn('weekday', 'integer check (weekday between 0 and 6)');
            $table->rawColumn('opens_at', 'integer check (opens_at between 0 and 1425 and opens_at % 15 = 0)');
            $table->rawColumn('closes_at', 'integer check (closes_at between 0 and 1425 and closes_at % 15 = 0)');
            $table->rawColumn('last_seating_minutes', 'integer check (last_seating_minutes >= 0)');

            $table->index('weekday');
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->text('token_encrypted')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->enum('source', ['public', 'staff', 'walk_in', 'waitlist']);
            $table->string('guest_name')->nullable();
            $table->string('guest_email')->nullable();
            $table->string('guest_phone')->nullable();
            $table->string('contact_hash', 64)->nullable()->index();
            $table->rawColumn('party_size', 'integer check (party_size > 0)');
            $table->unsignedBigInteger('start_slot');
            $table->rawColumn('slot_count', 'integer check (slot_count > 0)');
            $table->date('business_date');
            $table->foreignId('service_period_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', ['booked', 'seated', 'completed', 'cancelled', 'no_show'])->default('booked');
            $table->unsignedInteger('revision')->default(0);
            $table->string('table_label');
            $table->unsignedBigInteger('seated_at')->nullable();
            $table->unsignedBigInteger('left_at')->nullable();
            $table->unsignedBigInteger('cancelled_at')->nullable();
            $table->unsignedBigInteger('no_show_at')->nullable();
            $table->text('notes')->nullable();

            $table->index(['business_date', 'status']);
        });

        $isMySql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        Schema::create('dining_tables', function (Blueprint $table) use ($isMySql): void {
            $table->id();
            $table->string('label', 20)->unique();
            $table->enum('shape', ['round', 'square', 'rect']);
            $table->integer('x');
            $table->integer('y');
            $table->rawColumn('width', 'integer check (width > 0)');
            $table->rawColumn('height', 'integer check (height > 0)');
            $table->smallInteger('rotation')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('seated_reservation_id')->nullable()->constrained('reservations');
            $table->rawColumn('min_seats', 'integer check (min_seats > 0)');
            $table->rawColumn('max_seats', $isMySql ? 'integer' : 'integer check (max_seats >= min_seats)');
        });
        if ($isMySql) {
            DB::statement('alter table dining_tables add constraint dining_tables_seats_check check (max_seats >= min_seats)');
        }

        Schema::create('table_slots', function (Blueprint $table): void {
            $table->foreignId('table_id')->constrained('dining_tables');
            $table->unsignedBigInteger('slot');
            $table->foreignId('reservation_id')->index()->constrained();

            $table->primary(['table_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_slots');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('service_periods');
        Schema::dropIfExists('venues');
    }
};
