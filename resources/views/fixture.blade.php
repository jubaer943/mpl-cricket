<x-layouts.master>
    <div id="page-tournament" class="page bg-creamdark min-h-screen py-10">
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            <a href="{{ route('home') }}" class="inline-block text-sm text-pitch font-semibold hover:underline mb-4">
                ← হোমে ফিরুন
            </a>

            @if ($tournaments->count() > 1)
                <div class="flex flex-wrap gap-2 mb-6">
                    @foreach ($tournaments as $item)
                        <a href="{{ route('tournament.fixture', ['tournament' => $item->id]) }}"
                            class="px-4 py-1.5 rounded-full text-xs font-semibold border transition {{ $selectedTournament && $selectedTournament->id === $item->id ? 'bg-pitchdark text-gold border-gold' : 'bg-cream text-ink border-ink/15 hover:border-gold' }}">
                            {{ $item->name }}
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($selectedTournament)
                <!-- হেডার -->
                <div id="tournamentHeader" class="mb-8">
                    <span class="inline-block text-xs font-semibold text-maroon bg-maroon/10 px-2.5 py-0.5 rounded-full mb-3 capitalize">
                        {{ $selectedTournament->status }}
                    </span>
                    <h2 class="font-display font-800 text-3xl sm:text-4xl">{{ $selectedTournament->name }}</h2>
                    <p class="text-ink/60 mt-2">
                        {{ $selectedTournament->teams_count }}টি দল · মোট {{ $selectedTournament->total_matches }}টি ম্যাচ · সম্পন্ন {{ $selectedTournament->completed_matches }}টি
                    </p>
                    <p class="text-ink/60">
                        চ্যাম্পিয়ন:
                        <span class="font-semibold text-maroon">{{ $selectedTournament->champion?->name ?? 'নির্ধারিত হয়নি' }}</span>
                        @if ($selectedTournament->runnerUp)
                            · রানার-আপ: <span class="font-semibold text-ink">{{ $selectedTournament->runnerUp->name }}</span>
                        @endif
                    </p>
                </div>

                @php
                    $stages = [
                        'group' => ['title' => 'লীগ পর্ব (Group Stage)', 'highlight' => false],
                        'quarter_final' => ['title' => 'কোয়ার্টার ফাইনাল', 'highlight' => false],
                        'semi_final' => ['title' => 'সেমিফাইনাল (Semi-Finals)', 'highlight' => false],
                        'final' => ['title' => 'ফাইনাল (Final)', 'highlight' => true],
                    ];
                    $hasAnyFixtures = $groupedFixtures->flatten()->isNotEmpty();
                @endphp

                <div id="tournamentFixturesWrap">
                    @if ($hasAnyFixtures)
                        @foreach ($stages as $stageKey => $stageMeta)
                            @php $stageFixtures = $groupedFixtures->get($stageKey, collect()); @endphp
                            @if ($stageFixtures->isNotEmpty())
                                <div class="mb-8">
                                    <h3 class="font-display font-700 text-lg {{ $stageMeta['highlight'] ? 'text-maroon' : 'text-pitch' }} mb-3">
                                        {{ $stageMeta['title'] }}
                                    </h3>

                                    <div class="{{ $stageMeta['highlight'] ? 'space-y-3' : 'bg-cream rounded-2xl divide-y divide-ink/10 border border-ink/10 overflow-hidden shadow-sm' }}">
                                        @foreach ($stageFixtures as $fixture)
                                            @if ($stageMeta['highlight'])
                                                <a href="{{ route('matches.show', $fixture) }}"
                                                    class="block bg-pitchdark rounded-2xl px-5 py-4 text-cream border border-gold/40 hover:border-gold transition shadow-md">
                                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                                        <span class="text-cream/70 text-xs font-semibold">
                                                            🏆 ফাইনাল{{ $fixture->match_number ? ' · ম্যাচ #' . $fixture->match_number : '' }}
                                                        </span>
                                                        <span class="font-display font-700 text-gold text-base sm:text-lg">
                                                            {{ $fixture->teamOne->name ?? 'TBD' }}
                                                            @if ($fixture->team_one_score)
                                                                ({{ $fixture->team_one_score }})
                                                            @endif
                                                            <span class="text-cream/60 mx-2">বনাম</span>
                                                            {{ $fixture->teamTwo->name ?? 'TBD' }}
                                                            @if ($fixture->team_two_score)
                                                                ({{ $fixture->team_two_score }})
                                                            @endif
                                                        </span>
                                                        <span class="text-xs font-semibold text-goldlight">
                                                            @if ($fixture->status === 'live')
                                                                🔴 LIVE · স্কোরকার্ড →
                                                            @elseif ($fixture->status === 'completed')
                                                                {{ $fixture->result_description ?: ($fixture->winner?->name . ' চ্যাম্পিয়ন') }} →
                                                            @else
                                                                আসন্ন · বিস্তারিত →
                                                            @endif
                                                        </span>
                                                    </div>
                                                </a>
                                            @else
                                                <a href="{{ route('matches.show', $fixture) }}"
                                                    class="flex flex-wrap items-center gap-3 justify-between px-5 py-3.5 text-sm hover:bg-goldlight/20 transition">
                                                    <div class="flex items-center gap-2 min-w-[115px]">
                                                        <span class="text-ink/50 text-xs font-semibold">
                                                            ম্যাচ #{{ $fixture->match_number ?? $fixture->id }}
                                                        </span>
                                                        @if ($fixture->status === 'live')
                                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-600 text-white text-[11px] font-bold">
                                                                <span class="w-1.5 h-1.5 rounded-full bg-white pulse-dot"></span> LIVE
                                                            </span>
                                                        @elseif ($fixture->status === 'completed')
                                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-semibold">সমাপ্ত</span>
                                                        @else
                                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-semibold">আসন্ন</span>
                                                        @endif
                                                    </div>

                                                    <div class="font-semibold text-ink flex-1 min-w-[220px]">
                                                        {{ $fixture->teamOne->name ?? 'TBD' }}
                                                        @if ($fixture->team_one_score)
                                                            <span class="text-pitch">({{ $fixture->team_one_score }})</span>
                                                        @endif
                                                        <span class="text-ink/40 mx-1.5">বনাম</span>
                                                        {{ $fixture->teamTwo->name ?? 'TBD' }}
                                                        @if ($fixture->team_two_score)
                                                            <span class="text-pitch">({{ $fixture->team_two_score }})</span>
                                                        @endif
                                                    </div>

                                                    <div class="text-xs text-right">
                                                        @if ($fixture->status === 'completed')
                                                            <span class="text-emerald-700 font-semibold">
                                                                {{ $fixture->result_description ?: ($fixture->winner?->name ? $fixture->winner->name . ' জয়ী' : 'সমাপ্ত') }}
                                                            </span>
                                                        @elseif ($fixture->status === 'live')
                                                            <span class="text-red-600 font-bold">লাইভ দেখুন →</span>
                                                        @else
                                                            <span class="text-ink/50">{{ $fixture->total_overs ?? 20 }} ওভার →</span>
                                                        @endif
                                                    </div>
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    @else
                        <div class="bg-cream rounded-2xl p-8 border border-ink/10 text-center text-ink/60 mb-8">
                            এই টুর্নামেন্টে এখনো কোনো ফিক্সচার তৈরি করা হয়নি।
                        </div>
                    @endif
                </div>

                <!-- Embedded Live Points Table -->
                <div class="-mx-4 sm:-mx-6">
                    <x-partials.point-table :standings="$standings" :tournament="$selectedTournament" :showDivider="false" />
                </div>
            @else
                <div class="bg-cream rounded-2xl p-10 border border-ink/10 text-center text-ink/60">
                    এখনো কোনো টুর্নামেন্ট তৈরি করা হয়নি।
                </div>
            @endif
        </div>
    </div>
</x-layouts.master>
