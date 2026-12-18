<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigrateStagesToBeforeDuringAfterInWhatnowEntityStagesTable extends Migration
{
    private const BACKUP_TABLE = 'whatnow_entity_stages_migration_backup';

    /**
     * Run the migrations.
     *
     * - "immediate"            -> "during" (renamed in place)
     * - "warning"/"anticipated" -> merged into a single "before" stage per translation
     * - "recover"              -> "after"
     * - DRR (PAPE) stages are kept as is.
     *
     * Before touching anything, every affected stage (id, translation, language,
     * original stage and the ids of its key messages) is stored in
     * `whatnow_entity_stages_migration_backup` so `down()` can restore the exact
     * previous state, including stages that are deleted by the merge.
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

        $this->backupStages(['immediate', 'warning', 'anticipated', 'recover']);

        // 'immediate' becomes the new 'during' stage (renamed in place, no merge needed)
        DB::table('whatnow_entity_stages')
            ->where('stage', 'immediate')
            ->update(['stage' => 'during']);

        // Merge 'warning' and 'anticipated' into a single 'before' stage per translation
        $stagePriority = ['warning' => 1, 'anticipated' => 2];

        $beforeRows = DB::table('whatnow_entity_stages')
            ->whereIn('stage', array_keys($stagePriority))
            ->orderBy('id')
            ->get()
            ->groupBy('translation_id');

        foreach ($beforeRows as $translationId => $rows) {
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
     * Restores the previous stages (and the key messages that belonged to each one)
     * from the backup table, then drops it.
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

        $restoredStageIds = [];

        if (Schema::hasTable(self::BACKUP_TABLE)) {
            DB::table(self::BACKUP_TABLE)->orderBy('id')->chunkById(500, function ($backups) use (&$restoredStageIds) {
                foreach ($backups as $backup) {
                    $exists = DB::table('whatnow_entity_stages')->where('id', $backup->stage_id)->exists();

                    if (! $exists) {
                        // Stage deleted by the merge: recreate it with its original id
                        $translationExists = DB::table('whatnow_entity_translations')
                            ->where('id', $backup->translation_id)
                            ->exists();

                        if (! $translationExists) {
                            continue;
                        }

                        DB::table('whatnow_entity_stages')->insert([
                            'id' => $backup->stage_id,
                            'translation_id' => $backup->translation_id,
                            'language_code' => $backup->language_code,
                            'stage' => $backup->original_stage,
                        ]);
                    } else {
                        DB::table('whatnow_entity_stages')
                            ->where('id', $backup->stage_id)
                            ->update(['stage' => $backup->original_stage]);
                    }

                    $restoredStageIds[] = $backup->stage_id;

                    $keyMessageIds = json_decode($backup->key_message_ids, true) ?: [];

                    foreach (array_chunk($keyMessageIds, 1000) as $ids) {
                        DB::table('key_messages')
                            ->whereIn('id', $ids)
                            ->update(['entities_stage_id' => $backup->stage_id]);
                    }
                }
            });
        }

        // Stages created after the migration (not present in the backup)
        $notRestored = function () use ($restoredStageIds) {
            $query = DB::table('whatnow_entity_stages');

            if (! empty($restoredStageIds)) {
                $query->whereNotIn('id', $restoredStageIds);
            }

            return $query;
        };

        $notRestored()->where('stage', 'before')->update(['stage' => 'warning']);
        $notRestored()->where('stage', 'after')->update(['stage' => 'recover']);
        $notRestored()->where('stage', 'during')->delete();

        if ($driver === 'mysql') {
            DB::statement(
                "ALTER TABLE whatnow_entity_stages MODIFY COLUMN stage ENUM(" .
                "'immediate', 'warning', 'anticipated', " .
                "'assess_and_plan', 'mitigate_risk', 'prepare_to_respond', 'recover'" .
                ") NOT NULL"
            );
        }

        Schema::dropIfExists(self::BACKUP_TABLE);
    }

    /**
     * Snapshot the stages about to be changed, with the ids of their key messages.
     */
    private function backupStages(array $stages): void
    {
        if (Schema::hasTable(self::BACKUP_TABLE)) {
            Schema::drop(self::BACKUP_TABLE);
        }

        Schema::create(self::BACKUP_TABLE, function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('stage_id')->unique();
            $table->unsignedInteger('translation_id');
            $table->string('language_code', 10)->nullable();
            $table->string('original_stage', 50);
            $table->longText('key_message_ids');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });

        DB::table('whatnow_entity_stages')
            ->whereIn('stage', $stages)
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                $keyMessageIds = DB::table('key_messages')
                    ->whereIn('entities_stage_id', $rows->pluck('id')->all())
                    ->orderBy('id')
                    ->get(['id', 'entities_stage_id'])
                    ->groupBy('entities_stage_id');

                $insert = [];

                foreach ($rows as $row) {
                    $insert[] = [
                        'stage_id' => $row->id,
                        'translation_id' => $row->translation_id,
                        'language_code' => $row->language_code,
                        'original_stage' => $row->stage,
                        'key_message_ids' => json_encode(
                            ($keyMessageIds[$row->id] ?? collect())->pluck('id')->all()
                        ),
                    ];
                }

                DB::table(self::BACKUP_TABLE)->insert($insert);
            });
    }
}
