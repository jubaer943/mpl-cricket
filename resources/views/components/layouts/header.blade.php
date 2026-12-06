  <!-- ============ HEADER / NAV ============ -->
  <header class="sticky top-0 z-40 bg-pitchdark/95 backdrop-blur border-b border-gold/20">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 flex items-center justify-between h-16">
          <a href="#home" class="flex items-center gap-2.5 shrink-0">
              <span
                  class="w-10 h-10 rounded-full bg-gold flex items-center justify-center text-pitchdark text-xl font-display font-800">🤝</span>
              <span class="leading-tight">
                  <span class="block font-display font-700 text-cream text-lg -mb-1">একতা যুব সংঘ</span>
                  <span class="block font-display font-800 text-gold text-sm tracking-widest">MPL</span>
              </span>
          </a>

          <nav class="hidden lg:flex items-center gap-5 text-cream/90 text-[15px] font-medium">
              <a href="{{ route('home') }}" class="hover:text-gold transition">হোম</a>
              <a href="{{ route('home') }}#teams" class="hover:text-gold transition">দলসমূহ</a>
              <a href="{{ route('register.player') }}" class="hover:text-gold transition">খেলোয়াড় তালিকা</a>
              <a href="{{ route('auction.live') }}" class="hover:text-gold transition text-gold font-semibold">লাইভ নিলাম</a>
              <a href="{{ route('home') }}#points" class="hover:text-gold transition">পয়েন্ট টেবিল</a>
              <a href="{{ route('tournament.fixture') }}" class="hover:text-gold transition">ফিক্সচার</a>
              <a href="{{ route('commitee') }}" class="hover:text-gold transition">একতা যব সংঘ পরিষদ
              </a>
              <a href="{{ route('commitee.mpl') }}" class="hover:text-gold transition">MPL পরিচালনা পষর্দ</a>
          </nav>

          <div class="hidden lg:flex items-center gap-3">
              <a href="{{ route('team.register') }}"
                  class="px-4 py-2 rounded-full text-sm font-semibold bg-transparent border border-gold text-gold hover:bg-gold hover:text-pitchdark transition">দল
                  নিবন্ধন</a>
              <a href="{{ route('player.register') }}"
                  class="px-4 py-2 rounded-full text-sm font-semibold bg-gold text-pitchdark hover:bg-goldlight transition">খেলোয়াড়
                  নিবন্ধন</a>
          </div>

          <button id="menuBtn" onclick="toggleMenu()" class="lg:hidden text-cream text-2xl"
              aria-label="মেনু খুলুন">☰</button>
      </div>

      <!-- mobile menu -->
      <div id="mobileMenu" class="hidden lg:hidden bg-pitchdark border-t border-gold/20 px-4 pb-4">
          <nav class="flex flex-col gap-3 pt-3 text-cream/90 text-[15px] font-medium">
              <a href="{{ route('home') }}" onclick="toggleMenu()" class="hover:text-gold">হোম</a>
              <a href="{{ route('home') }}#teams" onclick="toggleMenu()" class="hover:text-gold">দলসমূহ</a>
              <a href="{{ route('register.player') }}" onclick="toggleMenu()" class="hover:text-gold">খেলোয়াড় তালিকা</a>
              <a href="{{ route('auction.live') }}" onclick="toggleMenu()" class="hover:text-gold text-gold font-semibold">লাইভ নিলাম</a>
              <a href="{{ route('home') }}#points" onclick="toggleMenu()" class="hover:text-gold">পয়েন্ট টেবিল</a>
              <a href="{{ route('tournament.fixture') }}" onclick="toggleMenu()" class="hover:text-gold">ফিক্সচার</a>
              <a href="{{ route('home') }}#tournaments" onclick="toggleMenu()" class="hover:text-gold">টুর্নামেন্ট</a>
              <a href="{{ route('commitee') }}" onclick="toggleMenu()" class="hover:text-gold">একতা যব সংঘ পরিষদ</a>
              <a href="{{ route('commitee.mpl') }}" onclick="toggleMenu()" class="hover:text-gold">MPL পরিচালনা
                  পষর্দ</a>
              <div class="flex gap-2 pt-2">
                  <a href="{{ route('team.register') }}"
                      class="px-4 py-2 rounded-full text-sm font-semibold bg-transparent border border-gold text-gold hover:bg-gold hover:text-pitchdark transition">দল
                      নিবন্ধন</a>
                  <a href="{{ route('player.register') }}"
                      class="px-4 py-2 rounded-full text-sm font-semibold bg-gold text-pitchdark hover:bg-goldlight transition">খেলোয়াড়
                      নিবন্ধন</a>
              </div>
          </nav>
      </div>
  </header>
