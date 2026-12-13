<div class="bg-[var(--utility-bg)] text-[#F1E6E0] text-[11px] sm:text-xs py-2 px-3 sm:px-4 border-b border-white/10 transition-colors duration-200 overflow-hidden">
    <div class="max-w-7xl mx-auto flex flex-wrap justify-between items-center gap-2 sm:gap-3">
        @php
            $contactPhone = \App\Models\Setting::getPrimaryPhone();
            $contactPhoneClean = preg_replace('/[^0-9+]/', '', $contactPhone);
            $contactEmail = \App\Models\Setting::get('contact_email', 'info@dzuelsfoundation.org');
            $contactAddress = \App\Models\Setting::get('contact_address', 'Ijero-Ekiti, Ekiti State, Nigeria');
        @endphp
        <!-- Contact & Location Info -->
        <div class="flex flex-wrap items-center gap-2.5 sm:gap-6">
            <a href="tel:{{ $contactPhoneClean }}" class="inline-flex items-center gap-1.5 opacity-90 hover:opacity-100 hover:text-[var(--accent-cream)] transition-colors shrink-0">
                <svg class="w-3.5 h-3.5 text-[var(--accent-cream)]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                </svg>
                <span>{{ $contactPhone }}</span>
            </a>
            <a href="mailto:{{ $contactEmail }}" class="inline-flex items-center gap-1.5 opacity-90 hover:opacity-100 hover:text-[var(--accent-cream)] transition-colors truncate max-w-[200px] sm:max-w-none">
                <svg class="w-3.5 h-3.5 text-[var(--accent-cream)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
                <span class="truncate">{{ $contactEmail }}</span>
            </a>
            <span class="hidden md:inline-flex items-center gap-1.5 text-white/70">
                <svg class="w-3.5 h-3.5 text-[var(--accent-cream)]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span class="truncate max-w-[260px]">{{ $contactAddress }}</span>
            </span>
        </div>

        <!-- Social Icons & Registration Badge -->
        @php
            $regNumber = trim((string) \App\Models\Setting::get('registration_number', ''));
            $socialLinks = [
                [
                    'label' => 'Dzuels LinkedIn',
                    'url' => trim((string) \App\Models\Setting::get('social_linkedin', '')),
                    'path' => 'M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z',
                ],
                [
                    'label' => 'Dzuels Facebook',
                    'url' => trim((string) \App\Models\Setting::get('social_facebook', '')),
                    'path' => 'M22.675 0h-21.35c-.732 0-1.325.593-1.325 1.325v21.351c0 .731.593 1.324 1.325 1.324h11.495v-9.294h-3.128v-3.622h3.128v-2.671c0-3.1 1.893-4.788 4.659-4.788 1.325 0 2.463.099 2.795.143v3.24l-1.918.001c-1.504 0-1.795.715-1.795 1.763v2.313h3.587l-.467 3.622h-3.12v9.293h6.116c.73 0 1.323-.593 1.323-1.325v-21.35c0-.732-.593-1.325-1.325-1.325z',
                ],
                [
                    'label' => 'Dzuels X',
                    'url' => trim((string) \App\Models\Setting::get('social_twitter', '')),
                    'path' => 'M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z',
                ],
                [
                    'label' => 'Dzuels Instagram',
                    'url' => trim((string) \App\Models\Setting::get('social_instagram', '')),
                    'path' => 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z',
                ],
            ];
        @endphp
        <div class="flex items-center gap-4">
            <span class="hidden lg:inline-block text-[11px] uppercase tracking-wider text-[var(--accent-cream)] font-medium">
                {{ $regNumber !== '' ? 'Registered Charity (' . $regNumber . ')' : 'CAC Registered Charity' }}
            </span>
            <div class="flex items-center gap-3">
                @foreach ($socialLinks as $social)
                    @if (str_starts_with($social['url'], 'http://') || str_starts_with($social['url'], 'https://'))
                        <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social['label'] }}" class="text-white/80 hover:text-[var(--accent-cream)] transition-colors">
                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="{{ $social['path'] }}"/>
                            </svg>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>
