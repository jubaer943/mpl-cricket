<x-filament-panels::page>
    <div style="font-family: sans-serif; max-width: 1200px; margin: 0 auto;">

        @if ($missingSetupCount > 0)
            <div
                style="background-color: #78350f; border: 1px solid #f59e0b; color: #fef3c7; padding: 12px 18px; border-radius: 12px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: 13px;">
                <span>
                    ⚠️ <strong>{{ $missingSetupCount }} জন</strong> Approved প্লেয়ারের ক্যাটাগরি বা বেস প্রাইস সেট করা হয়নি — তাদের নিলামে দেখানো হবে না।
                </span>
                <a href="{{ \App\Filament\Resources\Players\PlayerResource::getUrl('index') }}"
                    style="background-color: #f59e0b; color: #0f172a; padding: 6px 12px; border-radius: 8px; font-weight: bold; text-decoration: none; white-space: nowrap;">
                    Players ঠিক করুন →
                </a>
            </div>
        @endif

        <!-- ১. ক্যাটাগরি ফিল্টার -->
        <div
            style="background-color: #1e293b; padding: 14px 20px; border-radius: 12px; border: 1px solid #334155; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <label style="color: #f8fafc; font-weight: bold; font-size: 15px;">ক্যাটাগরি নির্বাচন করুন:</label>
            <select wire:model.live="selectedCategoryId"
                style="background-color: #0f172a; color: #fff; padding: 8px 16px; border-radius: 8px; border: 1px solid #475569; outline: none; cursor: pointer;">
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">
                        {{ $category->name }} (বেস: ৳{{ number_format((float) $category->base_price, 0) }} | +৳{{ number_format((float) $category->bid_increment, 0) }})
                    </option>
                @endforeach
            </select>
        </div>

        @if ($currentPlayer)
            <!-- ২. প্লেয়ার নিলাম কার্ড ও টিম সিলেকশন -->
            <div
                style="background-color: #1e293b; padding: 24px; border-radius: 16px; border: 1px solid #334155; margin-bottom: 24px;">

                <div style="display: grid; grid-template-columns: 260px 1fr 340px; gap: 24px; align-items: start;">

                    <!-- ক. প্লেয়ার বায়ো -->
                    <div style="text-align: center; border-right: 1px solid #334155; padding-right: 20px;">
                        <img src="{{ asset('storage/' . $currentPlayer->photo) }}"
                            style="width: 130px; height: 130px; object-fit: cover; border-radius: 12px; border: 3px solid #f59e0b; margin: 0 auto 12px auto; display: block;">

                        <h2 style="color: #fff; font-size: 20px; font-weight: 800; margin-bottom: 4px;">
                            {{ $currentPlayer->name }}
                        </h2>
                        <p style="color: #94a3b8; font-size: 12px; margin-bottom: 10px;">
                            ক্যাটাগরি: {{ $currentPlayer->category->name ?? 'N/A' }} | বেস: ৳{{ number_format($currentPlayer->effectiveBasePrice(), 0) }}
                        </p>

                        <div style="display: flex; justify-content: center; gap: 6px; flex-wrap: wrap;">
                            <span
                                style="background-color: #1e3a8a; color: #93c5fd; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold;">
                                {{ $currentPlayer->formattedRole() }}
                            </span>
                            <span
                                style="background-color: #78350f; color: #fde68a; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold;">
                                {{ $currentPlayer->formattedBattingStyle() }}
                            </span>
                        </div>
                    </div>

                    <!-- খ. বিডিং কন্ট্রোল ও কারেন্ট স্ট্যাটাস -->
                    <div
                        style="display: flex; flex-direction: column; justify-content: space-between; min-height: 300px; border-right: 1px solid #334155; padding-right: 20px; gap: 16px;">
                        <div>
                            <p style="color: #94a3b8; font-size: 12px; font-weight: bold; text-transform: uppercase; margin: 0;">
                                বর্তমান বিড মূল্য
                            </p>
                            <h1 style="color: #10b981; font-size: 40px; font-weight: 900; margin: 2px 0;">
                                ৳ {{ number_format((float) $currentBidPrice, 0) }}
                            </h1>
                            <p style="color: #cbd5e1; font-size: 12px; margin: 0;">
                                প্রতি বিডে বাড়বে: <strong>+৳ {{ number_format((float) ($currentPlayer->category->bid_increment ?? 100), 0) }}</strong>
                                @if (! $lastAuctionState)
                                    · পরবর্তী বিড: <strong style="color: #fbbf24;">৳ {{ number_format($nextBidAmount, 0) }}</strong>
                                @endif
                            </p>
                        </div>

                        <!-- কারেন্ট বিডার বা SOLD/UNSOLD বড় ব্যানার -->
                        <div>
                            @if ($lastAuctionState === 'sold')
                                <div
                                    style="background-color: #064e3b; border: 2px solid #10b981; padding: 14px; border-radius: 12px; text-align: center;">
                                    <span style="color: #6ee7b7; font-size: 11px; font-weight: 900; letter-spacing: 1px;">✓ SOLD TO</span>
                                    <h3 style="color: #ffffff; font-size: 20px; font-weight: 900; margin: 2px 0;">
                                        {{ $leadingTeam->name ?? '' }}
                                    </h3>
                                    <p style="color: #a7f3d0; font-size: 12px; margin: 0;">
                                        মূল্য: ৳{{ number_format((float) $currentBidPrice, 0) }}
                                    </p>
                                </div>
                            @elseif ($lastAuctionState === 'unsold')
                                <div
                                    style="background-color: #7f1d1d; border: 2px solid #ef4444; padding: 16px; border-radius: 12px; text-align: center;">
                                    <h3 style="color: #fca5a5; font-size: 20px; font-weight: 900; margin: 0;">
                                        ✕ UNSOLD (বিক্রি হয়নি)
                                    </h3>
                                </div>
                            @else
                                <div
                                    style="background-color: #0f172a; padding: 12px; border-radius: 10px; border: 1px solid #334155;">
                                    <p style="color: #94a3b8; font-size: 11px; margin-bottom: 4px;">সর্বশেষ বিড করেছেন:</p>
                                    @if ($leadingTeam)
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                @if ($leadingTeam->logo)
                                                    <img src="{{ asset('storage/' . $leadingTeam->logo) }}"
                                                        style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover;">
                                                @endif
                                                <h4 style="color: #38bdf8; font-size: 16px; font-weight: bold; margin: 0;">
                                                    {{ $leadingTeam->name }}
                                                </h4>
                                            </div>
                                            @if ($leadingTeam->hasBudgetLimit())
                                                <span style="color: #94a3b8; font-size: 11px;">
                                                    বাকি: ৳{{ number_format($leadingTeam->remainingBudget(), 0) }}
                                                </span>
                                            @endif
                                        </div>
                                    @else
                                        <p style="color: #f59e0b; font-size: 13px; font-weight: bold; margin: 0;">
                                            ডানপাশ থেকে টিমে ক্লিক করে বিড শুরু করুন
                                        </p>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <!-- Action Buttons -->
                        <div>
                            @if (! $lastAuctionState)
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                    <button wire:click="sellPlayer" type="button"
                                        style="background-color: #2563eb; color: #ffffff; font-weight: bold; font-size: 14px; padding: 12px; border-radius: 8px; border: none; cursor: pointer;">
                                        ✓ SOLD
                                    </button>

                                    <button wire:click="markUnsold" type="button"
                                        style="background-color: #dc2626; color: #ffffff; font-weight: bold; font-size: 14px; padding: 12px; border-radius: 8px; border: none; cursor: pointer;">
                                        ✕ UNSOLD
                                    </button>
                                </div>

                                @if ($biddingTeamId)
                                    <button wire:click="resetCurrentBid" type="button"
                                        style="width: 100%; margin-top: 8px; background-color: #334155; color: #e2e8f0; font-weight: bold; font-size: 12px; padding: 8px; border-radius: 8px; border: 1px solid #475569; cursor: pointer;">
                                        ↺ বর্তমান বিড রিসেট করুন
                                    </button>
                                @endif
                            @else
                                <button wire:click="loadNextPlayer" type="button"
                                    style="width: 100%; background-color: #059669; color: #ffffff; font-weight: bold; font-size: 15px; padding: 12px; border-radius: 8px; border: none; cursor: pointer;">
                                    পরবর্তী প্লেয়ারে যান →
                                </button>
                            @endif
                        </div>
                    </div>

                    <!-- গ. টিম সিলেক্টর ও বাজেট (ডানপাশে) -->
                    <div>
                        <h4 style="color: #f8fafc; font-size: 13px; font-weight: bold; margin-bottom: 10px;">
                            অংশগ্রহণকারী দলসমূহ ও বাজেট:
                        </h4>

                        <div
                            style="display: flex; flex-direction: column; gap: 8px; max-height: 360px; overflow-y: auto; padding-right: 4px;">
                            @foreach ($teams as $team)
                                @php
                                    $isLeading = (int) $biddingTeamId === (int) $team->id;
                                    $isFull = ! $team->hasSquadSpace();
                                    $canAfford = $team->canAffordBid($nextBidAmount);
                                    $isDisabled = $lastAuctionState || $isFull || ! $canAfford || $isLeading;
                                @endphp
                                <div @if (! $isDisabled) wire:click="placeBid({{ $team->id }})" @endif
                                    style="background-color: {{ $isLeading ? '#1e3a8a' : '#0f172a' }};
                                           border: 2px solid {{ $isLeading ? '#3b82f6' : ((! $canAfford || $isFull) ? '#475569' : '#334155') }};
                                           opacity: {{ ($isFull || ! $canAfford) && ! $isLeading ? '0.55' : '1' }};
                                           padding: 9px 12px; border-radius: 8px; cursor: {{ $isDisabled ? 'not-allowed' : 'pointer' }};">

                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                        <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                                            @if ($team->logo)
                                                <img src="{{ asset('storage/' . $team->logo) }}"
                                                    style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">
                                            @else
                                                <div
                                                    style="width: 28px; height: 28px; background-color: #334155; color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: bold; flex-shrink: 0;">
                                                    {{ mb_substr($team->name, 0, 2) }}
                                                </div>
                                            @endif
                                            <span style="color: #fff; font-size: 12px; font-weight: bold; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                                {{ $team->name }}
                                            </span>
                                        </div>

                                        <span style="color: {{ $isFull ? '#f87171' : '#94a3b8' }}; font-size: 11px; font-weight: bold; white-space: nowrap;">
                                            {{ $team->soldPlayersCount() }}/{{ $team->maxPlayers() }}
                                        </span>
                                    </div>

                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-top: 6px; padding-top: 6px; border-top: 1px solid #1e293b; font-size: 11px;">
                                        @if ($team->hasBudgetLimit())
                                            <span style="color: #94a3b8;">
                                                মোট: ৳{{ number_format((float) $team->budget, 0) }} · খরচ: ৳{{ number_format($team->spentBudget(), 0) }}
                                            </span>
                                            <span style="font-weight: bold; color: {{ $canAfford ? '#34d399' : '#f87171' }};">
                                                বাকি: ৳{{ number_format($team->remainingBudget(), 0) }}
                                            </span>
                                        @else
                                            <span style="color: #94a3b8;">
                                                খরচ: ৳{{ number_format($team->spentBudget(), 0) }}
                                            </span>
                                            <span style="color: #fbbf24;">বাজেট সেট নেই</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                </div>

            </div>
        @else
            <div
                style="background-color: #78350f; color: #fef3c7; padding: 24px; border-radius: 12px; text-align: center; font-weight: bold;">
                এই ক্যাটাগরিতে নিলামের জন্য উপযুক্ত (Approved + Category + Base Price) কোনো প্লেয়ার বাকি নেই!
            </div>
        @endif

    </div>
</x-filament-panels::page>
