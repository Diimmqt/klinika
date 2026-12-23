@props([
    'teamRoles' => [],
])

<section aria-label="Peran tim klinik" data-role-strip class="bg-[#FAFCFC] border-b border-[#DDE8E8]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
        <div data-reveal class="text-center max-w-2xl mx-auto">
            <p class="text-[11px] sm:text-xs font-semibold tracking-[0.1em] uppercase text-[#087F83]">
                Dirancang untuk seluruh tim klinik
            </p>
            <p class="mt-2 text-sm sm:text-base text-[#627680]">
                Enam peran utama klinik saling terhubung dalam satu alur kerja yang tertata.
            </p>
        </div>

        <div data-role-reveal-group class="role-cards-grid mt-8 sm:mt-10 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5 sm:gap-4 lg:gap-5">
            @foreach ($teamRoles as $role)
                <button type="button"
                        data-role-card
                        data-role-preview-tab="{{ $role['preview_tab'] }}"
                        style="--role-delay: {{ $loop->index * 95 }}ms;"
                        class="role-card-reveal group flex flex-col text-left rounded-2xl bg-white border border-[#DDE8E8] shadow-[0_6px_22px_rgba(16,61,64,0.05)] overflow-hidden cursor-pointer hover:border-[#087F83]/45 hover:shadow-[0_18px_36px_-10px_rgba(16,61,64,0.16)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#087F83] focus-visible:ring-offset-2">
                    <div class="relative aspect-[4/4.4] w-full overflow-hidden bg-[radial-gradient(circle_at_50%_38%,#DFF2EE_0%,#F3F9F8_58%,#FFFFFF_100%)]">
                        <div class="absolute inset-x-6 top-4 h-24 rounded-full bg-[#087F83]/10 blur-xl pointer-events-none"></div>
                        <span class="absolute top-2.5 right-3 text-base font-bold leading-none text-[#087F83]/15 select-none" aria-hidden="true">+</span>
                        <span class="absolute top-2.5 left-2.5 z-10 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold tracking-wide bg-white/85 backdrop-blur-sm border border-[#DDE8E8] text-[#087F83]">
                            {{ $role['badge'] }}
                        </span>

                        <img src="{{ asset($role['image']) }}"
                             alt="Ilustrasi {{ $role['label'] }}"
                             style="object-position: {{ $role['position'] }}"
                             loading="lazy"
                             decoding="async"
                             class="role-card-photo w-full h-full object-cover mix-blend-multiply">

                        <div class="absolute inset-x-0 bottom-0 h-8 bg-gradient-to-t from-white via-white/35 to-transparent pointer-events-none"></div>
                    </div>

                    <div class="flex-1 flex flex-col justify-between px-3.5 pt-2 pb-3.5 bg-white">
                        <div>
                            <p class="text-sm font-bold text-[#182B35] group-hover:text-[#087F83] transition-colors leading-snug">
                                {{ $role['label'] }}
                            </p>
                            <p class="mt-1 text-[11px] leading-relaxed text-[#627680]">
                                {{ $role['summary'] }}
                            </p>
                        </div>
                        <span class="mt-2.5 inline-flex items-center gap-1 text-[11px] font-semibold text-[#087F83] opacity-75 group-hover:opacity-100 group-hover:translate-x-0.5 transition-all duration-200">
                            <span>Lihat simulasi</span>
                            <span aria-hidden="true">&rarr;</span>
                        </span>
                    </div>
                </button>
            @endforeach
        </div>
    </div>
</section>
