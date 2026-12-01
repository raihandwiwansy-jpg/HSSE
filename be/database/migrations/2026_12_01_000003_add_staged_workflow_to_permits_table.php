<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Databases migrated before this change still restrict status to the old
        // enum values. doctrine/dbal 4 does not work with Laravel 8's ->change(),
        // so lift the restriction directly.
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE permits MODIFY status VARCHAR(40) NOT NULL DEFAULT 'draft'");
        } elseif ($driver === 'pgsql') {
            // On PostgreSQL an enum is a varchar with a CHECK constraint (production runs on it).
            DB::statement('ALTER TABLE permits DROP CONSTRAINT IF EXISTS permits_status_check');
        }

        Schema::table('permits', function (Blueprint $table) {
            // Special permits (HWP, CSE, ...) hang under the GWP that required them.
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('permits')->onDelete('cascade');
            $table->foreignId('location_id')->nullable()->after('lokasi')->constrained('locations')->nullOnDelete();
            // Set by HSE on the GWP: which special permits and whether a JSA is required.
            $table->json('required_permits')->nullable()->after('status');
            $table->boolean('jsa_required')->default(true)->after('required_permits');
            // Signatures, HSE review, revalidations and closure sign-offs.
            $table->json('workflow_data')->nullable()->after('completion_data');
            $table->timestamp('hse_reviewed_at')->nullable()->after('submitted_at');
            $table->timestamp('forms_submitted_at')->nullable()->after('hse_reviewed_at');
            $table->timestamp('owner_approved_at')->nullable()->after('hse_approved_at');
            $table->timestamp('rejected_at')->nullable()->after('owner_approved_at');
            $table->timestamp('finish_reported_at')->nullable()->after('rejected_at');
            $table->timestamp('hse_closed_at')->nullable()->after('finish_reported_at');
        });

        // Map statuses of the old flow (submit -> supervisor -> HSE) onto the new one.
        $map = [
            'supervisor_approved' => 'forms_submitted',
            'supervisor_rejected' => 'rejected',
            'hse_rejected' => 'rejected',
            'hse_approved' => 'active',
            'work_ready' => 'finish_reported',
        ];
        foreach ($map as $old => $new) {
            DB::table('permits')->where('status', $old)->update(['status' => $new]);
        }

        // Link existing permits to the master location with the same name.
        foreach (DB::table('locations')->get(['id', 'name']) as $location) {
            DB::table('permits')
                ->whereNull('location_id')
                ->where('lokasi', $location->name)
                ->update(['location_id' => $location->id]);
        }
    }

    public function down()
    {
        Schema::table('permits', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropForeign(['location_id']);
            $table->dropColumn([
                'parent_id', 'location_id', 'required_permits', 'jsa_required', 'workflow_data',
                'hse_reviewed_at', 'forms_submitted_at', 'owner_approved_at', 'rejected_at',
                'finish_reported_at', 'hse_closed_at',
            ]);
        });
    }
};
