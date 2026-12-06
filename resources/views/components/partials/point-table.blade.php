@props([
    'standings' => collect(),
    'tournament' => null,
    'showDivider' => true,
])

@if ($showDivider)
    <div class="seam seam-maroon"></div>
@endif

<!-- ============ POINTS TABLE ============ -->
<section id="points" class="max-w-6xl mx-auto px-4 sm:px-6 py-16">
    <div class="text-center mb-10">
        <p class="text-maroon font-semibold tracking-widest text-xs">স্ট্যান্ডিং</p>
        <h2 class="font-display font-700 text-3xl sm:text-4xl mt-1">
            পয়েন্ট টেবিল{{ $tournament ? ' — ' . $tournament->name : '' }}
        </h2>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink/10 shadow-sm">
        <table class="min-w-full text-sm bg-cream">
            <thead class="bg-pitchdark text-cream">
                <tr>
                    <th class="px-4 py-3 text-left font-display font-600">অবস্থান</th>
                    <th class="px-4 py-3 text-left font-display font-600">দল</th>
                    <th class="px-4 py-3 text-center font-display font-600">ম্যাচ</th>
                    <th class="px-4 py-3 text-center font-display font-600">জয়</th>
                    <th class="px-4 py-3 text-center font-display font-600">পরাজয়</th>
                    <th class="px-4 py-3 text-center font-display font-600">টাই / ফ.ন.</th>
                    <th class="px-4 py-3 text-center font-display font-600">পয়েন্ট</th>
                    <th class="px-4 py-3 text-center font-display font-600">নেট রান রেট (NRR)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink/10">
                @forelse ($standings as $index => $row)
                    @php
                        $pos = $index + 1;
                        $isTopFour = $pos <= 4;
                        $nrrValue = (float) ($row->run_rate ?? 0);
                        $nrrFormatted = ($nrrValue > 0 ? '+' : '') . number_format($nrrValue, 3);
                        $tieNr = (int) ($row->tied ?? 0) + (int) ($row->no_result ?? 0);
                    @endphp
                    <tr class="{{ $isTopFour ? 'border-l-4 border-gold bg-goldlight/15' : '' }} hover:bg-goldlight/25 transition">
                        <td class="px-4 py-3 font-semibold {{ $isTopFour ? 'text-ink' : 'text-ink/60' }}">
                            {{ $pos }}
                        </td>
                        <td class="px-4 py-3 font-semibold text-ink whitespace-nowrap">
                            <div class="flex items-center gap-2.5">
                                @if ($row->team && $row->team->logo)
                                    <img src="{{ asset('storage/' . $row->team->logo) }}" alt="{{ $row->team->name }}"
                                        class="w-7 h-7 rounded-full object-cover border border-ink/15 shrink-0">
                                @endif
                                <span>{{ $row->team->name ?? 'Team #' . $row->team_id }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center">{{ (int) ($row->matches_played ?? 0) }}</td>
                        <td class="px-4 py-3 text-center text-emerald-700 font-semibold">{{ (int) ($row->won ?? 0) }}</td>
                        <td class="px-4 py-3 text-center text-maroon">{{ (int) ($row->lost ?? 0) }}</td>
                        <td class="px-4 py-3 text-center text-ink/70">{{ $tieNr }}</td>
                        <td class="px-4 py-3 text-center font-bold text-pitch">{{ (int) ($row->points ?? 0) }}</td>
                        <td class="px-4 py-3 text-center font-mono font-semibold {{ $nrrValue >= 0 ? 'text-emerald-700' : 'text-red-600' }}">
                            {{ $nrrFormatted }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-ink/60">
                            এই টুর্নামেন্টের পয়েন্ট টেবিলের তথ্য এখনো যুক্ত হয়নি।
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-sm text-ink/50 mt-3">🟡 সোনালী চিহ্নিত শীর্ষ ৪টি দল সেমিফাইনালে উত্তীর্ণ হওয়ার যোগ্যতা অর্জন করে।</p>
</section>
