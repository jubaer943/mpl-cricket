<?php

namespace App\Services;

use App\Models\BallByBall;
use App\Models\Fixture;
use App\Models\MatchPlayerStat;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CricketScoreService
{
    public function __construct(
        private readonly TournamentStandingsService $standingsService
    ) {}

    public function isLegalDelivery(?string $extraType): bool
    {
        return ! in_array($extraType, ['wide', 'no_ball'], true);
    }

    public function saveToss(Fixture $fixture, int $tossWinnerTeamId, string $tossDecision, ?int $totalOvers = null): Fixture
    {
        return DB::transaction(function () use ($fixture, $tossWinnerTeamId, $tossDecision, $totalOvers): Fixture {
            $updates = [
                'toss_winner_team_id' => $tossWinnerTeamId,
                'toss_decision' => $tossDecision,
                'current_innings' => 1,
                'status' => 'live',
            ];

            if ($totalOvers !== null && $totalOvers > 0) {
                $updates['total_overs'] = $totalOvers;
            }

            $fixture->update($updates);

            return $fixture->fresh(['teamOne.players', 'teamTwo.players', 'tossWinner']);
        });
    }

    /**
     * Record a ball delivery transactionally, rebuild fixture stats/scores,
     * compute strike rotation, and auto-transition innings or match completion.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ball: BallByBall, swap_strike: bool, over_completed: bool, event: ?string, fixture: Fixture}
     */
    public function recordBall(Fixture $fixture, array $payload): array
    {
        return DB::transaction(function () use ($fixture, $payload): array {
            $fixture = Fixture::with(['teamOne.players', 'teamTwo.players'])
                ->lockForUpdate()
                ->findOrFail($fixture->id);

            $inningsNumber = (int) ($payload['innings_number'] ?? $fixture->current_innings ?? 1);
            $extraType = ! empty($payload['extra_type']) ? (string) $payload['extra_type'] : null;
            $rawRuns = max(0, (int) ($payload['runs'] ?? $payload['batsman_runs'] ?? 0));

            [$batsmanRuns, $extraRuns, $runsCrossed] = $this->resolveRuns(
                $extraType,
                $rawRuns,
                isset($payload['extra_runs']) ? (int) $payload['extra_runs'] : null
            );

            $totalRuns = $batsmanRuns + $extraRuns;

            $legalBallsBefore = $this->countLegalBalls($fixture->id, $inningsNumber);
            $overNumber = intdiv($legalBallsBefore, 6);
            $ballNumber = ($legalBallsBefore % 6) + 1;

            $isWicket = (bool) ($payload['is_wicket'] ?? false);
            $wicketType = $isWicket ? ($payload['wicket_type'] ?? 'bowled') : null;
            $dismissedPlayerId = $isWicket
                ? (int) ($payload['dismissed_player_id'] ?? $payload['batsman_id'])
                : null;
            $assistedByPlayerId = ($isWicket && ! empty($payload['assisted_by_player_id']))
                ? (int) $payload['assisted_by_player_id']
                : null;

            $ball = BallByBall::create([
                'fixture_id' => $fixture->id,
                'innings_number' => $inningsNumber,
                'over_number' => $overNumber,
                'ball_number' => $ballNumber,
                'bowler_id' => (int) $payload['bowler_id'],
                'batsman_id' => (int) $payload['batsman_id'],
                'non_striker_id' => ! empty($payload['non_striker_id']) ? (int) $payload['non_striker_id'] : null,
                'batsman_runs' => $batsmanRuns,
                'extra_runs' => $extraRuns,
                'total_runs' => $totalRuns,
                'extra_type' => $extraType,
                'is_wicket' => $isWicket,
                'wicket_type' => $wicketType,
                'dismissed_player_id' => $dismissedPlayerId,
                'assisted_by_player_id' => $assistedByPlayerId,
                'commentary' => $payload['commentary'] ?? null,
            ]);

            $this->recalculateFixture($fixture);

            $isLegal = $this->isLegalDelivery($extraType);
            $overCompleted = $isLegal && (($legalBallsBefore + 1) % 6 === 0);
            $swapStrike = ($runsCrossed % 2) === 1;
            if ($overCompleted) {
                $swapStrike = ! $swapStrike;
            }

            $event = null;
            $scheduledBalls = max(1, (int) ($fixture->total_overs ?: 20)) * 6;
            $inningsSummary = $this->getInningsSummary($fixture->id, $inningsNumber);
            $battingTeam = $this->getBattingTeam($fixture, $inningsNumber);
            $maxWickets = $this->getMaxWicketsForTeam($battingTeam);

            if ($inningsNumber === 1) {
                if ($inningsSummary['legal_balls'] >= $scheduledBalls || $inningsSummary['wickets'] >= $maxWickets) {
                    $this->startSecondInnings($fixture);
                    $event = 'innings_switched';
                }
            } elseif ($inningsNumber === 2) {
                $firstInnings = $this->getInningsSummary($fixture->id, 1);
                $target = $fixture->target_runs ?: ($firstInnings['runs'] + 1);

                if (
                    $inningsSummary['runs'] >= $target
                    || $inningsSummary['legal_balls'] >= $scheduledBalls
                    || $inningsSummary['wickets'] >= $maxWickets
                ) {
                    $this->completeMatch($fixture);
                    $event = 'match_completed';
                }
            }

            return [
                'ball' => $ball,
                'swap_strike' => $swapStrike,
                'over_completed' => $overCompleted,
                'event' => $event,
                'fixture' => $fixture->fresh(['teamOne.players', 'teamTwo.players', 'tossWinner', 'winner']),
            ];
        });
    }

    /**
     * Undo the most recent ball safely, rebuilding stats/scores and reopening
     * the match or 1st innings if the undone ball caused a state transition.
     */
    public function undoLastBall(Fixture $fixture): ?BallByBall
    {
        return DB::transaction(function () use ($fixture): ?BallByBall {
            $fixture = Fixture::with(['teamOne.players', 'teamTwo.players'])
                ->lockForUpdate()
                ->findOrFail($fixture->id);

            $lastBall = BallByBall::query()
                ->where('fixture_id', $fixture->id)
                ->orderByDesc('innings_number')
                ->orderByDesc('id')
                ->first();

            if (! $lastBall) {
                return null;
            }

            $wasCompleted = $fixture->status === 'completed';
            $ballInnings = (int) $lastBall->innings_number;

            $lastBall->delete();

            if ($wasCompleted) {
                $fixture->update([
                    'status' => 'live',
                    'winner_team_id' => null,
                    'result_description' => null,
                    'current_innings' => $ballInnings,
                ]);
            } elseif ((int) $fixture->current_innings > $ballInnings) {
                $hasLaterBalls = BallByBall::query()
                    ->where('fixture_id', $fixture->id)
                    ->where('innings_number', '>', $ballInnings)
                    ->exists();

                if (! $hasLaterBalls) {
                    $fixture->update([
                        'current_innings' => $ballInnings,
                        'target_runs' => null,
                        'status' => 'live',
                    ]);
                }
            }

            $this->recalculateFixture($fixture, clearEmptyScores: true);

            if ($wasCompleted) {
                $this->standingsService->recalculate((int) $fixture->tournament_id);
            }

            return $lastBall;
        });
    }

    /**
     * Transition fixture to 2nd innings and lock in the chase target.
     */
    public function startSecondInnings(Fixture $fixture): Fixture
    {
        return DB::transaction(function () use ($fixture): Fixture {
            $fixture = Fixture::lockForUpdate()->findOrFail($fixture->id);
            $firstInnings = $this->getInningsSummary($fixture->id, 1);

            $fixture->update([
                'current_innings' => 2,
                'target_runs' => $firstInnings['runs'] + 1,
                'status' => 'live',
            ]);

            return $fixture->fresh(['teamOne.players', 'teamTwo.players', 'tossWinner']);
        });
    }

    /**
     * Complete or update match result, compute official winner/margin when omitted,
     * and recalculate tournament standings & NRR.
     */
    public function completeMatch(
        Fixture $fixture,
        ?int $winnerTeamId = null,
        ?string $resultDescription = null,
        ?int $manOfTheMatchId = null,
        bool $overrideResult = false
    ): Fixture {
        return DB::transaction(function () use ($fixture, $winnerTeamId, $resultDescription, $manOfTheMatchId, $overrideResult): Fixture {
            $fixture = Fixture::with(['teamOne.players', 'teamTwo.players'])
                ->lockForUpdate()
                ->findOrFail($fixture->id);

            $hasBalls = BallByBall::where('fixture_id', $fixture->id)->exists();
            if ($hasBalls) {
                $this->recalculateFixture($fixture);
                $fixture->refresh();
            }

            if (! $overrideResult && $winnerTeamId === null && empty($resultDescription)) {
                [$winnerTeamId, $resultDescription] = $this->computeAutomaticResult($fixture);
            }

            $updates = [
                'status' => 'completed',
                'winner_team_id' => $winnerTeamId,
                'result_description' => $resultDescription,
            ];

            if ($manOfTheMatchId !== null) {
                $updates['man_of_the_match_id'] = $manOfTheMatchId ?: null;
            }

            $fixture->update($updates);

            $this->standingsService->recalculate((int) $fixture->tournament_id);
            app(KnockoutStageService::class)->syncChampionFromFinal($fixture);

            return $fixture->fresh(['teamOne.players', 'teamTwo.players', 'tossWinner', 'winner', 'manOfTheMatch']);
        });
    }

    /**
     * Deterministically rebuild MatchPlayerStat rows and fixture score summaries
     * directly from ball_by_balls so there is zero stat drift.
     */
    public function recalculateFixture(Fixture $fixture, bool $clearEmptyScores = false): Fixture
    {
        return DB::transaction(function () use ($fixture, $clearEmptyScores): Fixture {
            $fixture = Fixture::with(['teamOne', 'teamTwo'])->findOrFail($fixture->id);

            $balls = BallByBall::query()
                ->where('fixture_id', $fixture->id)
                ->orderBy('innings_number')
                ->orderBy('id')
                ->get();

            if ($balls->isEmpty()) {
                MatchPlayerStat::where('fixture_id', $fixture->id)->delete();

                if ($clearEmptyScores) {
                    $fixture->update([
                        'team_one_score' => null,
                        'team_one_overs' => null,
                        'team_two_score' => null,
                        'team_two_overs' => null,
                        'target_runs' => null,
                    ]);
                }

                return $fixture->fresh();
            }

            $this->rebuildPlayerStats($fixture, $balls);
            $this->updateFixtureScoresFromBalls($fixture, $balls);

            return $fixture->fresh();
        });
    }

    /**
     * Return current over/ball progress and last-over bowler restriction for an innings.
     *
     * @return array{over_number: int, valid_balls_in_over: int, ball_number: int, total_valid_balls: int, last_over_bowler_id: ?int, active_bowler_id: ?int}
     */
    public function getOverState(int $fixtureId, int $inningsNumber): array
    {
        $totalValidBalls = $this->countLegalBalls($fixtureId, $inningsNumber);
        $overNumber = intdiv($totalValidBalls, 6);
        $validBallsInOver = $totalValidBalls % 6;
        $ballNumber = $validBallsInOver + 1;

        $lastBall = BallByBall::query()
            ->where('fixture_id', $fixtureId)
            ->where('innings_number', $inningsNumber)
            ->orderByDesc('id')
            ->first();

        $lastOverBowlerId = null;
        $activeBowlerId = null;

        if ($lastBall) {
            if ($validBallsInOver === 0 && $totalValidBalls > 0) {
                $lastOverBowlerId = (int) $lastBall->bowler_id;
            } else {
                $activeBowlerId = (int) $lastBall->bowler_id;
            }
        }

        return [
            'over_number' => $overNumber,
            'valid_balls_in_over' => $validBallsInOver,
            'ball_number' => $ballNumber,
            'total_valid_balls' => $totalValidBalls,
            'last_over_bowler_id' => $lastOverBowlerId,
            'active_bowler_id' => $activeBowlerId,
        ];
    }

    /**
     * @return array{runs: int, wickets: int, legal_balls: int, overs_formatted: string, score_formatted: string}
     */
    public function getInningsSummary(int $fixtureId, int $inningsNumber): array
    {
        $balls = BallByBall::query()
            ->where('fixture_id', $fixtureId)
            ->where('innings_number', $inningsNumber)
            ->get();

        return $this->summarizeBalls($balls);
    }

    public function getBattingTeamId(Fixture $fixture, int $inningsNumber): int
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

    public function getBowlingTeamId(Fixture $fixture, int $inningsNumber): int
    {
        $battingTeamId = $this->getBattingTeamId($fixture, $inningsNumber);

        return $battingTeamId === (int) $fixture->team_one_id
            ? (int) $fixture->team_two_id
            : (int) $fixture->team_one_id;
    }

    public function getBattingTeam(Fixture $fixture, int $inningsNumber): ?Team
    {
        $teamId = $this->getBattingTeamId($fixture, $inningsNumber);

        return (int) $fixture->team_one_id === $teamId ? $fixture->teamOne : $fixture->teamTwo;
    }

    public function getBowlingTeam(Fixture $fixture, int $inningsNumber): ?Team
    {
        $teamId = $this->getBowlingTeamId($fixture, $inningsNumber);

        return (int) $fixture->team_one_id === $teamId ? $fixture->teamOne : $fixture->teamTwo;
    }

    public function getMaxWicketsForTeam(?Team $team): int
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

    private function countLegalBalls(int $fixtureId, int $inningsNumber): int
    {
        return BallByBall::query()
            ->where('fixture_id', $fixtureId)
            ->where('innings_number', $inningsNumber)
            ->where(function ($query): void {
                $query->whereNull('extra_type')
                    ->orWhereNotIn('extra_type', ['wide', 'no_ball']);
            })
            ->count();
    }

    /**
     * Resolve (batsman_runs, extra_runs, physical_runs_crossed) from delivery type.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function resolveRuns(?string $extraType, int $rawRuns, ?int $explicitExtraRuns = null): array
    {
        return match ($extraType) {
            'wide' => [
                0,
                $explicitExtraRuns !== null ? max(1, $explicitExtraRuns) : (1 + $rawRuns),
                $explicitExtraRuns !== null ? max(0, $explicitExtraRuns - 1) : $rawRuns,
            ],
            'no_ball' => [
                $rawRuns,
                $explicitExtraRuns !== null ? max(1, $explicitExtraRuns) : 1,
                $rawRuns,
            ],
            'bye', 'leg_bye' => [
                0,
                $explicitExtraRuns !== null ? max(0, $explicitExtraRuns) : $rawRuns,
                $explicitExtraRuns !== null ? max(0, $explicitExtraRuns) : $rawRuns,
            ],
            'penalty' => [
                0,
                $explicitExtraRuns !== null ? max(1, $explicitExtraRuns) : max(1, $rawRuns),
                0,
            ],
            default => [$rawRuns, 0, $rawRuns],
        };
    }

    private function rebuildPlayerStats(Fixture $fixture, Collection $balls): void
    {
        $statsMap = [];
        $overTracker = [];

        $initStat = function (int $playerId, int $teamId) use (&$statsMap, $fixture): void {
            if (! isset($statsMap[$playerId])) {
                $statsMap[$playerId] = [
                    'fixture_id' => $fixture->id,
                    'player_id' => $playerId,
                    'team_id' => $teamId,
                    'runs_scored' => 0,
                    'balls_faced' => 0,
                    'fours' => 0,
                    'sixes' => 0,
                    'out_type' => null,
                    'overs_bowled' => 0.0,
                    'balls_bowled' => 0,
                    'runs_conceded' => 0,
                    'wickets_taken' => 0,
                    'maiden_overs' => 0,
                    'catches' => 0,
                    'stumpings' => 0,
                ];
            }
        };

        foreach ($balls as $ball) {
            $innings = (int) $ball->innings_number;
            $battingTeamId = $this->getBattingTeamId($fixture, $innings);
            $bowlingTeamId = $this->getBowlingTeamId($fixture, $innings);

            // 1. Striker batting stats
            $batsmanId = (int) $ball->batsman_id;
            $initStat($batsmanId, $battingTeamId);

            if ($ball->extra_type !== 'wide') {
                $statsMap[$batsmanId]['balls_faced']++;
            }

            $batsmanRuns = (int) $ball->batsman_runs;
            if ($batsmanRuns > 0) {
                $statsMap[$batsmanId]['runs_scored'] += $batsmanRuns;
                if ($batsmanRuns === 4) {
                    $statsMap[$batsmanId]['fours']++;
                } elseif ($batsmanRuns === 6) {
                    $statsMap[$batsmanId]['sixes']++;
                }
            }

            // 2. Dismissal (may be striker or non-striker on run_out)
            if ($ball->is_wicket) {
                $dismissedId = (int) ($ball->dismissed_player_id ?: $batsmanId);
                $initStat($dismissedId, $battingTeamId);
                $statsMap[$dismissedId]['out_type'] = $ball->wicket_type ?: 'out';
            }

            // 3. Bowler stats
            $bowlerId = (int) $ball->bowler_id;
            $initStat($bowlerId, $bowlingTeamId);

            $bowlerConceded = $batsmanRuns;
            if (in_array($ball->extra_type, ['wide', 'no_ball'], true)) {
                $bowlerConceded += (int) $ball->extra_runs;
            }
            $statsMap[$bowlerId]['runs_conceded'] += $bowlerConceded;

            $isLegal = $this->isLegalDelivery($ball->extra_type);
            if ($isLegal) {
                $statsMap[$bowlerId]['balls_bowled']++;
            }

            if ($ball->is_wicket && $ball->wicket_type !== 'run_out') {
                $statsMap[$bowlerId]['wickets_taken']++;
            }

            $overKey = "{$innings}:{$ball->over_number}:{$bowlerId}";
            if (! isset($overTracker[$overKey])) {
                $overTracker[$overKey] = [
                    'bowler_id' => $bowlerId,
                    'legal_balls' => 0,
                    'bowler_runs' => 0,
                ];
            }
            if ($isLegal) {
                $overTracker[$overKey]['legal_balls']++;
            }
            $overTracker[$overKey]['bowler_runs'] += $bowlerConceded;

            // 4. Fielding assists (catches & stumpings)
            if ($ball->is_wicket && $ball->assisted_by_player_id) {
                $fielderId = (int) $ball->assisted_by_player_id;
                $initStat($fielderId, $bowlingTeamId);

                if ($ball->wicket_type === 'caught') {
                    $statsMap[$fielderId]['catches']++;
                } elseif ($ball->wicket_type === 'stumped') {
                    $statsMap[$fielderId]['stumpings']++;
                }
            }
        }

        // Compute maiden overs
        foreach ($overTracker as $over) {
            if ($over['legal_balls'] === 6 && $over['bowler_runs'] === 0) {
                $statsMap[$over['bowler_id']]['maiden_overs']++;
            }
        }

        // Compute overs_bowled decimal representation (e.g., 7 balls -> 1.1)
        foreach ($statsMap as $playerId => $stat) {
            $ballsBowled = $stat['balls_bowled'];
            $statsMap[$playerId]['overs_bowled'] = (float) (intdiv($ballsBowled, 6) . '.' . ($ballsBowled % 6));
        }

        MatchPlayerStat::where('fixture_id', $fixture->id)->delete();

        $now = now();
        $insertRows = [];
        foreach ($statsMap as $row) {
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
            $insertRows[] = $row;
        }

        if (! empty($insertRows)) {
            MatchPlayerStat::insert($insertRows);
        }
    }

    private function updateFixtureScoresFromBalls(Fixture $fixture, Collection $balls): void
    {
        $firstBalls = $balls->where('innings_number', 1);
        $secondBalls = $balls->where('innings_number', 2);

        $firstSummary = $firstBalls->isNotEmpty() ? $this->summarizeBalls($firstBalls) : null;
        $secondSummary = $secondBalls->isNotEmpty() ? $this->summarizeBalls($secondBalls) : null;

        $battingFirstTeamId = $this->getBattingTeamId($fixture, 1);

        if ((int) $fixture->team_one_id === $battingFirstTeamId) {
            $updates = [
                'team_one_score' => $firstSummary ? $firstSummary['score_formatted'] : null,
                'team_one_overs' => $firstSummary ? $firstSummary['overs_formatted'] : null,
                'team_two_score' => $secondSummary ? $secondSummary['score_formatted'] : null,
                'team_two_overs' => $secondSummary ? $secondSummary['overs_formatted'] : null,
            ];
        } else {
            $updates = [
                'team_two_score' => $firstSummary ? $firstSummary['score_formatted'] : null,
                'team_two_overs' => $firstSummary ? $firstSummary['overs_formatted'] : null,
                'team_one_score' => $secondSummary ? $secondSummary['score_formatted'] : null,
                'team_one_overs' => $secondSummary ? $secondSummary['overs_formatted'] : null,
            ];
        }

        if ((int) $fixture->current_innings >= 2 && $firstSummary) {
            $updates['target_runs'] = $firstSummary['runs'] + 1;
        }

        $fixture->update($updates);
    }

    /**
     * @return array{runs: int, wickets: int, legal_balls: int, overs_formatted: string, score_formatted: string}
     */
    private function summarizeBalls(Collection $balls): array
    {
        $runs = (int) $balls->sum(fn ($ball) => (int) $ball->batsman_runs + (int) $ball->extra_runs);
        $wickets = (int) $balls->where('is_wicket', true)->count();
        $legalBalls = (int) $balls
            ->reject(fn ($ball) => in_array($ball->extra_type, ['wide', 'no_ball'], true))
            ->count();

        $overs = intdiv($legalBalls, 6);
        $remainingBalls = $legalBalls % 6;

        return [
            'runs' => $runs,
            'wickets' => $wickets,
            'legal_balls' => $legalBalls,
            'overs_formatted' => "{$overs}.{$remainingBalls}",
            'score_formatted' => "{$runs}/{$wickets}",
        ];
    }

    /**
     * @return array{0: ?int, 1: string}
     */
    private function computeAutomaticResult(Fixture $fixture): array
    {
        $firstSummary = $this->getInningsSummary($fixture->id, 1);
        $secondSummary = $this->getInningsSummary($fixture->id, 2);

        $battingFirstId = $this->getBattingTeamId($fixture, 1);
        $battingSecondId = $this->getBattingTeamId($fixture, 2);

        $battingFirstTeam = $this->getBattingTeam($fixture, 1);
        $battingSecondTeam = $this->getBattingTeam($fixture, 2);

        if ($secondSummary['runs'] > $firstSummary['runs']) {
            $maxWickets = $this->getMaxWicketsForTeam($battingSecondTeam);
            $wicketsRemaining = max(1, $maxWickets - $secondSummary['wickets']);
            $label = $wicketsRemaining === 1 ? 'wicket' : 'wickets';

            return [
                $battingSecondId,
                ($battingSecondTeam->name ?? 'Team 2') . " won by {$wicketsRemaining} {$label}",
            ];
        }

        if ($firstSummary['runs'] > $secondSummary['runs']) {
            $margin = $firstSummary['runs'] - $secondSummary['runs'];
            $label = $margin === 1 ? 'run' : 'runs';

            return [
                $battingFirstId,
                ($battingFirstTeam->name ?? 'Team 1') . " won by {$margin} {$label}",
            ];
        }

        return [null, 'Match Tied'];
    }
}
