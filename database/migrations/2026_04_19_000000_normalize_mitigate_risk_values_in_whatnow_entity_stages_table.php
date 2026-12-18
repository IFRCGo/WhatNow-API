<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class NormalizeMitigateRiskValuesInWhatnowEntityStagesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * Some databases contain the legacy value 'mitigate risk' (with a space), which is
     * not part of the ENUM used by 2026_04_20_000000, so that migration fails with
     * "Data truncated for column 'stage'". Normalize those rows to 'mitigate_risks'
     * beforehand. It is a no-op when there are no such rows.
     *
     * @return void
     */
    public function up()
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $hasLegacyValue = DB::table('whatnow_entity_stages')
            ->where('stage', 'mitigate risk')
            ->exists();

        if (! $hasLegacyValue) {
            return;
        }

        DB::statement("ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage VARCHAR(50) NOT NULL");

        DB::table('whatnow_entity_stages')
            ->where('stage', 'mitigate risk')
            ->update(['stage' => 'mitigate_risks']);

        DB::statement(
            "ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage ENUM(" .
            "'immediate', 'warning', 'anticipated', 'assess_and_plan', " .
            "'mitigate_risks', 'prepare_to_respond', 'recover'" .
            ") NOT NULL"
        );
    }

    /**
     * Reverse the migrations.
     *
     * Data normalization is not reverted.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
