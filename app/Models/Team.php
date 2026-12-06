<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $guarded = [];

    protected $casts = [
        'budget' => 'float',
        'max_players' => 'integer',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function soldPlayers(): HasMany
    {
        return $this->hasMany(Player::class)->where('auction_status', 'sold');
    }

    public function hasBudgetLimit(): bool
    {
        return (float) $this->budget > 0;
    }

    public function maxPlayers(): int
    {
        return (int) ($this->max_players ?: 15);
    }

    public function soldPlayersCount(): int
    {
        if (array_key_exists('sold_players_count', $this->attributes)) {
            return (int) $this->attributes['sold_players_count'];
        }

        return $this->soldPlayers()->count();
    }

    public function spentBudget(): float
    {
        if (array_key_exists('sold_players_sum_sold_price', $this->attributes)) {
            return (float) ($this->attributes['sold_players_sum_sold_price'] ?? 0);
        }

        return (float) $this->soldPlayers()->sum('sold_price');
    }

    public function remainingBudget(): float
    {
        if (! $this->hasBudgetLimit()) {
            return 0.0;
        }

        return max(0.0, (float) $this->budget - $this->spentBudget());
    }

    public function canAffordBid(float $amount): bool
    {
        if (! $this->hasBudgetLimit()) {
            return true;
        }

        return $this->remainingBudget() >= $amount;
    }

    public function hasSquadSpace(): bool
    {
        return $this->soldPlayersCount() < $this->maxPlayers();
    }
}
