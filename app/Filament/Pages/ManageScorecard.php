<?php

namespace App\Filament\Pages;

use App\Models\BallByBall;
use App\Models\Fixture;
use App\Models\MatchPlayerStat;
use App\Services\CricketScoreService;
use App\Services\TournamentStandingsService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ManageScorecard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected string $view = 'filament.pages.manage-scorecard';
    protected static bool $shouldRegisterNavigation = false;

    public $fixtureId;
    public $fixture;

    // Toss & Overs Inputs
    public $toss_winner_team_id;
    public $toss_decision;
    public $total_overs = 20;

    // Match State Variables
    public $innings_number = 1;
    public $battingTeam;
    public $bowlingTeam;

    // Live Ball Inputs
    public $batsman_id;
    public $non_striker_id;
    public $bowler_id;
    public $last_bowler_id;
    public $batsman_runs = 0;
    public $extra_type = '';

    // Over Tracking
    public $over_number = 0;
    public $ball_number = 1;
    public $valid_balls_in_over = 0;

    // Out Modal State
    public $showWicketModal = false;
    public $dismissed_player_id;
    public $wicket_type = 'bowled';
    public $assisted_by_player_id = null;
    public $new_batsman_id = null;

    // Result Override / Management State
    public $result_winner_team_id = null;
    public $result_description = '';
    public $man_of_the_match_id = null;

    public function mount(): void
    {
        $this->fixtureId = request()->query('fixtureId') ?? request()->route('record');
        $this->loadMatchData();
    }

    public function loadMatchData(): void
    {
        $scoreService = app(CricketScoreService::class);

        $this->fixture = Fixture::with([
            'teamOne.players',
            'teamTwo.players',
            'tossWinner',
            'winner',
            'manOfTheMatch',
        ])->findOrFail($this->fixtureId);

        $this->total_overs = (int) ($this->fixture->total_overs ?: 20);
        $this->innings_number = (int) ($this->fixture->current_innings ?: 1);

        $this->toss_winner_team_id = $this->fixture->toss_winner_team_id;
        $this->toss_decision = $this->fixture->toss_decision;

        $this->result_winner_team_id = $this->fixture->winner_team_id;
        $this->result_description = (string) ($this->fixture->result_description ?? '');
        $this->man_of_the_match_id = $this->fixture->man_of_the_match_id;

        if ($this->toss_winner_team_id && $this->toss_decision) {
            $this->battingTeam = $scoreService->getBattingTeam($this->fixture, $this->innings_number);
            $this->bowlingTeam = $scoreService->getBowlingTeam($this->fixture, $this->innings_number);
        } else {
            $this->battingTeam = null;
            $this->bowlingTeam = null;
        }

        $overState = $scoreService->getOverState((int) $this->fixture->id, $this->innings_number);
        $this->over_number = $overState['over_number'];
        $this->valid_balls_in_over = $overState['valid_balls_in_over'];
        $this->ball_number = $overState['ball_number'];
        $this->last_bowler_id = $overState['last_over_bowler_id'];

        if ($overState['active_bowler_id']) {
            $this->bowler_id = $overState['active_bowler_id'];
        } elseif ($this->last_bowler_id && (int) $this->bowler_id === (int) $this->last_bowler_id) {
            $this->bowler_id = null;
        }
    }

    public function saveToss(CricketScoreService $scoreService): void
    {
        $this->validate([
            'toss_winner_team_id' => 'required',
            'toss_decision' => 'required|in:bat,bowl',
            'total_overs' => 'required|integer|min:1|max:50',
        ]);

        $scoreService->saveToss(
            $this->fixture,
            (int) $this->toss_winner_team_id,
            (string) $this->toss_decision,
            (int) $this->total_overs
        );

        $this->loadMatchData();

        Notification::make()->title('টস ও ইনিংস সফলভাবে সেভ করা হয়েছে!')->success()->send();
    }

    public function swapStrike(): void
    {
        $temp = $this->batsman_id;
        $this->batsman_id = $this->non_striker_id;
        $this->non_striker_id = $temp;
    }

    public function submitBall(CricketScoreService $scoreService): void
    {
        $this->validate([
            'batsman_id' => 'required',
            'non_striker_id' => 'required|different:batsman_id',
            'bowler_id' => 'required',
        ]);

        if ($this->valid_balls_in_over === 0 && $this->last_bowler_id && (int) $this->bowler_id === (int) $this->last_bowler_id) {
            Notification::make()
                ->title('একই বোলার পরপর দুটি ওভার বল করতে পারবেন না!')
                ->warning()
                ->send();

            return;
        }

        $result = $scoreService->recordBall($this->fixture, [
            'innings_number' => $this->innings_number,
            'bowler_id' => $this->bowler_id,
            'batsman_id' => $this->batsman_id,
            'non_striker_id' => $this->non_striker_id,
            'runs' => (int) $this->batsman_runs,
            'extra_type' => $this->extra_type ?: null,
            'is_wicket' => false,
        ]);

        if ($result['swap_strike']) {
            $this->swapStrike();
        }

        $this->handleMatchEvent($result['event']);
        $this->resetBallInput();
        $this->loadMatchData();
    }

    public function openWicketModal(): void
    {
        $this->validate([
            'batsman_id' => 'required',
            'bowler_id' => 'required',
        ]);

        $this->dismissed_player_id = $this->batsman_id;
        $this->wicket_type = 'bowled';
        $this->assisted_by_player_id = null;
        $this->new_batsman_id = null;
        $this->showWicketModal = true;
    }

    public function confirmWicket(CricketScoreService $scoreService): void
    {
        $this->validate([
            'dismissed_player_id' => 'required',
            'wicket_type' => 'required|in:bowled,caught,lbw,run_out,stumped',
        ]);

        if ($this->valid_balls_in_over === 0 && $this->last_bowler_id && (int) $this->bowler_id === (int) $this->last_bowler_id) {
            Notification::make()
                ->title('একই বোলার পরপর দুটি ওভার বল করতে পারবেন না!')
                ->warning()
                ->send();

            return;
        }

        $result = $scoreService->recordBall($this->fixture, [
            'innings_number' => $this->innings_number,
            'bowler_id' => $this->bowler_id,
            'batsman_id' => $this->batsman_id,
            'non_striker_id' => $this->non_striker_id,
            'runs' => (int) $this->batsman_runs,
            'extra_type' => $this->extra_type ?: null,
            'is_wicket' => true,
            'wicket_type' => $this->wicket_type,
            'dismissed_player_id' => $this->dismissed_player_id,
            'assisted_by_player_id' => in_array($this->wicket_type, ['caught', 'stumped', 'run_out'], true)
                ? ($this->assisted_by_player_id ?: null)
                : null,
        ]);

        if ((int) $this->dismissed_player_id === (int) $this->batsman_id) {
            $this->batsman_id = $this->new_batsman_id ?: null;
        } else {
            $this->non_striker_id = $this->new_batsman_id ?: null;
        }

        if ($result['swap_strike']) {
            $this->swapStrike();
        }

        $this->showWicketModal = false;
        $this->assisted_by_player_id = null;
        $this->new_batsman_id = null;

        $this->handleMatchEvent($result['event']);
        $this->resetBallInput();
        $this->loadMatchData();
    }

    public function undoLastBall(CricketScoreService $scoreService): void
    {
        $deleted = $scoreService->undoLastBall($this->fixture);

        if (! $deleted) {
            Notification::make()->title('আনডু করার মতো কোনো বল নেই।')->warning()->send();

            return;
        }

        $this->batsman_id = $deleted->batsman_id;
        $this->non_striker_id = $deleted->non_striker_id;
        $this->bowler_id = $deleted->bowler_id;

        $this->resetBallInput();
        $this->loadMatchData();

        Notification::make()
            ->title("সর্বশেষ বল ({$deleted->over_number}.{$deleted->ball_number}) সফলভাবে আনডু করা হয়েছে!")
            ->info()
            ->send();
    }

    public function startSecondInnings(CricketScoreService $scoreService): void
    {
        $fixture = $scoreService->startSecondInnings($this->fixture);
        $this->clearCreaseSelections();
        $this->loadMatchData();

        Notification::make()
            ->title("২য় ইনিংস শুরু হয়েছে! টার্গেট: {$fixture->target_runs} রান।")
            ->success()
            ->send();
    }

    public function completeMatchAuto(CricketScoreService $scoreService): void
    {
        $fixture = $scoreService->completeMatch(
            $this->fixture,
            manOfTheMatchId: $this->man_of_the_match_id ? (int) $this->man_of_the_match_id : null
        );

        $this->clearCreaseSelections();
        $this->loadMatchData();

        Notification::make()
            ->title('ম্যাচ সম্পন্ন হয়েছে: ' . ($fixture->result_description ?? 'Completed'))
            ->success()
            ->send();
    }

    public function saveMatchResult(CricketScoreService $scoreService): void
    {
        $scoreService->completeMatch(
            $this->fixture,
            winnerTeamId: $this->result_winner_team_id ? (int) $this->result_winner_team_id : null,
            resultDescription: trim((string) $this->result_description) ?: null,
            manOfTheMatchId: $this->man_of_the_match_id ? (int) $this->man_of_the_match_id : 0,
            overrideResult: true
        );

        $this->loadMatchData();

        Notification::make()
            ->title('ম্যাচের ফলাফল ও পয়েন্ট টেবিল (NRR সহ) আপডেট হয়েছে!')
            ->success()
            ->send();
    }

    public function recalculateMatch(
        CricketScoreService $scoreService,
        TournamentStandingsService $standingsService
    ): void {
        $scoreService->recalculateFixture($this->fixture);
        $standingsService->recalculate((int) $this->fixture->tournament_id);
        $this->loadMatchData();

        Notification::make()
            ->title('স্কোরকার্ড, পয়েন্ট টেবিল ও NRR পুনরায় হিসাব করা হয়েছে!')
            ->success()
            ->send();
    }

    private function handleMatchEvent(?string $event): void
    {
        if ($event === 'innings_switched') {
            $this->clearCreaseSelections();
            Notification::make()
                ->title('১ম ইনিংস সমাপ্ত! ২য় ইনিংস শুরু হয়েছে।')
                ->success()
                ->send();
        } elseif ($event === 'match_completed') {
            $this->clearCreaseSelections();
            Notification::make()
                ->title('ম্যাচ সম্পন্ন হয়েছে এবং পয়েন্ট টেবিল ও NRR আপডেট হয়েছে!')
                ->success()
                ->send();
        }
    }

    private function clearCreaseSelections(): void
    {
        $this->batsman_id = null;
        $this->non_striker_id = null;
        $this->bowler_id = null;
    }

    private function resetBallInput(): void
    {
        $this->batsman_runs = 0;
        $this->extra_type = '';
    }

    protected function getViewData(): array
    {
        $battingPlayers = $this->battingTeam ? $this->battingTeam->players : collect();
        $bowlingPlayers = $this->bowlingTeam ? $this->bowlingTeam->players : collect();

        $outPlayerIds = BallByBall::query()
            ->where('fixture_id', $this->fixtureId)
            ->where('innings_number', $this->innings_number)
            ->where('is_wicket', true)
            ->pluck('dismissed_player_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->toArray();

        $availableBatsmen = $battingPlayers->whereNotIn('id', $outPlayerIds);

        $teamOneStats = MatchPlayerStat::query()
            ->with('player')
            ->where('fixture_id', $this->fixtureId)
            ->where('team_id', $this->fixture->team_one_id)
            ->get();

        $teamTwoStats = MatchPlayerStat::query()
            ->with('player')
            ->where('fixture_id', $this->fixtureId)
            ->where('team_id', $this->fixture->team_two_id)
            ->get();

        $teamOneBowlers = $teamTwoStats->filter(
            fn ($stat) => $stat->balls_bowled > 0 || $stat->runs_conceded > 0 || $stat->wickets_taken > 0
        );

        $teamTwoBowlers = $teamOneStats->filter(
            fn ($stat) => $stat->balls_bowled > 0 || $stat->runs_conceded > 0 || $stat->wickets_taken > 0
        );

        $recentBalls = BallByBall::query()
            ->where('fixture_id', $this->fixtureId)
            ->where('innings_number', $this->innings_number)
            ->with(['batsman', 'bowler', 'dismissedPlayer', 'assistedBy'])
            ->orderByDesc('id')
            ->take(18)
            ->get();

        $allMatchPlayers = $this->fixture->teamOne->players
            ->merge($this->fixture->teamTwo->players)
            ->sortBy('name')
            ->values();

        return [
            'battingPlayers' => $battingPlayers,
            'bowlingPlayers' => $bowlingPlayers,
            'availableBatsmen' => $availableBatsmen,
            'teamOneStats' => $teamOneStats,
            'teamTwoStats' => $teamTwoStats,
            'teamOneBowlers' => $teamOneBowlers,
            'teamTwoBowlers' => $teamTwoBowlers,
            'recentBalls' => $recentBalls,
            'allMatchPlayers' => $allMatchPlayers,
            'totalBallsCount' => BallByBall::where('fixture_id', $this->fixtureId)->count(),
        ];
    }
}
