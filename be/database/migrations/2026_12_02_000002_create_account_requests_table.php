<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A contractor asks for an account; admin HSE accepts or declines it.
 * The account itself (a users row) only exists once the request is accepted.
 */
class CreateAccountRequestsTable extends Migration
{
    public function up()
    {
        Schema::create('account_requests', function (Blueprint $table) {
            $table->id();
            // Given to the contractor to look the request up again. Filled right after insert.
            $table->string('request_number', 30)->nullable()->unique();
            $table->string('status', 20)->default('pending')->index();

            // What the account will be made from.
            $table->string('nama');
            $table->string('email')->index();
            $table->string('username', 50)->nullable();
            $table->string('password');
            $table->string('perusahaan');
            $table->string('nik', 32)->index();
            $table->string('tempat_lahir')->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('no_hp', 30);
            // Safety induction registration number, as typed by the contractor.
            $table->string('no_reg_induction', 60);

            // Decision.
            $table->text('alasan_tolak')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            // The account made from an accepted request.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('account_request_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_request_id')->constrained('account_requests')->cascadeOnDelete();
            // kontrak: front page and signature page of the contract/SPK/WO (required).
            // lainnya: anything else the contractor adds.
            $table->string('jenis', 20);
            $table->string('nama_asli');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('ukuran')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Links a contractor account to its safety induction records.
            $table->string('nik', 32)->nullable()->index()->after('employee_id');
        });

        Schema::table('safety_patrols', function (Blueprint $table) {
            // The category picked on the form was never stored.
            $table->string('kategori')->nullable()->after('lokasi');
        });
    }

    public function down()
    {
        Schema::table('safety_patrols', function (Blueprint $table) {
            $table->dropColumn('kategori');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['nik']);
            $table->dropColumn('nik');
        });
        Schema::dropIfExists('account_request_files');
        Schema::dropIfExists('account_requests');
    }
}
