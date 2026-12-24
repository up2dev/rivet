<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Eloquent\Model as MongoModel;

return new class extends Migration
{
    public function up(): void
    {
        // The journal is optional: nothing to create without MongoDB.
        if (! $this->hasMongo() || Schema::connection('mongodb')->hasTable('logs')) {
            return;
        }

        Schema::connection('mongodb')->create('logs', function (Blueprint $table) {
            $table->index('code');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        if ($this->hasMongo()) {
            Schema::connection('mongodb')->dropIfExists('logs');
        }
    }

    private function hasMongo(): bool
    {
        return class_exists(MongoModel::class) && config('database.connections.mongodb');
    }
};
