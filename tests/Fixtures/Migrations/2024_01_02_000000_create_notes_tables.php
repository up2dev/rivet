<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('color')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('parent_id')->nullable()->constrained('notes');
            $table->timestamps();
        });

        Schema::create('note_role', function (Blueprint $table) {
            $table->foreignId('note_id')->constrained();
            $table->foreignId('role_id')->constrained();
            $table->string('level')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_role');
        Schema::dropIfExists('notes');
    }
};
