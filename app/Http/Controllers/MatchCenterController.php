<?php

namespace App\Http\Controllers;

use App\Models\BallByBall;
use App\Models\Fixture;
use App\Models\MatchPlayerStat;
use App\Models\Tournament;
use App\Services\CricketScoreService;
use App\Services\TournamentStandingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MatchCenterController extends Controller
{
    public function fixtures(Request $request, TournamentStandingsService $standingsService)
    {
        $tournaments = Tournament::query()
            ->with(['champion', 'runnerUp'])
            ->withCount('teams')
            ->latest()
            ->get();

        $selectedTournament = null;
        if ($request->filled('tournament')) {
            $selectedTournament = $tournaments->firstWhere('id', (int) $request->query('tournament'));
        }

        if (! $selectedTournament) {
            $selectedTournament = $tournaments->firstWhere('is_active', true) ?? $tournaments->first();
        }

        $groupedFixtures = collect();
        $standings = collect();

        if ($selectedTournament) {
            $fixtures = Fixture::query()
                ->where('tournament_id', $selectedTournament->id)
                ->with(['teamOne', 'teamTwo', 'winner', 'manOfTheMatch'])
                ->orderBy('match_number')
                ->orderBy('id')
                ->get();

            $groupedFixtures = collect([
                'group' => $fixtures->where('match_type', 'group')->values(),
                'quarter_final' => $fixtures->where('match_type', 'quarter_final')->values(),
                'semi_final' => $fixtures->where('match_type', 'semi_final')->values(),
                'final' => $fixtures->where('match_type', 'final')->values(),
            ]);

            $standings = $standingsService->getStandings($selectedTournament->id);
        }

        return view('fixture', compact('tournaments', 'selectedTournament', 'groupedFixtures', 'standings'));
    }

    public function show(Fixture $fixture, CricketScoreService $scoreService)
    {
        $initialData = $this->buildMatchPayload($fixture, $scoreService);

        return view('match-scorecard', [
            'fixture' => $fixture->load(['tournament', 'teamOne', 'teamTwo']),
            'initialData' => $initialData,
        ]);
    }

    public function liveData(Fixture $fixture, CricketScoreService $scoreService): JsonResponse
    {
        return response()->json($this->buildMatchPayload($fixture, $scoreService));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMatchPayload(Fixture $fixture, CricketScoreService $scoreService): array
    {
        $fixture->load([
            'tournament',
            'teamOne',
            'teamTwo',
            'tossWinner',
            'winner',
            'manOfTheMatch',
        ]);

        $currentInnings = (int) ($fixture->current_innings ?: 1);
        $totalOvers = max(1, (int) ($fixture->total_overs ?: 20));
        $scheduledBalls = $totalOvers * 6;

        $battingTeam = $fixture->toss_winner_team_id
            ? $scoreService->getBattingTeam($fixture, $currentInnings)
            : $fixture->teamOne;

        $activeSummary = $scoreService->getInningsSummary($fixture->id, $currentInnings);
        $crr = $activeSummary['legal_balls'] > 0
            ? round($activeSummary['runs'] / ($activeSummary['legal_balls'] / 6), 2)
            : 0.0;

        $runsNeeded = null;
        $ballsRemaining = null;
        $rrr = null;

        if ($currentInnings === 2 && $fixture->target_runs && $fixture->status === 'live') {
            $runsNeeded = max(0, (int) $fixture->target_runs - $activeSummary['runs']);
            $ballsRemaining = max(0, $scheduledBalls - $activeSummary['legal_balls']);
            $rrr = $ballsRemaining > 0
                ? round($runsNeeded / ($ballsRemaining / 6), 2)
                : ($runsNeeded > 0 ? 99.99 : 0.0);
        }

        $stats = MatchPlayerStat::query()
            ->with('player')
            ->where('fixture_id', $fixture->id)
            ->get();

        $teamOneStats = $stats->where('team_id', $fixture->team_one_id);
        $teamTwoStats = $stats->where('team_id', $fixture->team_two_id);

        $formatBatters = fn ($collection) => $collection
            ->filter(fn ($stat) => $stat->balls_faced > 0 || $stat->out_type !== null)
            ->values()
            ->map(fn ($stat) => [
                'name' => $stat->player->name ?? 'N/A',
                'out_type' => $stat->out_type ?? 'not out',
                'runs' => (int) $stat->runs_scored,
                'balls' => (int) $stat->balls_faced,
                'fours' => (int) $stat->fours,
                'sixes' => (int) $stat->sixes,
                'sr' => $stat->balls_faced > 0
                    ? number_format(($stat->runs_scored / $stat->balls_faced) * 100, 2)
                    : '0.00',
            ])
            ->all();

        $formatBowlers = fn ($collection) => $collection
            ->filter(fn ($stat) => $stat->balls_bowled > 0 || $stat->runs_conceded > 0 || $stat->wickets_taken > 0)
            ->values()
            ->map(fn ($stat) => [
                'name' => $stat->player->name ?? 'N/A',
                'overs' => intdiv((int) $stat->balls_bowled, 6) . '.' . ((int) $stat->balls_bowled % 6),
                'maidens' => (int) ($stat->maiden_overs ?? 0),
                'runs' => (int) $stat->runs_conceded,
                'wickets' => (int) $stat->wickets_taken,
                'economy' => $stat->balls_bowled > 0
                    ? number_format($stat->runs_conceded / ($stat->balls_bowled / 6), 2)
                    : '0.00',
            ])
            ->all();

        $recentBalls = BallByBall::query()
            ->where('fixture_id', $fixture->id)
            ->with(['batsman', 'bowler', 'dismissedPlayer', 'assistedBy'])
            ->orderByDesc('innings_number')
            ->orderByDesc('id')
            ->take(24)
            ->get()
            ->map(function (BallByBall $ball): array {
                $badge = (string) $ball->total_runs;
                if ($ball->is_wicket) {
                    $badge = 'W';
                } elseif ($ball->extra_type === 'wide') {
                    $badge = $ball->total_runs > 1 ? $ball->total_runs . 'Wd' : 'Wd';
                } elseif ($ball->extra_type === 'no_ball') {
                    $badge = $ball->total_runs > 1 ? $ball->total_runs . 'Nb' : 'Nb';
                } elseif ($ball->extra_type === 'bye') {
                    $badge = $ball->total_runs . 'B';
                } elseif ($ball->extra_type === 'leg_bye') {
                    $badge = $ball->total_runs . 'Lb';
                }

                return [
                    'id' => $ball->id,
                    'innings' => (int) $ball->innings_number,
                    'over_ball' => "{$ball->over_number}.{$ball->ball_number}",
                    'batsman' => $ball->batsman->name ?? 'Batter',
                    'bowler' => $ball->bowler->name ?? 'Bowler',
                    'total_runs' => (int) $ball->total_runs,
                    'extra_type' => $ball->extra_type,
                    'is_wicket' => (bool) $ball->is_wicket,
                    'wicket_type' => $ball->wicket_type,
                    'dismissed' => $ball->dismissedPlayer->name ?? null,
                    'assisted_by' => $ball->assistedBy->name ?? null,
                    'badge' => $badge,
                ];
            })
            ->values()
            ->all();

        $matchTypeLabel = match ($fixture->match_type) {
            'quarter_final' => 'কোয়ার্টার ফাইনাল',
            'semi_final' => 'সেমি-ফাইনাল',
            'final' => 'ফাইনাল',
            default => 'লীগ পর্ব',
        };

        return [
            'id' => $fixture->id,
            'tournament_id' => $fixture->tournament_id,
            'tournament_name' => $fixture->tournament->name ?? 'MPL',
            'match_number' => $fixture->match_number,
            'match_type' => $fixture->match_type,
            'match_type_label' => $matchTypeLabel,
            'status' => $fixture->status,
            'total_overs' => $totalOvers,
            'current_innings' => $currentInnings,
            'batting_team_name' => $battingTeam->name ?? null,
            'target_runs' => $fixture->target_runs,
            'crr' => number_format($crr, 2),
            'rrr' => $rrr !== null ? number_format($rrr, 2) : null,
            'runs_needed' => $runsNeeded,
            'balls_remaining' => $ballsRemaining,
            'toss_text' => $fixture->toss_winner_team_id
                ? ($fixture->tossWinner->name ?? '') . ' টসে জিতে ' . ($fixture->toss_decision === 'bat' ? 'ব্যাটিং' : 'বোলিং') . ' বেছে নিয়েছে'
                : null,
            'winner_name' => $fixture->winner->name ?? null,
            'result_description' => $fixture->result_description,
            'man_of_the_match' => $fixture->manOfTheMatch->name ?? null,
            'team_one' => [
                'id' => $fixture->team_one_id,
                'name' => $fixture->teamOne->name ?? 'Team 1',
                'logo' => $fixture->teamOne && $fixture->teamOne->logo ? asset('storage/' . $fixture->teamOne->logo) : null,
                'score' => $fixture->team_one_score,
                'overs' => $fixture->team_one_overs,
                'batting' => $formatBatters($teamOneStats),
                'bowling_against' => $formatBowlers($teamTwoStats),
            ],
            'team_two' => [
                'id' => $fixture->team_two_id,
                'name' => $fixture->teamTwo->name ?? 'Team 2',
                'logo' => $fixture->teamTwo && $fixture->teamTwo->logo ? asset('storage/' . $fixture->teamTwo->logo) : null,
                'score' => $fixture->team_two_score,
                'overs' => $fixture->team_two_overs,
                'batting' => $formatBatters($teamTwoStats),
                'bowling_against' => $formatBowlers($teamOneStats),
            ],
            'recent_balls' => $recentBalls,
            'updated_at' => now()->format('h:i:s A'),
        ];
    }
}
