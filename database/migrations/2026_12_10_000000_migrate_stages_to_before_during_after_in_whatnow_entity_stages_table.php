<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class MigrateStagesToBeforeDuringAfterInWhatnowEntityStagesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * Replaces Early Warning scales (immediate, warning, anticipated) with "before",
     * adds the new "during" scale, renames "recover" to "after", and keeps DRR (PAPE) scales.
     *
     * @return void
     */
    public function up()
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage VARCHAR(50) NOT NULL");
        }

        // Normalize legacy 'mitigate risk' / 'mitigate_risks' if present
        DB::table('whatnow_entity_stages')
            ->whereIn('stage', ['mitigate risk', 'mitigate_risks'])
            ->update(['stage' => 'mitigate_risk']);

        // Merge Early Warning stages (immediate, warning, anticipated) into a single 'before' stage per translation
        $earlyWarningStages = ['immediate', 'warning', 'anticipated'];
        $stagePriority = ['immediate' => 1, 'warning' => 2, 'anticipated' => 3];

        $earlyWarningRows = DB::table('whatnow_entity_stages')
            ->whereIn('stage', $earlyWarningStages)
            ->orderBy('id')
            ->get()
            ->groupBy('translation_id');

        foreach ($earlyWarningRows as $translationId => $rows) {
            $sorted = $rows->sortBy(function ($row) use ($stagePriority) {
                return sprintf('%d-%010d', $stagePriority[$row->stage] ?? 9, $row->id);
            })->values();

            $primaryStage = $sorted->first();

            DB::table('whatnow_entity_stages')
                ->where('id', $primaryStage->id)
                ->update(['stage' => 'before']);

            $extraStageIds = $sorted->slice(1)->pluck('id')->all();

            if (! empty($extraStageIds)) {
                DB::table('key_messages')
                    ->whereIn('entities_stage_id', $extraStageIds)
                    ->update(['entities_stage_id' => $primaryStage->id]);

                DB::table('whatnow_entity_stages')
                    ->whereIn('id', $extraStageIds)
                    ->delete();
            }
        }

        // Rename 'recover' stage to 'after'
        DB::table('whatnow_entity_stages')
            ->where('stage', 'recover')
            ->update(['stage' => 'after']);

        if ($driver === 'mysql') {
            DB::statement(
                "ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage ENUM(" .
                "'before', 'during', 'after', " .
                "'assess_and_plan', 'mitigate_risk', 'prepare_to_respond'" .
                ") NOT NULL"
            );
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage VARCHAR(50) NOT NULL");
        }

        // Normalize legacy 'mitigate risk' / 'mitigate_risks' if present
        DB::table('whatnow_entity_stages')
            ->whereIn('stage', ['mitigate risk', 'mitigate_risks'])
            ->update(['stage' => 'mitigate_risk']);

        DB::table('whatnow_entity_stages')
            ->where('stage', 'before')
            ->update(['stage' => 'immediate']);

        DB::table('whatnow_entity_stages')
            ->where('stage', 'after')
            ->update(['stage' => 'recover']);

        DB::table('whatnow_entity_stages')
            ->where('stage', 'during')
            ->delete();

        if ($driver === 'mysql') {
            DB::statement(
                "ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage ENUM(" .
                "'immediate', 'warning', 'anticipated', " .
                "'assess_and_plan', 'mitigate_risk', 'prepare_to_respond', 'recover'" .
                ") NOT NULL"
            );
        }
    }
}
