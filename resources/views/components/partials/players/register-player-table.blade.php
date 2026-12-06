@props([
    'players' => collect(),
    'categories' => collect(),
])

<section class="bg-creamdark min-h-screen py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <a href="{{ route('home') }}" class="inline-block text-sm text-pitch font-semibold hover:underline mb-2">
                    ← হোমে ফিরুন
                </a>
                <p class="text-maroon font-semibold tracking-widest text-xs">APPROVED PLAYERS</p>
                <h2 class="font-display font-700 text-3xl sm:text-4xl mt-1">অনুমোদিত খেলোয়াড় তালিকা</h2>
                <p class="text-ink/60 text-sm mt-1">
                    নিলামের জন্য অনুমোদিত মোট {{ $players->count() }} জন খেলোয়াড়
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <a href="{{ route('auction.live') }}"
                    class="px-5 py-2.5 rounded-full bg-gold text-pitchdark font-bold text-sm hover:bg-goldlight transition">
                    লাইভ নিলাম দেখুন →
                </a>
                <a href="{{ route('player.register') }}"
                    class="px-5 py-2.5 rounded-full bg-pitch text-cream font-semibold text-sm hover:bg-pitchdark transition">
                    নতুন খেলোয়াড় নিবন্ধন
                </a>
            </div>
        </div>

        <!-- Filters -->
        <div class="flex flex-wrap gap-3 mb-5">
            <input id="regPlayerSearch" type="text" placeholder="নাম দিয়ে খুঁজুন..."
                class="flex-1 min-w-[200px] rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">

            <select id="regCategoryFilter"
                class="rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">
                <option value="">সব ক্যাটাগরি</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">
                        {{ $category->name }} (৳{{ number_format((float) $category->base_price, 0) }})
                    </option>
                @endforeach
                <option value="unassigned">ক্যাটাগরি নির্ধারিত নয়</option>
            </select>

            <select id="regAuctionStatusFilter"
                class="rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">
                <option value="">সব নিলাম স্ট্যাটাস</option>
                <option value="available">Available</option>
                <option value="bidding">Bidding</option>
                <option value="sold">Sold</option>
                <option value="unsold">Unsold</option>
            </select>
        </div>

        <p id="regPlayerCount" class="text-ink/60 text-sm mb-3"></p>

        <div class="overflow-x-auto rounded-2xl border border-ink/10 bg-cream shadow-sm">
            <table class="min-w-full text-sm">
                <!-- Table Header -->
                <thead class="bg-pitchdark text-cream">
                    <tr>
                        <th class="w-16 px-4 py-3 text-center font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            #
                        </th>
                        <th class="w-20 px-4 py-3 text-center font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Photo
                        </th>
                        <th class="px-4 py-3 text-left font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Player Name
                        </th>
                        <th class="px-4 py-3 text-left font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Category
                        </th>
                        <th class="px-4 py-3 text-right font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Base Price
                        </th>
                        <th class="px-4 py-3 text-left font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Role
                        </th>
                        <th class="px-4 py-3 text-left font-display font-600 border-r border-cream/10 whitespace-nowrap">
                            Team
                        </th>
                        <th class="w-36 px-4 py-3 text-center font-display font-600 whitespace-nowrap">
                            Auction Status
                        </th>
                    </tr>
                </thead>

                <!-- Table Body -->
                <tbody id="regPlayersBody" class="divide-y divide-ink/10">
                    @forelse ($players as $index => $player)
                        @php
                            $effectiveBase = $player->effectiveBasePrice();
                        @endphp
                        <tr class="reg-player-row hover:bg-ink/5 transition-colors"
                            data-name="{{ strtolower($player->name) }}"
                            data-category="{{ $player->category_id ?? 'unassigned' }}"
                            data-status="{{ $player->auction_status ?? 'available' }}">
                            <td class="px-4 py-3 text-center font-semibold border-r border-ink/10 whitespace-nowrap text-ink">
                                {{ $index + 1 }}
                            </td>

                            <td class="px-4 py-3 text-center border-r border-ink/10 whitespace-nowrap">
                                <img src="{{ asset('storage/' . $player->photo) }}" alt="{{ $player->name }}"
                                    class="w-10 h-10 mx-auto rounded-full object-cover border border-ink/20">
                            </td>

                            <td class="px-4 py-3 text-left font-semibold text-ink border-r border-ink/10 whitespace-nowrap">
                                {{ $player->name }}
                            </td>

                            <td class="px-4 py-3 text-left border-r border-ink/10 whitespace-nowrap">
                                @if ($player->category)
                                    <span class="inline-block px-2.5 py-0.5 text-xs font-semibold rounded-full bg-pitch/10 text-pitch">
                                        {{ $player->category->name }}
                                    </span>
                                @else
                                    <span class="inline-block px-2.5 py-0.5 text-xs font-semibold rounded-full bg-amber-100 text-amber-800">
                                        ক্যাটাগরি নির্ধারিত নয়
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-right font-semibold text-ink/80 border-r border-ink/10 whitespace-nowrap">
                                @if ($effectiveBase > 0)
                                    ৳{{ number_format($effectiveBase, 0) }}
                                @else
                                    <span class="text-xs text-ink/40">নির্ধারিত নয়</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-left text-ink/80 border-r border-ink/10 whitespace-nowrap">
                                {{ $player->formattedRole() }}
                            </td>

                            <td class="px-4 py-3 text-left text-ink/80 border-r border-ink/10 whitespace-nowrap">
                                @if ($player->auction_status === 'sold' && $player->team)
                                    <span class="font-semibold text-pitch">{{ $player->team->name }}</span>
                                    <span class="text-xs text-ink/50 block">৳{{ number_format((float) $player->sold_price, 0) }}</span>
                                @else
                                    <span class="text-ink/40">—</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if ($player->auction_status === 'sold')
                                    <span class="inline-block px-3 py-1 text-xs font-medium bg-emerald-600 text-white rounded-full shadow-sm">
                                        Sold
                                    </span>
                                @elseif ($player->auction_status === 'bidding')
                                    <span class="inline-block px-3 py-1 text-xs font-medium bg-amber-500 text-white rounded-full shadow-sm">
                                        Bidding
                                    </span>
                                @elseif ($player->auction_status === 'unsold')
                                    <span class="inline-block px-3 py-1 text-xs font-medium bg-red-600 text-white rounded-full shadow-sm">
                                        Unsold
                                    </span>
                                @else
                                    <span class="inline-block px-3 py-1 text-xs font-medium bg-zinc-500 text-white rounded-full shadow-sm">
                                        Available
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-ink/60">
                                এখনো কোনো অনুমোদিত খেলোয়াড় পাওয়া যায়নি।
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('regPlayerSearch');
        const categoryFilter = document.getElementById('regCategoryFilter');
        const statusFilter = document.getElementById('regAuctionStatusFilter');
        const countEl = document.getElementById('regPlayerCount');
        const rows = Array.from(document.querySelectorAll('.reg-player-row'));

        function applyFilters() {
            const search = (searchInput?.value || '').trim().toLowerCase();
            const category = categoryFilter?.value || '';
            const status = statusFilter?.value || '';

            let visible = 0;

            rows.forEach((row) => {
                const matchName = !search || (row.dataset.name || '').includes(search);
                const matchCat = !category || row.dataset.category === category;
                const matchStatus = !status || row.dataset.status === status;

                const show = matchName && matchCat && matchStatus;
                row.style.display = show ? '' : 'none';
                if (show) {
                    visible++;
                }
            });

            if (countEl) {
                countEl.textContent = `${visible} জন খেলোয়াড় দেখানো হচ্ছে`;
            }
        }

        searchInput?.addEventListener('input', applyFilters);
        categoryFilter?.addEventListener('change', applyFilters);
        statusFilter?.addEventListener('change', applyFilters);
        applyFilters();
    });
</script>
