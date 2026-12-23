@props([
    'satusehatPillars' => [],
])

<section id="satusehat" class="bg-[#F3F9F8] border-y border-[#DDE8E8] py-16 sm:py-20 lg:py-24 scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">
            {{-- Left Column: Real Multi-Clinic SATUSEHAT Capabilities --}}
            <div data-reveal="left" class="lg:col-span-7">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="text-xs font-semibold tracking-[0.08em] uppercase text-[#087F83]">
                        Integrasi SATUSEHAT
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#E1F0ED] border border-[#CAE3DE] text-[#087F83] text-[11px] font-semibold">
                        <span class="klinika-pulse-dot w-1.5 h-1.5 rounded-full bg-[#087F83]" aria-hidden="true"></span>
                        HL7 FHIR R4 &bull; Multi-Klinik
                    </span>
                </div>

                <h2 class="mt-3 text-3xl sm:text-[36px] font-semibold text-[#182B35] leading-[1.2] tracking-[-0.02em]">
                    Sinkronisasi SATUSEHAT mandiri untuk setiap klinik mitra.
                </h2>

                <p class="mt-4 text-sm sm:text-base text-[#627680] leading-[1.65]">
                    Setiap klinik di KLINIKA dapat menghubungkan kredensial OAuth2 SATUSEHAT miliknya secara terpisah melalui panel <strong class="font-semibold text-[#182B35]">Admin Klinik</strong>—baik dalam mode Sandbox, Production, maupun mode lokal mandiri jika belum terhubung ke Kemenkes.
                </p>

                <div class="mt-8 space-y-4">
                    @foreach ($satusehatPillars as $pillar)
                        <div class="klinika-card-lift bg-white border border-[#DDE8E8] hover:border-[#087F83]/45 hover:shadow-[0_10px_24px_rgba(8,127,131,0.08)] rounded-[12px] p-5 flex items-start gap-4">
                            <span class="w-8 h-8 rounded-lg bg-[#E8F5F3] text-[#087F83] font-semibold text-xs flex items-center justify-center shrink-0 mt-0.5">
                                0{{ $loop->iteration }}
                            </span>
                            <div>
                                <h3 class="text-[15px] font-semibold text-[#182B35]">{{ $pillar['title'] }}</h3>
                                <p class="mt-1 text-sm text-[#627680] leading-[1.6]">{{ $pillar['description'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Right Column: Interoperability Flow Card --}}
            <div data-reveal="right" class="lg:col-span-5">
                <div class="bg-white border border-[#CAE3DE] rounded-[16px] p-6 sm:p-7 shadow-[0_12px_34px_rgba(8,127,131,0.07)]">
                    <div class="flex items-center justify-between gap-3 pb-4 border-b border-[#DDE8E8]">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.06em] text-[#087F83]">Alur Interoperabilitas</p>
                            <p class="text-sm font-semibold text-[#182B35] mt-0.5">Sinkronisasi KLINIKA &rarr; SATUSEHAT</p>
                        </div>
                        <span class="w-10 h-10 rounded-xl bg-[#E8F5F3] text-[#087F83] flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/>
                            </svg>
                        </span>
                    </div>

                    <div class="mt-5 space-y-3.5">
                        {{-- Stage 1 --}}
                        <div class="rounded-xl border border-[#CAE3DE] bg-[#E8F5F3]/60 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-[#182B35]">1. Master &amp; Identitas IHS</span>
                                <span class="px-2 py-0.5 rounded bg-white text-[#087F83] text-[10px] font-semibold border border-[#CAE3DE]">Location • Practitioner • Patient</span>
                            </div>
                            <p class="mt-1.5 text-xs text-[#627680] leading-relaxed">
                                Poli dipetakan ke Location ID, tenaga kesehatan ke Practitioner ID, dan pasien dicocokkan IHS Number via NIK atau NIK Ibu.
                            </p>
                        </div>

                        <div class="flex justify-center text-[#087F83]" aria-hidden="true">
                            <svg class="satusehat-flow-line w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5L12 21m0 0l-7.5-7.5M12 21V3"/>
                            </svg>
                        </div>

                        {{-- Stage 2 --}}
                        <div class="rounded-xl border border-[#CAE3DE] bg-[#E8F5F3]/60 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-[#182B35]">2. Pelayanan Klinis &amp; RME</span>
                                <span class="px-2 py-0.5 rounded bg-white text-[#087F83] text-[10px] font-semibold border border-[#CAE3DE]">Encounter • Observation • Condition</span>
                            </div>
                            <p class="mt-1.5 text-xs text-[#627680] leading-relaxed">
                                Kunjungan mengirim Encounter arrived/in-progress, TTV perawat, alergi, diagnosis ICD-10, dan tindakan ICD-9-CM secara berantai.
                            </p>
                        </div>

                        <div class="flex justify-center text-[#087F83]" aria-hidden="true">
                            <svg class="satusehat-flow-line w-4 h-4" style="animation-delay: 0.6s;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5L12 21m0 0l-7.5-7.5M12 21V3"/>
                            </svg>
                        </div>

                        {{-- Stage 3 --}}
                        <div class="rounded-xl border border-[#CAE3DE] bg-[#FAFCFC] p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-[#182B35]">3. Farmasi &amp; Panel Retry Log</span>
                                <span class="px-2 py-0.5 rounded bg-[#E8F5F3] text-[#087F83] text-[10px] font-semibold border border-[#CAE3DE]">Medication • Finished • Retry</span>
                            </div>
                            <p class="mt-1.5 text-xs text-[#627680] leading-relaxed">
                                Penyerahan obat di apotek mengirim MedicationDispense &amp; Encounter finished, lengkap dengan log sinkronisasi dan kirim ulang per kunjungan.
                            </p>
                        </div>
                    </div>

                    <p class="mt-5 pt-4 border-t border-[#DDE8E8] text-[11px] text-[#627680] leading-relaxed">
                        Setiap token OAuth2 dan log pengiriman terisolasi per klinik sehingga kredensial antar-fasyankes tidak pernah bercampur.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>
