<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_employment_statuses', function (Blueprint $table) {
            $table->boolean('is_asn')->default(false)->after('slug');
            $table->boolean('has_grade_history')->default(false)->after('is_asn');
            $table->boolean('has_salary_history')->default(false)->after('has_grade_history');
            $table->boolean('has_prior_service')->default(false)->after('has_salary_history');
            $table->boolean('is_system')->default(false)->after('has_prior_service');
        });

        // Isi nilai awal berdasarkan data yang sudah ada di database
        DB::transaction(function () {
            $defaults = [
                'pns' => [
                    'is_asn'             => true,
                    'has_grade_history'  => true,
                    'has_salary_history' => true,
                    'has_prior_service'  => true,
                    'is_system'          => true,
                ],
                'cpns' => [
                    'is_asn'             => true,
                    'has_grade_history'  => false,
                    'has_salary_history' => false,
                    'has_prior_service'  => true,
                    'is_system'          => true,
                ],
                'pns-dpk' => [
                    'is_asn'             => true,
                    'has_grade_history'  => true,
                    'has_salary_history' => true,
                    'has_prior_service'  => true,
                    'is_system'          => false,
                ],
                'pppk' => [
                    'is_asn'             => true,
                    'has_grade_history'  => false,
                    'has_salary_history' => false,
                    'has_prior_service'  => false,
                    'is_system'          => true,
                ],
                'pppk-pw' => [
                    'is_asn'             => true,
                    'has_grade_history'  => false,
                    'has_salary_history' => false,
                    'has_prior_service'  => false,
                    'is_system'          => true,
                ],
                'honorer' => [
                    'is_asn'             => false,
                    'has_grade_history'  => false,
                    'has_salary_history' => false,
                    'has_prior_service'  => false,
                    'is_system'          => false,
                ],
            ];

            foreach ($defaults as $slug => $flags) {
                DB::table('staff_employment_statuses')
                    ->where('slug', $slug)
                    ->update(array_merge($flags, ['updated_at' => now()]));
            }
        });
    }

    public function down(): void
    {
        Schema::table('staff_employment_statuses', function (Blueprint $table) {
            $table->dropColumn([
                'is_asn',
                'has_grade_history',
                'has_salary_history',
                'has_prior_service',
                'is_system',
            ]);
        });
    }
};
