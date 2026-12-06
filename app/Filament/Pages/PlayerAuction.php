<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Player;
use App\Models\Team;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class PlayerAuction extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $navigationLabel = 'প্লেয়ার নিলাম (Auction)';
    protected string $view = 'filament.pages.player-auction';

    public $selectedCategoryId = null;
    public $currentPlayer = null;
    public $currentBidPrice = 0;
    public $biddingTeamId = null;
    public $lastAuctionState = null; // sold or unsold state tracking

    public function mount(): void
    {
        $activePlayer = Player::auctionReady()
            ->where('is_auction_active', true)
            ->whereIn('auction_status', ['available', 'bidding'])
            ->first();

        if ($activePlayer && $activePlayer->category_id) {
            $this->selectedCategoryId = $activePlayer->category_id;
            $this->loadNextPlayer();

            return;
        }

        $firstCategory = Category::orderBy('id')->first();
        if ($firstCategory) {
            $this->selectedCategoryId = $firstCategory->id;
            $this->loadNextPlayer();
        }
    }

    public function updatedSelectedCategoryId(): void
    {
        $this->loadNextPlayer();
    }

    public function loadNextPlayer(): void
    {
        $this->biddingTeamId = null;
        $this->lastAuctionState = null;

        if (! $this->selectedCategoryId) {
            $this->currentPlayer = null;
            $this->currentBidPrice = 0;

            return;
        }

        $this->currentPlayer = Player::auctionReady()
            ->with('category')
            ->where('category_id', $this->selectedCategoryId)
            ->where('auction_status', 'bidding')
            ->where('is_auction_active', true)
            ->first();

        if ($this->currentPlayer) {
            $this->biddingTeamId = $this->currentPlayer->team_id;
            $this->currentBidPrice = (float) ($this->currentPlayer->sold_price > 0
                ? $this->currentPlayer->sold_price
                : $this->currentPlayer->effectiveBasePrice());

            return;
        }

        $this->currentPlayer = Player::auctionReady()
            ->with('category')
            ->where('category_id', $this->selectedCategoryId)
            ->where('auction_status', 'available')
            ->orderBy('id')
            ->first();

        if ($this->currentPlayer) {
            $this->currentBidPrice = $this->currentPlayer->effectiveBasePrice();

            Player::where('is_auction_active', true)
                ->where('id', '!=', $this->currentPlayer->id)
                ->update(['is_auction_active' => false]);

            $this->currentPlayer->update(['is_auction_active' => true]);
        } else {
            Player::where('is_auction_active', true)->update(['is_auction_active' => false]);
            $this->currentBidPrice = 0;
        }
    }

    public function getNextBidAmount(): float
    {
        if (! $this->currentPlayer) {
            return 0.0;
        }

        $basePrice = $this->currentPlayer->effectiveBasePrice();
        $increment = (float) ($this->currentPlayer->category?->bid_increment ?? 100);

        if ($this->biddingTeamId && (float) $this->currentPlayer->sold_price > 0) {
            return (float) $this->currentBidPrice + $increment;
        }

        return $basePrice;
    }

    public function placeBid($teamId): void
    {
        if (! $this->currentPlayer || $this->lastAuctionState) {
            return;
        }

        $this->currentPlayer = Player::with('category')->find($this->currentPlayer->id);

        if (! $this->currentPlayer) {
            return;
        }

        $team = Team::query()
            ->withCount('soldPlayers')
            ->withSum('soldPlayers', 'sold_price')
            ->find($teamId);

        if (! $team) {
            return;
        }

        if ((int) $this->biddingTeamId === (int) $team->id) {
            Notification::make()
                ->title("{$team->name} ইতিমধ্যেই সর্বোচ্চ বিডকারী!")
                ->warning()
                ->send();

            return;
        }

        if (! $team->hasSquadSpace()) {
            Notification::make()
                ->title("{$team->name} টিমে {$team->maxPlayers()} জন প্লেয়ার পূর্ণ!")
                ->warning()
                ->send();

            return;
        }

        $nextBid = $this->getNextBidAmount();

        if (! $team->canAffordBid($nextBid)) {
            Notification::make()
                ->title("{$team->name} টিমের পর্যাপ্ত বাজেট নেই!")
                ->body('বাকি বাজেট: ৳' . number_format($team->remainingBudget(), 0) . ' | প্রয়োজন: ৳' . number_format($nextBid, 0))
                ->danger()
                ->send();

            return;
        }

        $this->biddingTeamId = $team->id;
        $this->currentBidPrice = $nextBid;

        $this->currentPlayer->update([
            'team_id' => $this->biddingTeamId,
            'sold_price' => $this->currentBidPrice,
            'auction_status' => 'bidding',
            'is_auction_active' => true,
        ]);
    }

    public function resetCurrentBid(): void
    {
        if (! $this->currentPlayer || $this->lastAuctionState) {
            return;
        }

        $this->currentPlayer = Player::with('category')->find($this->currentPlayer->id);

        if (! $this->currentPlayer) {
            return;
        }

        $basePrice = $this->currentPlayer->effectiveBasePrice();

        $this->currentPlayer->update([
            'team_id' => null,
            'sold_price' => 0,
            'auction_status' => 'available',
            'is_auction_active' => true,
        ]);

        $this->biddingTeamId = null;
        $this->currentBidPrice = $basePrice;

        Notification::make()
            ->title('বর্তমান বিড রিসেট করা হয়েছে।')
            ->info()
            ->send();
    }

    public function sellPlayer(): void
    {
        if (! $this->currentPlayer || ! $this->biddingTeamId || $this->lastAuctionState) {
            Notification::make()->title('বিড করার জন্য কোনো টিম সিলেক্ট করা হয়নি!')->danger()->send();

            return;
        }

        $errorMessage = null;
        $teamName = '';

        DB::transaction(function () use (&$errorMessage, &$teamName): void {
            $player = Player::with('category')->lockForUpdate()->find($this->currentPlayer->id);
            $team = Team::query()
                ->withCount('soldPlayers')
                ->withSum('soldPlayers', 'sold_price')
                ->lockForUpdate()
                ->find($this->biddingTeamId);

            if (! $player || ! $team) {
                $errorMessage = 'প্লেয়ার বা টিম খুঁজে পাওয়া যায়নি!';

                return;
            }

            if (! $team->hasSquadSpace()) {
                $errorMessage = "{$team->name} টিমে {$team->maxPlayers()} জন প্লেয়ার পূর্ণ!";

                return;
            }

            $finalPrice = (float) $this->currentBidPrice;

            if (! $team->canAffordBid($finalPrice)) {
                $errorMessage = "{$team->name} টিমের বাকি বাজেট (৳" . number_format($team->remainingBudget(), 0) . ') এই মূল্যের জন্য যথেষ্ট নয়!';

                return;
            }

            $player->update([
                'team_id' => $team->id,
                'sold_price' => $finalPrice,
                'auction_status' => 'sold',
                'is_auction_active' => true, // স্ক্রিনে স্টেট দেখানোর জন্য active রাখা হয়েছে
            ]);

            $this->currentPlayer = $player;
            $teamName = $team->name;
        });

        if ($errorMessage) {
            Notification::make()->title($errorMessage)->danger()->send();

            return;
        }

        $this->lastAuctionState = 'sold';

        Notification::make()
            ->title("{$this->currentPlayer->name} কে {$teamName} কিনে নিয়েছে (৳" . number_format((float) $this->currentBidPrice, 0) . ')!')
            ->success()
            ->send();
    }

    public function markUnsold(): void
    {
        if (! $this->currentPlayer || $this->lastAuctionState) {
            return;
        }

        $this->currentPlayer->update([
            'team_id' => null,
            'sold_price' => 0,
            'auction_status' => 'unsold',
            'is_auction_active' => true,
        ]);

        $this->biddingTeamId = null;
        $this->lastAuctionState = 'unsold';

        Notification::make()->title("{$this->currentPlayer->name} Unsold ঘোষণা করা হলো")->warning()->send();
    }

    protected function getViewData(): array
    {
        $teams = Team::query()
            ->withCount('soldPlayers')
            ->withSum('soldPlayers', 'sold_price')
            ->orderBy('name')
            ->get();

        return [
            'categories' => Category::orderBy('id')->get(),
            'teams' => $teams,
            'missingSetupCount' => Player::missingAuctionSetup()->count(),
            'nextBidAmount' => $this->getNextBidAmount(),
            'leadingTeam' => $this->biddingTeamId
                ? $teams->firstWhere('id', (int) $this->biddingTeamId)
                : null,
        ];
    }
}
