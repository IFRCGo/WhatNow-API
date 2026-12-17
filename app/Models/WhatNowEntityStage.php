<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

class WhatNowEntityStage extends Model
{
	use HasFactory;
	public static $stages = [
		'before',
		'during',
		'after',
		'assess_and_plan',
		'mitigate_risk',
		'prepare_to_respond',
	];

	/**
	 * The database table used by the model.
	 *
	 * @var string
	 */
	protected $table = 'whatnow_entity_stages';

	/**
	 * @var
	 */
	protected $errors;

	/**
	 * @var bool
	 */
	public $timestamps = false;

	/**
	 * The attributes that are mass assignable.
	 *
	 * @var array
	 */
	protected $fillable = [
        'translation_id',
		'language_code',
		'stage',
	];

	/**
	 * Model validation rules
	 *
	 * @var array
	 */
	protected $rules = [
		'language_code' => 'required|string|between:2,10',
		'stage' => 'string|max:30',
	];

	/**
	 * @param $data
	 * @return bool
	 */
	public function validate($data)
	{
		$v = Validator::make($data, $this->rules);

		if ($v->fails()) {
			$this->errors = $v->errors();

			return false;
		}

		return true;
	}

	/**
	 * @return mixed
	 */
	public function errors()
	{
		return $this->errors;
	}

	public function translation()
	{
		return $this->belongsTo('App\Models\WhatNowEntityTranslation', 'translation_id', 'id');
	}

	public function keyMessages()
	{
		return $this->hasMany(KeyMessage::class, 'entities_stage_id', 'id');
	}
}

