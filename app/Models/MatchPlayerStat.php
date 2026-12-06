<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchPlayerStat extends Model
{
    protected $guarded = [];

    protected $casts = [
        'runs_scored' => 'integer',
        'balls_faced' => 'integer',
        'fours' => 'integer',
        'sixes' => 'integer',
        'overs_bowled' => 'float',
        'balls_bowled' => 'integer',
        'runs_conceded' => 'integer',
        'wickets_taken' => 'integer',
        'maiden_overs' => 'integer',
        'catches' => 'integer',
        'stumpings' => 'integer',
    ];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
