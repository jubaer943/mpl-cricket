<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\PlayerPerformanceService;
use App\Services\TournamentStandingsService;

class HomeController extends Controller
{
    public function index(
        PlayerPerformanceService $service,
        TournamentStandingsService $standingsService
    ) {
        $teams = Team::select(['id', 'logo', 'name', 'owner_name', 'district', 'village', 'budget', 'max_players'])
            ->withCount(['players', 'soldPlayers'])
            ->withSum('soldPlayers', 'sold_price')
            ->latest()
            ->get();

        $tournaments = Tournament::select('id', 'name', 'status', 'total_matches', 'completed_matches', 'champion_team_id', 'is_active')
            ->with('champion:id,name')
            ->withCount('teams')
            ->latest()
            ->get();

        $activeTournament = $tournaments->firstWhere('is_active', true) ?? $tournaments->first();

        $standings = $activeTournament
            ? $standingsService->getStandings($activeTournament->id)
            : collect();

        $featuredFixtures = Fixture::query()
            ->when($activeTournament, fn ($q) => $q->where('tournament_id', $activeTournament->id))
            ->with(['teamOne', 'teamTwo', 'winner'])
            ->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'upcoming' THEN 1 ELSE 2 END")
            ->orderBy('match_number')
            ->orderByDesc('id')
            ->take(6)
            ->get();

        $playerTotal = Player::approved()->count();
        $matchTotal = $activeTournament
            ? Fixture::where('tournament_id', $activeTournament->id)->count()
            : Fixture::count();

        $playerData = $service->getDashboardData(10, $activeTournament?->id);

        return view('welcome', compact(
            'teams',
            'tournaments',
            'activeTournament',
            'standings',
            'featuredFixtures',
            'playerData',
            'playerTotal',
            'matchTotal'
        ));
    }
}
