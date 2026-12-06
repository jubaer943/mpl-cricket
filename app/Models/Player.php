<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    protected $guarded = [];

    protected $casts = [
        'base_price' => 'float',
        'sold_price' => 'float',
        'is_auction_active' => 'boolean',
        'is_playing_xi' => 'boolean',
        'is_captain' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function scopeAuctionReady(Builder $query): Builder
    {
        return $query
            ->where('status', 'approved')
            ->whereNotNull('category_id')
            ->where(function (Builder $q) {
                $q->where('base_price', '>', 0)
                    ->orWhereHas('category', fn (Builder $cat) => $cat->where('base_price', '>', 0));
            });
    }

    public function scopeMissingAuctionSetup(Builder $query): Builder
    {
        return $query
            ->where('status', 'approved')
            ->where(function (Builder $q) {
                $q->whereNull('category_id')
                    ->orWhere(function (Builder $sub) {
                        $sub->where('base_price', '<=', 0)
                            ->whereDoesntHave('category', fn (Builder $cat) => $cat->where('base_price', '>', 0));
                    });
            });
    }

    public function effectiveBasePrice(): float
    {
        $playerBase = (float) ($this->base_price ?? 0);

        if ($playerBase > 0) {
            return $playerBase;
        }

        return (float) ($this->category?->base_price ?? 0);
    }

    public function formattedRole(): string
    {
        $normalized = strtolower(trim((string) $this->player_role));

        return match ($normalized) {
            'batsman' => 'Batsman',
            'bowler' => 'Bowler',
            'all_rounder', 'all-rounder', 'all rounder' => 'All-rounder',
            'wicket_keeper', 'wicketkeeper', 'wicketkeeper batsman', 'wicket-keeper' => 'Wicketkeeper Batsman',
            default => $this->player_role ?: '-',
        };
    }

    public function formattedBattingStyle(): string
    {
        $normalized = strtolower(trim((string) $this->batting_style));

        return match ($normalized) {
            'right_hand', 'right-hand bat', 'right hand' => 'Right Hand',
            'left_hand', 'left-hand bat', 'left hand' => 'Left Hand',
            default => $this->batting_style ?: '-',
        };
    }
}
