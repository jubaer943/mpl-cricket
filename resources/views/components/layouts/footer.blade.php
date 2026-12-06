<footer class="bg-pitchdeep text-cream/80 pt-14 pb-6">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 grid sm:grid-cols-3 gap-8 mb-10">
        <div>
            <div class="flex items-center gap-2.5 mb-3">
                <img src="{{ asset('img/img_6.jpg') }}" alt="একতা যুব সংঘ MPL"
                    class="w-20 h-20 object-contain rounded-full">
                <img src="{{ asset('img/logo.jpg') }}" alt="একতা যুব সংঘ MPL"
                    class="w-20 h-20 object-contain rounded-full">
                {{-- <span class="font-display font-700 text-cream">একতা যুব সংঘ MPL</span> --}}
            </div>
            <p class="text-sm">মজমপুর প্রিমিয়ার ক্রিকেট লীগ — মাঠে ঢুকবে তরুণ প্রাণ, মাদক হবে খানখান।</p>
        </div>
        <div>
            <h4 class="font-display font-600 text-cream mb-3">দ্রুত লিংক</h4>
            <ul class="space-y-2 text-sm">
                <li><a href="{{ route('home') }}#teams" class="hover:text-gold">দলসমূহ</a></li>
                <li><a href="{{ route('player.performance') }}" class="hover:text-gold">খেলোয়াড়
                        তালিকা</a></li>
                <li><a href="{{ route('home') }}#points" class="hover:text-gold">পয়েন্ট টেবিল</a></li>
                <li><a href="{{ route('tournament.fixture') }}" class="hover:text-gold">ফিক্সচার</a></li>
                <li><a href="{{ route('commitee') }}" class="hover:text-gold">একতা যব সংঘ পরিষদ</a></li>
                <li><a href="{{ route('commitee.mpl') }}" class="hover:text-gold">MPL পরিচালনা
                        পষর্দ</a></li>
            </ul>
        </div>
        <div>
            <h4 class="font-display font-600 text-cream mb-3">যোগাযোগ</h4>
            <ul class="space-y-2 text-sm">
                <li>📍 মজমপুর, খুলনা বিভাগ</li>
                <li>✉️ javedomor07@gmail.com</li>
            </ul>
        </div>
    </div>
    <div class="seam seam-gold mx-4 sm:mx-6 mb-6"></div>
    <p class="text-center text-xs text-cream/50">© ২০২৬ একতা যুব সংঘ — মজমপুর প্রিমিয়ার লীগ। সর্বস্বত্ব সংরক্ষিত।</p>
</footer>
