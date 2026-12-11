<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('canal_id');
            $table->string('video_id', 16)->unique();
            $table->string('title');
            $table->string('status', 16); // live | upcoming | completed
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('duration', 32)->nullable();
            $table->boolean('embeddable')->default(true);
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->foreign('canal_id')->references('id')->on('canals')->cascadeOnDelete();
            $table->index(['status', 'starts_at']);
            $table->index(['canal_id', 'status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_broadcasts');
    }
};
