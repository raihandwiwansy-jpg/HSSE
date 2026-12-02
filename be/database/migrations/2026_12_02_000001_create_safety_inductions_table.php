<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The safety induction register: one row per induction a person attended.
 * A person (NIK) who is inducted again gets a new row with a new No. Reg,
 * so the rows of one NIK are that person's induction history.
 */
class CreateSafetyInductionsTable extends Migration
{
    public function up()
    {
        Schema::create('safety_inductions', function (Blueprint $table) {
            $table->id();
            // e.g. 112/INL/ID-SI/VII/2025
            $table->string('no_reg', 60)->unique();
            $table->string('nama');
            $table->string('nik', 32)->index();
            // Company the person works for (contractor).
            $table->string('kontraktor')->nullable();
            $table->date('tanggal_induction');
            $table->date('berlaku_sampai');
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('safety_inductions');
    }
}
