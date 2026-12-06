<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TournamentStandingsService
{
    public const POINTS_WIN = 2;
    public const POINTS_TIE = 1;
    public const POINTS_NO_RESULT = 1;
    public const POINTS_LOSS = 0;

    /**
     * Recalculate completed matches count, points table, and official cricket NRR
     * for all teams participating in a tournament.
     */
    public function recalculate(int $tournamentId): void
    {
        DB::transaction(function () use ($tournamentId): void {
            $tournament = Tournament::find($tournamentId);

            if (! $tournament) {
                return;
            }

            $completedMatchesCount = Fixture::query()
                ->where('tournament_id', $tournamentId)
                ->where('status', 'completed')
                ->count();

            $tournament->update([
                'completed_matches' => $completedMatchesCount,
            ]);

            $pivotRows = TournamentTeam::query()
                ->where('tournament_id', $tournamentId)
                ->get()
                ->keyBy('team_id');

            $groupFixtures = Fixture::query()
                ->where('tournament_id', $tournamentId)
                ->where('status', 'completed')
                ->where('match_type', 'group')
                ->with(['balls', 'teamOne.players', 'teamTwo.players'])
                ->get();

            $stats = [];

            foreach ($pivotRows as $teamId => $pivot) {
                $stats[(int) $teamId] = $this->emptyStanding();
            }

            foreach ($groupFixtures as $fixture) {
                $teamOneId = (int) $fixture->team_one_id;
                $teamTwoId = (int) $fixture->team_two_id;

                if (! $teamOneId || ! $teamTwoId) {
                    continue;
                }

                $stats[$teamOneId] ??= $this->emptyStanding();
                $stats[$teamTwoId] ??= $this->emptyStanding();

                $teamOneInnings = $this->extractTeamInningsData($fixture, $teamOneId, $fixture->teamOne);
                $teamTwoInnings = $this->extractTeamInningsData($fixture, $teamTwoId, $fixture->teamTwo);

                $stats[$teamOneId]['matches_played']++;
                $stats[$teamTwoId]['matches_played']++;

                $winnerId = $fixture->winner_team_id ? (int) $fixture->winner_team_id : null;

                if ($winnerId === $teamOneId) {
                    $stats[$teamOneId]['won']++;
                    $stats[$teamOneId]['points'] += self::POINTS_WIN;
                    $stats[$teamTwoId]['lost']++;
                    $stats[$teamTwoId]['points'] += self::POINTS_LOSS;
                    $countsForNrr = true;
                } elseif ($winnerId === $teamTwoId) {
                    $stats[$teamTwoId]['won']++;
                    $stats[$teamTwoId]['points'] += self::POINTS_WIN;
                    $stats[$teamOneId]['lost']++;
                    $stats[$teamOneId]['points'] += self::POINTS_LOSS;
                    $countsForNrr = true;
                } elseif (
                    $teamOneInnings['played_balls'] > 0
                    && $teamTwoInnings['played_balls'] > 0
                    && $teamOneInnings['runs'] === $teamTwoInnings['runs']
                ) {
                    $stats[$teamOneId]['tied']++;
                    $stats[$teamOneId]['points'] += self::POINTS_TIE;
                    $stats[$teamTwoId]['tied']++;
                    $stats[$teamTwoId]['points'] += self::POINTS_TIE;
                    $countsForNrr = true;
                } else {
                    $stats[$teamOneId]['no_result']++;
                    $stats[$teamOneId]['points'] += self::POINTS_NO_RESULT;
                    $stats[$teamTwoId]['no_result']++;
                    $stats[$teamTwoId]['points'] += self::POINTS_NO_RESULT;
                    $countsForNrr = false;
                }

                if ($countsForNrr && ($teamOneInnings['nrr_balls'] > 0 || $teamTwoInnings['nrr_balls'] > 0)) {
                    $stats[$teamOneId]['runs_for'] += $teamOneInnings['runs'];
                    $stats[$teamOneId]['balls_faced'] += $teamOneInnings['nrr_balls'];
                    $stats[$teamOneId]['runs_against'] += $teamTwoInnings['runs'];
                    $stats[$teamOneId]['balls_bowled'] += $teamTwoInnings['nrr_balls'];

                    $stats[$teamTwoId]['runs_for'] += $teamTwoInnings['runs'];
                    $stats[$teamTwoId]['balls_faced'] += $teamTwoInnings['nrr_balls'];
                    $stats[$teamTwoId]['runs_against'] += $teamOneInnings['runs'];
                    $stats[$teamTwoId]['balls_bowled'] += $teamOneInnings['nrr_balls'];
                }
            }

            foreach ($stats as $teamId => $row) {
                $oversFor = $row['balls_faced'] > 0 ? ($row['balls_faced'] / 6) : 0.0;
                $oversAgainst = $row['balls_bowled'] > 0 ? ($row['balls_bowled'] / 6) : 0.0;

                $forRate = $oversFor > 0 ? ($row['runs_for'] / $oversFor) : 0.0;
                $againstRate = $oversAgainst > 0 ? ($row['runs_against'] / $oversAgainst) : 0.0;
                $nrr = ($oversFor > 0 || $oversAgainst > 0) ? round($forRate - $againstRate, 3) : 0.0;

                TournamentTeam::updateOrCreate(
                    [
                        'tournament_id' => $tournamentId,
                        'team_id' => $teamId,
                    ],
                    [
                        'matches_played' => $row['matches_played'],
                        'won' => $row['won'],
                        'lost' => $row['lost'],
                        'tied' => $row['tied'],
                        'no_result' => $row['no_result'],
                        'points' => $row['points'],
                        'run_rate' => $nrr,
                        'runs_for' => $row['runs_for'],
                        'balls_faced' => $row['balls_faced'],
                        'runs_against' => $row['runs_against'],
                        'balls_bowled' => $row['balls_bowled'],
                    ]
                );
            }
        });
    }

    /**
     * Get ordered league standings for a tournament.
     */
    public function getStandings(int $tournamentId): Collection
    {
        return TournamentTeam::query()
            ->where('tournament_id', $tournamentId)
            ->with('team')
            ->orderByDesc('points')
            ->orderByDesc('run_rate')
            ->orderByDesc('won')
            ->orderBy('team_id')
            ->get();
    }

    /**
     * Extract runs, wickets, actual legal balls, and NRR-adjusted balls for one team in a fixture.
     * Applies official ICC all-out rule: an all-out team is credited with facing the full scheduled overs.
     *
     * @return array{runs: int, wickets: int, played_balls: int, nrr_balls: int}
     */
    private function extractTeamInningsData(Fixture $fixture, int $teamId, ?Team $team): array
    {
        $scheduledOvers = max(1, (int) ($fixture->total_overs ?: 20));
        $scheduledBalls = $scheduledOvers * 6;
        $maxWickets = $this->resolveMaxWickets($team);

        $runs = 0;
        $wickets = 0;
        $legalBalls = 0;

        if ($fixture->balls->isNotEmpty()) {
            $firstInningsTeamId = $this->getBattingTeamId($fixture, 1);
            $inningsNumber = ($firstInningsTeamId === $teamId) ? 1 : 2;
            $inningsBalls = $fixture->balls->where('innings_number', $inningsNumber);

            if ($inningsBalls->isNotEmpty()) {
                $runs = (int) $inningsBalls->sum(fn ($ball) => (int) $ball->batsman_runs + (int) $ball->extra_runs);
                $wickets = (int) $inningsBalls->where('is_wicket', true)->count();
                $legalBalls = (int) $inningsBalls
                    ->reject(fn ($ball) => in_array($ball->extra_type, ['wide', 'no_ball'], true))
                    ->count();
            }
        }

        if ($runs === 0 && $wickets === 0 && $legalBalls === 0) {
            $isTeamOne = (int) $fixture->team_one_id === $teamId;
            $scoreString = $isTeamOne ? $fixture->team_one_score : $fixture->team_two_score;
            $oversString = $isTeamOne ? $fixture->team_one_overs : $fixture->team_two_overs;

            [$runs, $wickets] = $this->parseScoreString($scoreString);
            $legalBalls = $this->parseOversToBalls($oversString);
        }

        $isAllOut = $wickets >= $maxWickets && ($legalBalls > 0 || $runs > 0 || $wickets > 0);
        $nrrBalls = $isAllOut ? $scheduledBalls : min($legalBalls, $scheduledBalls);

        return [
            'runs' => $runs,
            'wickets' => $wickets,
            'played_balls' => $legalBalls,
            'nrr_balls' => $nrrBalls,
        ];
    }

    private function getBattingTeamId(Fixture $fixture, int $inningsNumber): int
    {
        $tossWinner = $fixture->toss_winner_team_id ? (int) $fixture->toss_winner_team_id : null;
        $tossDecision = $fixture->toss_decision;

        if (! $tossWinner || ! $tossDecision) {
            return $inningsNumber === 1 ? (int) $fixture->team_one_id : (int) $fixture->team_two_id;
        }

        $otherTeamId = ($tossWinner === (int) $fixture->team_one_id)
            ? (int) $fixture->team_two_id
            : (int) $fixture->team_one_id;

        if ($inningsNumber === 1) {
            return $tossDecision === 'bat' ? $tossWinner : $otherTeamId;
        }

        return $tossDecision === 'bat' ? $otherTeamId : $tossWinner;
    }

    private function resolveMaxWickets(?Team $team): int
    {
        if (! $team) {
            return 10;
        }

        $playingXiCount = $team->players->where('is_playing_xi', true)->count();

        if ($playingXiCount >= 2) {
            return min(10, $playingXiCount - 1);
        }

        return 10;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parseScoreString(?string $score): array
    {
        if (! $score) {
            return [0, 0];
        }

        if (preg_match('/(\d+)\s*\/\s*(\d+)/', $score, $matches)) {
            return [(int) $matches[1], (int) $matches[2]];
        }

        if (preg_match('/(\d+)/', $score, $matches)) {
            return [(int) $matches[1], 0];
        }

        return [0, 0];
    }

    private function parseOversToBalls(?string $overs): int
    {
        if (! $overs) {
            return 0;
        }

        $clean = trim($overs);
        if (! is_numeric($clean)) {
            return 0;
        }

        $parts = explode('.', $clean);
        $completedOvers = (int) ($parts[0] ?? 0);
        $extraBalls = isset($parts[1]) ? min(5, (int) substr($parts[1], 0, 1)) : 0;

        return max(0, ($completedOvers * 6) + $extraBalls);
    }

    /**
     * @return array<string, int>
     */
    private function emptyStanding(): array
    {
        return [
            'matches_played' => 0,
            'won' => 0,
            'lost' => 0,
            'tied' => 0,
            'no_result' => 0,
            'points' => 0,
            'runs_for' => 0,
            'balls_faced' => 0,
            'runs_against' => 0,
            'balls_bowled' => 0,
        ];
    }
}
