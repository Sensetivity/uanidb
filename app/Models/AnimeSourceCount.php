<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * How many collected files describe the plot of an anime. The MAL synopsis is not counted here.
 *
 * @property int $id
 * @property int $anime_id
 * @property int $ukrainian
 * @property int $wikipedia
 * @property int $ann
 * @property Carbon $counted_at
 */
class AnimeSourceCount extends Model
{
    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = [
        'ukrainian' => 'integer',
        'wikipedia' => 'integer',
        'ann' => 'integer',
        'counted_at' => 'datetime',
    ];

    /** @var array<string> */
    protected $guarded = ['id'];
}
