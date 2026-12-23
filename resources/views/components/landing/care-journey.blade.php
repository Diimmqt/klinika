@props([
    'journeySteps' => [],
])

<section id="alur-layanan" class="bg-[#103D40] text-white py-16 sm:py-20 lg:py-24 scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        {{-- Section Header (exact Figma 351:7 deep-teal split) --}}
        <div data-reveal class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-8 items-end">
            <div class="lg:col-span-6">
                <p class="text-xs font-semibold tracking-[0.08em] uppercase text-[#9FD4CD]">
                    Alur Pelayanan
                </p>
                <h2 class="mt-3 text-3xl sm:text-[38px] lg:text-[40px] font-semibold text-white leading-[1.2] tracking-[-0.02em]">
                    Terhubung di setiap<br>tahap pelayanan.
                </h2>
            </div>
            <div class="lg:col-span-6 lg:pb-1">
                <p class="text-sm sm:text-base text-[#C0D8D7] leading-[1.6] max-w-xl lg:ml-auto">
                    Bukan sekadar kumpulan modul terpisah. KLINIKA menjaga alur kunjungan pasien tetap menyambung dari pendaftaran hingga penyelesaian tagihan.
                </p>
            </div>
        </div>

        {{-- 5-Stage Connected Care Timeline --}}
        <div data-journey-track class="relative mt-14">
            {{-- Horizontal connecting rail on desktop --}}
            <div class="hidden lg:block absolute top-[43px] left-10 right-10 h-[2px] bg-[#3E6566]/60 rounded-full overflow-hidden" aria-hidden="true">
                <div class="journey-rail-fill h-full w-full bg-[#9FD4CD]"></div>
            </div>

            <ol class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-5 lg:gap-4 relative">
                @foreach ($journeySteps as $item)
                    <li data-reveal
                        style="--reveal-delay: {{ $loop->index * 80 }}ms"
                        class="klinika-card-lift group relative flex lg:flex-col items-start gap-4 lg:gap-0 rounded-2xl bg-white/[0.04] hover:bg-white/[0.08] border border-[#3E6566]/70 hover:border-[#9FD4CD]/55 p-5">
                        {{-- Mobile vertical rail --}}
                        @if (! $loop->last)
                            <span class="sm:hidden absolute left-[42px] top-[66px] bottom-[-20px] w-px bg-[#3E6566]" aria-hidden="true"></span>
                        @endif

                        <div class="relative z-10 w-[46px] h-[46px] rounded-full bg-[#C8E8E1] group-hover:bg-white text-[#103D40] font-semibold text-base flex items-center justify-center shrink-0 ring-4 ring-[#103D40] transition-colors duration-200">
                            {{ $item['step'] }}
                        </div>

                        <div class="lg:mt-6 flex-1 flex flex-col justify-between">
                            <div>
                                <span class="inline-block text-[11px] font-semibold tracking-wide uppercase text-[#9FD4CD]">
                                    {{ $item['role'] }}
                                </span>
                                <h3 class="mt-1.5 text-lg sm:text-[18px] font-semibold text-white leading-snug">
                                    {{ $item['title'] }}
                                </h3>
                                <p class="mt-2 text-sm text-[#C0D8D7] leading-[1.6]">
                                    {{ $item['description'] }}
                                </p>
                            </div>
                            @if (! empty($item['output']))
                                <div class="mt-4 pt-3 border-t border-[#3E6566]/60">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-[#164E52] text-[#C8E8E1] text-[11px] font-medium">
                                        {{ $item['output'] }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</section>
