<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('plant_id');
            $table->enum('mode', ['watering', 'fertilizing']);
            $table->date('remind_date');
            $table->enum('status', ['scheduled', 'sent', 'cancelled'])->default('scheduled');
            $table->timestamps();
            $table->unique(['plant_id', 'mode', 'remind_date']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plant_id')->nullable()->index();
            $table->enum('mode', ['watering', 'fertilizing'])->nullable();
            $table->string('title', 200);
            $table->text('message');
            $table->enum('trigger_type', ['due-today', 'overdue', 'care-failed']);
            $table->string('dedup_key', 180)->unique();
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'is_read']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('enable_in_app')->default(true);
            $table->boolean('enable_browser')->default(false);
            $table->time('remind_hour')->default('07:00:00');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('correlation_id', 64)->index();
            $table->string('event_name', 60);
            $table->uuid('event_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->text('payload');
            $table->timestamp('created_at')->nullable();
            $table->unique(['event_name', 'event_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notification_preferences', 'notifications', 'reminders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
