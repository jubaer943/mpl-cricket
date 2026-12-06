<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Tournament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class KnockoutStageService
{
    public function __construct(
        private readonly TournamentStandingsService $standingsService
    ) {}

    /**
     * Generate Semi-Final fixtures either automatically from top-4 league standings
     * or manually from admin-selected matchups.
     *
     * @param  array<int, array{team_one_id: int, team_two_id: int}>|null  $manualMatchups
     * @return Collection<int, Fixture>
     */
    public function generateSemiFinals(
        Tournament $tournament,
        string $mode = 'auto',
        string $pairing = '1v4_2v3',
        ?array $manualMatchups = null,
        int $totalOvers = 20,
        bool $replaceExisting = false
    ): Collection {
        return DB::transaction(function () use ($tournament, $mode, $pairing, $manualMatchups, $totalOvers, $replaceExisting): Collection {
            $existingUpcoming = Fixture::query()
                ->where('tournament_id', $tournament->id)
                ->where('match_type', 'semi_final');

            if ($replaceExisting) {
                $existingUpcoming->where('status', 'upcoming')->delete();
            } elseif ($existingUpcoming->exists()) {
                throw new InvalidArgumentException('এই টুর্নামেন্টে ইতিমধ্যে সেমি-ফাইনাল ফিক্সচার রয়েছে। নতুন করে তৈরি করতে Replace অপশন চালু করুন।');
            }

            if ($mode === 'manual') {
                $matchups = $this->validateManualSemiFinals($manualMatchups ?? []);
            } else {
                $this->standingsService->recalculate($tournament->id);
                $standings = $this->standingsService->getStandings($tournament->id);

                if ($standings->count() < 4) {
                    throw new InvalidArgumentException('অটো সেমি-ফাইনাল তৈরি করতে কমপক্ষে ৪টি দল থাকতে হবে।');
                }

                $top4 = $standings->take(4)->values();

                if ($pairing === '1v2_3v4') {
                    $matchups = [
                        ['team_one_id' => (int) $top4[0]->team_id, 'team_two_id' => (int) $top4[1]->team_id],
                        ['team_one_id' => (int) $top4[2]->team_id, 'team_two_id' => (int) $top4[3]->team_id],
                    ];
                } else {
                    $matchups = [
                        ['team_one_id' => (int) $top4[0]->team_id, 'team_two_id' => (int) $top4[3]->team_id],
                        ['team_one_id' => (int) $top4[1]->team_id, 'team_two_id' => (int) $top4[2]->team_id],
                    ];
                }
            }

            $nextMatchNumber = $this->nextMatchNumber($tournament->id);
            $created = collect();

            foreach ($matchups as $pair) {
                $created->push(Fixture::create([
                    'tournament_id' => $tournament->id,
                    'team_one_id' => $pair['team_one_id'],
                    'team_two_id' => $pair['team_two_id'],
                    'total_overs' => max(1, $totalOvers),
                    'current_innings' => 1,
                    'match_number' => $nextMatchNumber++,
                    'match_type' => 'semi_final',
                    'status' => 'upcoming',
                ]));
            }

            $this->syncTournamentMatchCounts($tournament);

            return $created;
        });
    }

    /**
     * Generate Final fixture automatically from completed Semi-Final winners
     * (or Top 2 standings if no semi-finals exist), or manually from admin selection.
     */
    public function generateFinal(
        Tournament $tournament,
        string $mode = 'auto',
        ?int $teamOneId = null,
        ?int $teamTwoId = null,
        int $totalOvers = 20,
        bool $replaceExisting = false
    ): Fixture {
        return DB::transaction(function () use ($tournament, $mode, $teamOneId, $teamTwoId, $totalOvers, $replaceExisting): Fixture {
            $existingFinals = Fixture::query()
                ->where('tournament_id', $tournament->id)
                ->where('match_type', 'final');

            if ($replaceExisting) {
                $existingFinals->where('status', 'upcoming')->delete();
            } elseif ($existingFinals->exists()) {
                throw new InvalidArgumentException('এই টুর্নামেন্টে ইতিমধ্যে ফাইনাল ফিক্সচার রয়েছে। নতুন করে তৈরি করতে Replace অপশন চালু করুন।');
            }

            if ($mode === 'manual') {
                if (! $teamOneId || ! $teamTwoId || $teamOneId === $teamTwoId) {
                    throw new InvalidArgumentException('ফাইনালের জন্য দুটি ভিন্ন দল নির্বাচন করুন।');
                }
                $finalistOneId = $teamOneId;
                $finalistTwoId = $teamTwoId;
            } else {
                $semiFinals = Fixture::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('match_type', 'semi_final')
                    ->orderBy('match_number')
                    ->orderBy('id')
                    ->get();

                if ($semiFinals->isNotEmpty()) {
                    $winners = $semiFinals
                        ->where('status', 'completed')
                        ->pluck('winner_team_id')
                        ->filter()
                        ->unique()
                        ->values();

                    if ($winners->count() < 2) {
                        throw new InvalidArgumentException('ফাইনাল অটো-জেনারেট করতে উভয় সেমি-ফাইনাল সম্পন্ন হয়ে বিজয়ী নির্ধারিত হতে হবে (অথবা Manual মোড ব্যবহার করুন)।');
                    }

                    $finalistOneId = (int) $winners[0];
                    $finalistTwoId = (int) $winners[1];
                } else {
                    $this->standingsService->recalculate($tournament->id);
                    $standings = $this->standingsService->getStandings($tournament->id);

                    if ($standings->count() < 2) {
                        throw new InvalidArgumentException('ফাইনাল তৈরি করতে কমপক্ষে ২টি দল থাকতে হবে।');
                    }

                    $finalistOneId = (int) $standings[0]->team_id;
                    $finalistTwoId = (int) $standings[1]->team_id;
                }
            }

            $fixture = Fixture::create([
                'tournament_id' => $tournament->id,
                'team_one_id' => $finalistOneId,
                'team_two_id' => $finalistTwoId,
                'total_overs' => max(1, $totalOvers),
                'current_innings' => 1,
                'match_number' => $this->nextMatchNumber($tournament->id),
                'match_type' => 'final',
                'status' => 'upcoming',
            ]);

            $this->syncTournamentMatchCounts($tournament);

            return $fixture;
        });
    }

    /**
     * Automatically sync tournament champion_team_id & runner_up_team_id when a Final completes.
     */
    public function syncChampionFromFinal(Fixture $fixture): void
    {
        if ($fixture->match_type !== 'final' || ! $fixture->tournament_id) {
            return;
        }

        $tournament = Tournament::find($fixture->tournament_id);
        if (! $tournament) {
            return;
        }

        if ($fixture->status === 'completed' && $fixture->winner_team_id) {
            $winnerId = (int) $fixture->winner_team_id;
            $runnerUpId = ((int) $fixture->team_one_id === $winnerId)
                ? (int) $fixture->team_two_id
                : (int) $fixture->team_one_id;

            $tournament->update([
                'champion_team_id' => $winnerId,
                'runner_up_team_id' => $runnerUpId,
            ]);
        }
    }

    /**
     * @param  array<int, array{team_one_id?: int|string|null, team_two_id?: int|string|null}>  $manualMatchups
     * @return array<int, array{team_one_id: int, team_two_id: int}>
     */
    private function validateManualSemiFinals(array $manualMatchups): array
    {
        $clean = [];

        foreach ($manualMatchups as $index => $pair) {
            $t1 = (int) ($pair['team_one_id'] ?? 0);
            $t2 = (int) ($pair['team_two_id'] ?? 0);

            if (! $t1 || ! $t2 || $t1 === $t2) {
                $num = $index + 1;
                throw new InvalidArgumentException("সেমি-ফাইনাল {$num}-এর জন্য দুটি ভিন্ন দল নির্বাচন করুন।");
            }

            $clean[] = ['team_one_id' => $t1, 'team_two_id' => $t2];
        }

        if (empty($clean)) {
            throw new InvalidArgumentException('কমপক্ষে একটি সেমি-ফাইনাল ম্যাচ নির্বাচন করুন।');
        }

        return $clean;
    }

    private function nextMatchNumber(int $tournamentId): int
    {
        return ((int) Fixture::where('tournament_id', $tournamentId)->max('match_number')) + 1;
    }

    private function syncTournamentMatchCounts(Tournament $tournament): void
    {
        $totalFixtures = Fixture::where('tournament_id', $tournament->id)->count();
        if ($totalFixtures > (int) $tournament->total_matches) {
            $tournament->update(['total_matches' => $totalFixtures]);
        }
    }
}
