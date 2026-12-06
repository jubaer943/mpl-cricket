<x-layouts.master>

    <div id="page-home" class="page">
        <x-partials.hero :playerTotal="$playerTotal" :teamTotal="$teams->count()" :matchTotal="$matchTotal" />
        <x-partials.gallery />
        <x-partials.registration-promt />
        <x-partials.team :teams="$teams" />
        <x-partials.top-performer />
        <x-partials.matches :fixtures="$featuredFixtures" :tournament="$activeTournament" />
        <x-partials.point-table :standings="$standings" :tournament="$activeTournament" />
        <x-partials.tournament :tournaments="$tournaments" />
        {{-- <x-partials.fixture /> --}}
        {{-- <x-partials.committee /> --}}
    </div>
    <script>
        window.playersData = @json($playerData['topPerformers'] ?? []);
    </script>
    <script src="{{ asset('js/players/performance-table.js') }}"></script>
</x-layouts.master>
