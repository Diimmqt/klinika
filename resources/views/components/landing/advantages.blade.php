@props([
    'advantages' => [],
])

<section id="tentang-kami" class="bg-[#F4F8F8] py-16 sm:py-20 lg:py-24 scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div data-reveal class="max-w-3xl">
            <p class="text-xs font-semibold tracking-[0.08em] uppercase text-[#087F83]">
                Tentang Kami &amp; Keunggulan KLINIKA
            </p>
            <h2 class="mt-3 text-3xl sm:text-[38px] font-semibold text-[#182B35] leading-[1.22] tracking-[-0.02em]">
                Informasi terjaga. Tanggung jawab jelas.
            </h2>
            <p class="mt-3.5 text-sm sm:text-base text-[#627680] leading-[1.6]">
                KLINIKA dibangun untuk membantu operasional multi-klinik berjalan tertib melalui ruang kerja yang rapi, terintegrasi, dan terkendali.
            </p>
        </div>

        <div class="mt-12 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 lg:gap-6">
            @foreach ($advantages as $item)
                <article data-reveal
                         style="--reveal-delay: {{ $loop->index * 65 }}ms"
                         class="klinika-card-lift group bg-white border border-[#DDE8E8] hover:border-[#087F83]/45 hover:shadow-[0_12px_28px_rgba(8,127,131,0.08)] rounded-2xl p-6 flex flex-col">
                    <div class="flex items-center justify-between gap-3">
                        <span class="w-10 h-10 rounded-xl bg-[#E8F5F3] text-[#087F83] group-hover:bg-[#087F83] group-hover:text-white transition-colors duration-200 flex items-center justify-center shrink-0" aria-hidden="true">
                            @switch($item['icon'] ?? 'shield')
                                @case('building')
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/>
                                    </svg>
                                    @break
                                @case('flow')
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/>
                                    </svg>
                                    @break
                                @case('clipboard')
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z"/>
                                    </svg>
                                    @break
                                @default
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                                    </svg>
                            @endswitch
                        </span>
                        <div class="w-10 group-hover:w-14 h-[3px] bg-[#087F83] rounded-full transition-all duration-300" aria-hidden="true"></div>
                    </div>

                    <h3 class="mt-5 text-[18px] font-semibold text-[#182B35] leading-snug">
                        {{ $item['title'] }}
                    </h3>
                    <p class="mt-2.5 text-sm text-[#627680] leading-[1.65]">
                        {{ $item['description'] }}
                    </p>
                </article>
            @endforeach
        </div>

        <p data-reveal class="mt-12 pt-6 border-t border-[#DDE8E8] text-xs text-[#627680]">
            Pengaturan akses, retensi catatan, dan tata kelola operasional tetap mengikuti kebijakan serta tanggung jawab masing-masing klinik.
        </p>
    </div>
</section>
