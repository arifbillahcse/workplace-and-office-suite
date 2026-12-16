<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('department')->nullable()->after('display_name');
            $table->string('job_title')->nullable()->after('department');
            $table->string('phone', 50)->nullable()->after('job_title');
            $table->boolean('in_directory')->default(true)->after('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['department', 'job_title', 'phone', 'in_directory']);
        });
    }
};
