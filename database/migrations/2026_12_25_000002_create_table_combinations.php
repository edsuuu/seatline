<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isMySql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        Schema::create('table_combinations', function (Blueprint $table) use ($isMySql): void {
            $table->id();
            $table->string('name', 80);
            $table->rawColumn('min_seats', 'integer check (min_seats > 0)');
            $table->rawColumn('max_seats', $isMySql ? 'integer' : 'integer check (max_seats >= min_seats)');
            $table->boolean('is_active')->default(true);
        });
        if ($isMySql) {
            DB::statement('alter table table_combinations add constraint table_combinations_seats_check check (max_seats >= min_seats)');
        }

        Schema::create('combination_table', function (Blueprint $table): void {
            $table->foreignId('table_combination_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_table_id')->index()->constrained();

            $table->primary(['table_combination_id', 'dining_table_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('combination_table');
        Schema::dropIfExists('table_combinations');
    }
};
