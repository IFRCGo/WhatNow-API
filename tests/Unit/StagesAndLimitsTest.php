<?php

namespace Tests\Unit;

use App\Classes\Repositories\WhatNowRepository;
use App\Models\WhatNowEntityStage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class StagesAndLimitsTest extends TestCase
{
    public function test_event_stages_are_before_during_after_followed_by_drr()
    {
        $expected = [
            'before',
            'during',
            'after',
            'assess_and_plan',
            'mitigate_risk',
            'prepare_to_respond',
        ];

        $this->assertSame($expected, WhatNowRepository::EVENT_STAGES);
        $this->assertSame($expected, WhatNowEntityStage::$stages);
    }

    public function test_message_limit_constants_match_requirements()
    {
        $this->assertSame(10, WhatNowRepository::MAX_KEY_MESSAGES_PER_STAGE);
        $this->assertSame(5, WhatNowRepository::MAX_SUPPORTING_MESSAGES_PER_KEY_MESSAGE);
    }

    public function test_stage_and_supporting_message_limits_validation()
    {
        $rules = [
            'stages' => 'array',
            'stages.*' => [
                'nullable',
                'array',
                WhatNowRepository::publishedKeyMessagesLimitRule(),
                WhatNowRepository::supportingMessagesLimitRule(),
            ],
            'stages.*.*.published' => 'sometimes|boolean',
            'stages.*.*.content' => 'nullable|array',
        ];

        // 10 published safety tips with 5 supporting messages each -> passes
        $validPayload = [
            'stages' => [
                'before' => array_fill(0, 10, ['title' => 'Tip', 'published' => true, 'content' => ['a', 'b', 'c', 'd', 'e']]),
                'during' => array_fill(0, 1, ['title' => 'During tip', 'content' => ['a']]),
                'after' => array_fill(0, 1, ['title' => 'After tip', 'content' => ['a']]),
            ],
        ];
        $this->assertFalse(Validator::make($validPayload, $rules)->fails());

        // 11 safety tips without explicit published flag (defaults to true) -> fails
        $tooManyTips = [
            'stages' => [
                'before' => array_fill(0, 11, ['title' => 'Tip', 'content' => ['a']]),
            ],
        ];
        $this->assertTrue(Validator::make($tooManyTips, $rules)->fails());

        // 24 migrated safety tips where 10 are published and 14 are kept unpublished -> passes
        $migratedPayload = [
            'stages' => [
                'before' => array_merge(
                    array_fill(0, 10, ['title' => 'Published Tip', 'published' => true, 'content' => ['a', 'b']]),
                    array_fill(0, 14, ['title' => 'Preserved Draft Tip', 'published' => false, 'content' => ['1', '2', '3', '4', '5', '6']])
                ),
            ],
        ];
        $this->assertFalse(Validator::make($migratedPayload, $rules)->fails());

        // 24 migrated safety tips where 11 are marked published -> fails
        $migratedOverPublishedLimit = [
            'stages' => [
                'before' => array_merge(
                    array_fill(0, 11, ['title' => 'Published Tip', 'published' => true, 'content' => ['a']]),
                    array_fill(0, 13, ['title' => 'Preserved Draft Tip', 'published' => false, 'content' => ['a']])
                ),
            ],
        ];
        $this->assertTrue(Validator::make($migratedOverPublishedLimit, $rules)->fails());

        // 6 supporting messages on a published safety tip -> fails
        $tooManySupporting = [
            'stages' => [
                'after' => [
                    ['title' => 'Tip', 'published' => true, 'content' => ['1', '2', '3', '4', '5', '6']],
                ],
            ],
        ];
        $this->assertTrue(Validator::make($tooManySupporting, $rules)->fails());
    }
}
