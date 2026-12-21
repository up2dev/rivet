<?php
/**
 * Two-factor recovery codes migration file
 *
 * PHP Version 8.1
 *
 * @category Migration
 * @package  Rivet\Database\Migrations
 * @license  https://opensource.org/licenses/MIT MIT License
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per unused recovery code. Only the SHA-256 hash is stored;
     * a used code is deleted.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('user_two_factor_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->timestamps();

            $table->unique([ 'user_id', 'code_hash' ]);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('user_two_factor_recovery_codes');
    }
};
