<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sendmails', function (Blueprint $table) {
            $table->dateTime('sent_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Not reverted: a waiting email has no sent_at.
    }
};
