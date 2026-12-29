<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plants', function (Blueprint $table) {
            $table->id();
            // Hanya angka: tabel users ada di database lain, jadi tidak ada foreign key maupun JOIN.
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name', 120);
            $table->string('category', 80);
            $table->string('location', 100);
            $table->date('acquired_date')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('watering_frequency')->default(7);
            $table->unsignedSmallInteger('fertilizing_frequency')->default(30);
            $table->string('fertilizer_type', 120);
            $table->string('image_url');
            $table->timestamps();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->enum('mode', ['watering', 'fertilizing']);
            $table->unsignedSmallInteger('frequency_days');
            $table->date('next_date')->index();
            $table->date('last_date')->nullable();
            $table->date('completed_date')->nullable();
            // Keadaan sebelum ditandai selesai, untuk undo dan kompensasi Saga.
            $table->date('prev_next_date')->nullable();
            $table->date('prev_last_date')->nullable();
            $table->uuid('last_event_id')->nullable()->index();
            $table->string('time_slot', 40)->default('Pagi Hari');
            $table->string('fertilizer_type', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['plant_id', 'mode']);
            $table->index(['user_id', 'mode']);
        });

        Schema::create('care_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plant_id')->index();
            $table->unsignedBigInteger('user_id');
            // Disalin agar riwayat tetap terbaca setelah tanamannya dihapus.
            $table->string('plant_name', 120);
            $table->string('plant_image');
            $table->enum('care_type', ['Penyiraman', 'Pemupukan']);
            $table->date('care_date');
            $table->text('notes')->nullable();
            $table->enum('saga_status', ['pending', 'confirmed', 'failed'])->default('pending');
            $table->uuid('event_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['user_id', 'care_date']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->char('idempotency_key', 64)->primary();
            $table->string('endpoint', 150);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_code')->nullable(); // NULL = masih diproses
            $table->longText('response_body')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 60);
            $table->uuid('event_id');
            $table->string('correlation_id', 64);
            $table->text('data');
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['outbox_events', 'idempotency_keys', 'care_histories', 'schedules', 'plants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
