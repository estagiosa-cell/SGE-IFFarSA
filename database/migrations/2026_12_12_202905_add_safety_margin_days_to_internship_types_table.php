<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internship_types', function (Blueprint $table): void {
            $table->unsignedInteger('safety_margin_days')->default(7)->after('required_hours');
        });
    }

    public function down(): void
    {
        Schema::table('internship_types', function (Blueprint $table): void {
            $table->dropColumn('safety_margin_days');
        });
    }
};
