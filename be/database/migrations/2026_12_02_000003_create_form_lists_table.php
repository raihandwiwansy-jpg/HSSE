<?php

use App\Models\FormList;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The checklists of the forms (permit forms, HSE verification, Safety Patrol,
 * Safety Behavior). They used to be arrays in the frontend code; here admin
 * HSE can change them. The table starts with those same lists
 * (database/data/form_lists.json).
 */
class CreateFormListsTable extends Migration
{
    public function up()
    {
        Schema::create('form_lists', function (Blueprint $table) {
            $table->id();
            // gwp, hwp, ..., hse_verification, safety_patrol, safety_behavior
            $table->string('form', 40);
            $table->string('key', 80);
            $table->string('title');
            // The items, in order: an array of labels.
            $table->json('items');
            $table->json('meta')->nullable();
            $table->unsignedInteger('urutan')->default(0);
            $table->boolean('is_active')->default(true);
            // False for a category an admin added: it has no default to go back to.
            $table->boolean('is_default')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['form', 'key']);
        });

        FormList::seedDefaults();

        Schema::table('master_permit_fields', function (Blueprint $table) {
            // Choices of a dropdown or radio field that does not read a master list.
            $table->json('options')->nullable()->after('source_master');
        });
    }

    public function down()
    {
        Schema::table('master_permit_fields', function (Blueprint $table) {
            $table->dropColumn('options');
        });
        Schema::dropIfExists('form_lists');
    }
}
