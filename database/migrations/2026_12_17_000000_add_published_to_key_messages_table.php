<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddPublishedToKeyMessagesTable extends Migration
{
    private const MAX_PUBLISHED_PER_STAGE = 10;

    /**
     * Run the migrations.
     *
     * Adds a `published` flag to `key_messages` so stages with more than 10
     * migrated messages keep all messages without deleting any, while capping
     * initially published messages at 10 per stage until editors select which
     * 10 messages they want to publish.
     *
     * @return void
     */
    public function up()
    {
        if (! Schema::hasColumn('key_messages', 'published')) {
            Schema::table('key_messages', function (Blueprint $table) {
                $table->boolean('published')->default(true)->after('title');
            });
        }

        $stageIdsWithExcess = DB::table('key_messages')
            ->select('entities_stage_id')
            ->groupBy('entities_stage_id')
            ->havingRaw('COUNT(*) > ?', [self::MAX_PUBLISHED_PER_STAGE])
            ->pluck('entities_stage_id');

        foreach ($stageIdsWithExcess as $stageId) {
            $messageIds = DB::table('key_messages')
                ->where('entities_stage_id', $stageId)
                ->orderBy('id')
                ->pluck('id')
                ->all();

            $unpublishedIds = array_slice($messageIds, self::MAX_PUBLISHED_PER_STAGE);

            if (! empty($unpublishedIds)) {
                DB::table('key_messages')
                    ->whereIn('id', $unpublishedIds)
                    ->update(['published' => false]);
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('key_messages', 'published')) {
            Schema::table('key_messages', function (Blueprint $table) {
                $table->dropColumn('published');
            });
        }
    }
}
