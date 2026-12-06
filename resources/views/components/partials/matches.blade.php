@props([
    'fixtures' => collect(),
    'tournament' => null,
])

<div class="seam seam-maroon"></div>

<!-- ============ MATCH DETAILS (LIVE & RECENT) ============ -->
<section id="matchesPreview" class="max-w-7xl mx-auto px-4 sm:px-6 py-16">
    <div class="text-center mb-10">
        <p class="text-maroon font-semibold tracking-widest text-xs">ম্যাচ সেন্টার</p>
        <h2 class="font-display font-700 text-3xl sm:text-4xl mt-1">
            লাইভ ও সাম্প্রতিক ম্যাচ{{ $tournament ? ' — ' . $tournament->name : '' }}
        </h2>
        <p class="text-ink/50 text-sm mt-2">যেকোনো ম্যাচে ক্লিক করলে লাইভ স্কোরবোর্ড ও সম্পূর্ণ স্কোরকার্ড দেখা যাবে</p>
    </div>

    <div id="matchesPreviewGrid" class="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse ($fixtures as $fixture)
            @php
                $stageLabel = match ($fixture->match_type) {
                    'quarter_final' => 'কোয়ার্টার ফাইনাল',
                    'semi_final' => 'সেমি-ফাইনাল',
                    'final' => 'ফাইনাল',
                    default => 'লীগ পর্ব',
                };
            @endphp
            <a href="{{ route('matches.show', $fixture) }}"
                class="block bg-cream rounded-2xl p-5 border {{ $fixture->status === 'live' ? 'border-red-500 shadow-md' : 'border-ink/10 shadow-sm' }} hover:-translate-y-1 hover:border-gold transition">
                <div class="flex items-center justify-between gap-2 mb-3 text-xs">
                    <span class="font-semibold text-pitch">
                        {{ $stageLabel }}{{ $fixture->match_number ? ' · ম্যাচ #' . $fixture->match_number : '' }}
                    </span>

                    @if ($fixture->status === 'live')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-600 text-white font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-white pulse-dot"></span> LIVE
                        </span>
                    @elseif ($fixture->status === 'completed')
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold">সমাপ্ত</span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-semibold">আসন্ন</span>
                    @endif
                </div>

                <div class="space-y-2.5 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-ink truncate">{{ $fixture->teamOne->name ?? 'TBD' }}</span>
                        <span class="font-display font-700 text-pitch whitespace-nowrap">
                            {{ $fixture->team_one_score ?? '—' }}
                            @if ($fixture->team_one_overs)
                                <span class="text-xs text-ink/50 font-normal">({{ $fixture->team_one_overs }})</span>
                            @endif
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-ink truncate">{{ $fixture->teamTwo->name ?? 'TBD' }}</span>
                        <span class="font-display font-700 text-pitch whitespace-nowrap">
                            {{ $fixture->team_two_score ?? '—' }}
                            @if ($fixture->team_two_overs)
                                <span class="text-xs text-ink/50 font-normal">({{ $fixture->team_two_overs }})</span>
                            @endif
                        </span>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-ink/10 flex items-center justify-between gap-2 text-xs">
                    <span class="text-ink/70 truncate">
                        @if ($fixture->status === 'completed')
                            {{ $fixture->result_description ?: ($fixture->winner?->name ? $fixture->winner->name . ' জয়ী' : 'সমাপ্ত') }}
                        @elseif ($fixture->status === 'live')
                            ইনিংস {{ $fixture->current_innings ?? 1 }} চলমান{{ $fixture->target_runs ? ' · টার্গেট ' . $fixture->target_runs : '' }}
                        @else
                            {{ $fixture->total_overs ?? 20 }} ওভার ম্যাচ
                        @endif
                    </span>
                    <span class="text-maroon font-semibold shrink-0">স্কোরকার্ড →</span>
                </div>
            </a>
        @empty
            <div class="col-span-full bg-cream rounded-2xl p-8 border border-ink/10 text-center text-ink/60 text-sm">
                এখনো কোনো ম্যাচ ফিক্সচার যুক্ত করা হয়নি।
            </div>
        @endforelse
    </div>

    <div class="text-center mt-8">
        <a href="{{ route('tournament.fixture', $tournament ? ['tournament' => $tournament->id] : []) }}"
            class="inline-block px-6 py-2.5 rounded-full bg-maroon text-cream font-semibold hover:bg-maroon/90 transition">
            সব ম্যাচ ও ফিক্সচার দেখুন →
        </a>
    </div>
</section>
