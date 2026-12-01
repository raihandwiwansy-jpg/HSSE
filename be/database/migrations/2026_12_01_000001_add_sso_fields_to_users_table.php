<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            // InTes (portal) identity. Null for local accounts such as contractors.
            $table->string('portal_user_id', 64)->nullable()->unique()->after('email');
            $table->string('employee_id', 64)->nullable()->index()->after('portal_user_id');
            $table->string('jabatan')->nullable()->after('departemen');
            // Company name, filled for contractor accounts created by admin HSE.
            $table->string('perusahaan')->nullable()->after('jabatan');
            // karyawan = InTes employee, kontraktor = local account made by admin HSE.
            $table->string('tipe_akun', 20)->default('karyawan')->after('role');
            $table->boolean('is_active')->default(true)->after('tipe_akun');
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['portal_user_id']);
            $table->dropIndex(['employee_id']);
            $table->dropColumn(['portal_user_id', 'employee_id', 'jabatan', 'perusahaan', 'tipe_akun', 'is_active']);
        });
    }
};
