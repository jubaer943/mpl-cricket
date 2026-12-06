<x-layouts.master>

    <div id="page-players" class="page bg-creamdark min-h-screen py-10">

        <div class="max-w-7xl mx-auto px-4 sm:px-6">

            <!-- Back -->
            <a href="{{ route('home') }}" class="inline-block text-sm text-pitch font-semibold hover:underline mb-4">
                ← হোমে ফিরুন
            </a>


            <!-- Page Header -->
            <div class="mb-8">

                <p class="text-maroon font-semibold tracking-widest text-xs">
                    PLAYERS
                </p>

                <h2 class="font-display font-700 text-3xl sm:text-4xl mt-1">
                    সম্পূর্ণ খেলোয়াড় তালিকা
                </h2>

            </div>


            <!-- Filters -->
            <div class="flex flex-wrap gap-3 mb-6">

                @if (isset($tournaments) && $tournaments->count() > 0)
                    <form method="GET" action="{{ route('player.performance') }}" class="flex items-center">
                        <select name="tournament" onchange="this.form.submit()"
                            class="rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm font-medium">
                            <option value="">সব টুর্নামেন্ট</option>
                            @foreach ($tournaments as $tournament)
                                <option value="{{ $tournament->id }}" {{ (int) ($selectedTournamentId ?? 0) === (int) $tournament->id ? 'selected' : '' }}>
                                    {{ $tournament->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <!-- Search -->
                <input id="playerSearch" type="text" placeholder="নাম দিয়ে খুঁজুন..."
                    class="flex-1 min-w-[200px] rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">


                <!-- Team -->
                <select id="playerTeamFilter"
                    class="rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">

                    <option value="">
                        All Teams
                    </option>

                </select>


                <!-- Role -->
                <select id="playerRoleFilter"
                    class="rounded-xl border border-ink/15 px-4 py-2.5 bg-white focus:border-gold outline-none text-sm">

                    <option value="">
                        All Roles
                    </option>

                    <option value="wicket_keeper">
                        Wicketkeeper Batsman
                    </option>

                    <option value="batsman">
                        Batsman
                    </option>

                    <option value="bowler">
                        Bowler
                    </option>

                    <option value="all_rounder">
                        All-rounder
                    </option>

                </select>

            </div>


            <!-- Count -->
            <p id="playerCountLabel" class="text-ink/50 text-sm mb-3"></p>


            <x-partials.players.performance-table />

        </div>

    </div>

    <script>
        window.playersData = @json($topPerformers);
    </script>

    <script src="{{ asset('js/players/performance-table.js') }}"></script>
</x-layouts.master>