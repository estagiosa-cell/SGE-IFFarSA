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
        Schema::table('companies', function (Blueprint $table) {
            $table->string('address_complement')->nullable()->after('address_number');
        });

        Schema::table('internships', function (Blueprint $table) {
            $table->string('student_address_complement')->nullable()->after('student_address_number');
            $table->string('company_address_complement')->nullable()->after('company_address_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('internships', function (Blueprint $table) {
            $table->dropColumn(['student_address_complement', 'company_address_complement']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('address_complement');
        });
    }
};
