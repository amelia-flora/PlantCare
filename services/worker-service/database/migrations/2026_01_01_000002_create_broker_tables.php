<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'broker';

    public function up(): void
    {
        $schema = Schema::connection('broker');

        $schema->create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        $schema->create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        $schema->create('circuit_breakers', function (Blueprint $table) {
            $table->string('service_name', 80)->primary();
            $table->enum('state', ['CLOSED', 'OPEN', 'HALF_OPEN'])->default('CLOSED');
            $table->unsignedInteger('failure_count')->default(0);
            $table->timestamp('changed_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['circuit_breakers', 'failed_jobs', 'jobs'] as $table) {
            Schema::connection('broker')->dropIfExists($table);
        }
    }
};
