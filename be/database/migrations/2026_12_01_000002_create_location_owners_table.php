<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Pemilik lokasi: InTes employees who approve permits for a location.
        // A location may have several owners (one per shift, for example).
        Schema::create('location_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->onDelete('cascade');
            $table->string('employee_id', 64);
            $table->string('nama');
            $table->string('jabatan')->nullable();
            $table->string('unit')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();

            $table->unique(['location_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('location_owners');
    }
};
