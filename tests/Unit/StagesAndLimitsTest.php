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
            'stages.*' => 'nullable|array|max:' . WhatNowRepository::MAX_KEY_MESSAGES_PER_STAGE,
            'stages.*.*.content' => 'nullable|array|max:' . WhatNowRepository::MAX_SUPPORTING_MESSAGES_PER_KEY_MESSAGE,
        ];

        // 10 safety tips with 5 supporting messages each -> passes
        $validPayload = [
            'stages' => [
                'before' => array_fill(0, 10, ['title' => 'Tip', 'content' => ['a', 'b', 'c', 'd', 'e']]),
                'during' => array_fill(0, 1, ['title' => 'During tip', 'content' => ['a']]),
                'after' => array_fill(0, 1, ['title' => 'After tip', 'content' => ['a']]),
            ],
        ];
        $this->assertFalse(Validator::make($validPayload, $rules)->fails());

        // 11 safety tips -> fails
        $tooManyTips = [
            'stages' => [
                'before' => array_fill(0, 11, ['title' => 'Tip', 'content' => ['a']]),
            ],
        ];
        $this->assertTrue(Validator::make($tooManyTips, $rules)->fails());

        // 6 supporting messages -> fails
        $tooManySupporting = [
            'stages' => [
                'after' => [
                    ['title' => 'Tip', 'content' => ['1', '2', '3', '4', '5', '6']],
                ],
            ],
        ];
        $this->assertTrue(Validator::make($tooManySupporting, $rules)->fails());
    }
}
