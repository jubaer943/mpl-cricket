<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\Team;

class PublicAuctionController extends Controller
{
    public function index()
    {
        return view('public-auction');
    }

    public function getLiveAuctionData()
    {
        $teams = Team::query()
            ->withCount('soldPlayers')
            ->withSum('soldPlayers', 'sold_price')
            ->orderBy('name')
            ->get()
            ->map(function (Team $team): array {
                return [
                    'id' => $team->id,
                    'name' => $team->name,
                    'logo' => $team->logo ? asset('storage/' . $team->logo) : null,
                    'players_count' => $team->soldPlayersCount(),
                    'max_players' => $team->maxPlayers(),
                    'has_budget_limit' => $team->hasBudgetLimit(),
                    'budget' => (float) $team->budget,
                    'spent' => $team->spentBudget(),
                    'remaining' => $team->remainingBudget(),
                ];
            })
            ->values();

        $player = Player::where('is_auction_active', true)
            ->with(['category', 'team'])
            ->first();

        if (! $player) {
            return response()->json([
                'is_live' => false,
                'teams' => $teams,
            ]);
        }

        $basePrice = $player->effectiveBasePrice();

        return response()->json([
            'is_live' => true,
            'player' => [
                'name' => $player->name,
                'photo' => asset('storage/' . $player->photo),
                'role' => $player->formattedRole(),
                'batting_style' => $player->formattedBattingStyle(),
                'grade' => $player->grade,
                'category_name' => $player->category->name ?? 'N/A',
                'base_price' => $basePrice,
                'current_price' => (float) $player->sold_price > 0 ? (float) $player->sold_price : $basePrice,
                'bid_increment' => (float) ($player->category->bid_increment ?? 100),
                'auction_status' => $player->auction_status,
                'bidding_team_id' => $player->team_id,
                'bidding_team_name' => $player->team->name ?? null,
                'bidding_team_logo' => $player->team && $player->team->logo ? asset('storage/' . $player->team->logo) : null,
            ],
            'teams' => $teams,
        ]);
    }
}
