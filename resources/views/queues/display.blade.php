<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Display Antrean TV — {{ $selectedPoli ? $selectedPoli->name . ' • ' : '' }}{{ $clinicInfo['name'] ?? 'Klinika' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --bg: #0c1a1c;
            --surface: #13282b;
            --surface-soft: #183236;
            --border: rgba(202, 227, 222, 0.16);
            --primary: #087F83;
            --primary-bright: #14b8a6;
            --text: #f1f7f7;
            --muted: #9cb6b9;
            --amber: #f59e0b;
            --blue: #38bdf8;
            --purple: #a78bfa;
            --emerald: #34d399;
        }
        html, body {
            height: 100%;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at top right, #123c40 0%, var(--bg) 55%);
            color: var(--text);
            overflow-x: hidden;
        }
        .tv-shell {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            padding: 18px 24px;
            gap: 18px;
        }
        .tv-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 14px 20px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .brand-mark {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary) 0%, #0ea5a3 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            font-weight: 800;
            color: #fff;
            flex-shrink: 0;
        }
        .brand-title { font-size: 1.25rem; font-weight: 800; letter-spacing: -0.02em; }
        .brand-sub { font-size: 0.85rem; color: var(--muted); margin-top: 2px; }
        .header-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn-ctrl, .select-clinic {
            background: var(--surface-soft);
            border: 1px solid var(--border);
            color: var(--text);
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.15s, border-color 0.15s;
        }
        .btn-ctrl:hover, .select-clinic:hover { background: #1e3f44; border-color: rgba(20, 184, 166, 0.5); }
        .btn-ctrl.is-active { background: rgba(8, 127, 131, 0.45); border-color: var(--primary-bright); color: #ccfbf1; }
        .live-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 12px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            background: rgba(52, 211, 153, 0.12);
            border: 1px solid rgba(52, 211, 153, 0.35);
            color: #6ee7b7;
        }
        .live-pill.is-offline {
            background: rgba(245, 158, 11, 0.15);
            border-color: rgba(245, 158, 11, 0.45);
            color: #fcd34d;
        }
        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--emerald);
            animation: pulseDot 1.6s infinite;
        }
        .live-pill.is-offline .live-dot { background: var(--amber); animation: none; }
        .clock-box { text-align: right; padding-left: 8px; border-left: 1px solid var(--border); }
        .clock-time { font-family: 'JetBrains Mono', monospace; font-size: 1.45rem; font-weight: 800; line-height: 1.1; }
        .clock-date { font-size: 0.78rem; color: var(--muted); margin-top: 2px; }

        /* Main Grid */
        .tv-main {
            flex: 1;
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 18px;
            min-height: 0;
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 22px;
            display: flex;
            flex-direction: column;
        }
        .spotlight-panel {
            justify-content: space-between;
            background: linear-gradient(155deg, #10393d 0%, #0e2427 100%);
            border-color: rgba(20, 184, 166, 0.32);
            position: relative;
            overflow: hidden;
        }
        .spotlight-panel.is-calling-flash {
            animation: callingGlow 1.1s ease-in-out 3;
        }
        .panel-label {
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #99f6e4;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .spotlight-body {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px 10px;
        }
        .spotlight-code {
            font-family: 'JetBrains Mono', monospace;
            font-size: clamp(4.2rem, 8.5vw, 7.2rem);
            font-weight: 800;
            line-height: 1;
            letter-spacing: -0.03em;
            color: #ffffff;
            text-shadow: 0 8px 32px rgba(20, 184, 166, 0.35);
        }
        .spotlight-code.is-empty { color: rgba(255, 255, 255, 0.25); text-shadow: none; }
        .spotlight-poli {
            margin-top: 16px;
            font-size: clamp(1.35rem, 2.4vw, 2rem);
            font-weight: 800;
            color: #5eead4;
        }
        .spotlight-patient {
            margin-top: 8px;
            font-size: 1.15rem;
            font-weight: 600;
            color: #e2e8f0;
        }
        .stage-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 18px;
            padding: 8px 18px;
            border-radius: 999px;
            font-size: 0.9rem;
            font-weight: 700;
            letter-spacing: 0.03em;
        }
        .tone-calling { background: rgba(56, 189, 248, 0.2); border: 1px solid rgba(56, 189, 248, 0.6); color: #bae6fd; }
        .tone-serving { background: rgba(167, 139, 250, 0.2); border: 1px solid rgba(167, 139, 250, 0.55); color: #ddd6fe; }
        .tone-waiting { background: rgba(245, 158, 11, 0.18); border: 1px solid rgba(245, 158, 11, 0.5); color: #fde68a; }
        .tone-doctor-wait { background: rgba(20, 184, 166, 0.18); border: 1px solid rgba(20, 184, 166, 0.5); color: #99f6e4; }
        .tone-pharmacy { background: rgba(52, 211, 153, 0.18); border: 1px solid rgba(52, 211, 153, 0.5); color: #a7f3d0; }
        .tone-done { background: rgba(148, 163, 184, 0.16); border: 1px solid rgba(148, 163, 184, 0.4); color: #cbd5e1; }

        .stats-bar {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
        }
        .stat-chip {
            background: rgba(12, 26, 28, 0.55);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 10px 12px;
            text-align: center;
        }
        .stat-val { font-family: 'JetBrains Mono', monospace; font-size: 1.5rem; font-weight: 800; }
        .stat-lbl { font-size: 0.72rem; color: var(--muted); margin-top: 2px; font-weight: 600; }

        /* Right Panel: Next / Active Queue List */
        .queue-list {
            margin-top: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            overflow-y: auto;
        }
        .queue-item {
            display: grid;
            grid-template-columns: auto 1fr auto;
            align-items: center;
            gap: 14px;
            background: var(--surface-soft);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 11px 14px;
        }
        .queue-item.is-calling {
            border-color: rgba(56, 189, 248, 0.75);
            background: rgba(14, 116, 144, 0.25);
        }
        .q-code {
            font-family: 'JetBrains Mono', monospace;
            font-size: 1.25rem;
            font-weight: 800;
            padding: 6px 12px;
            border-radius: 10px;
            background: rgba(8, 127, 131, 0.25);
            border: 1px solid rgba(20, 184, 166, 0.38);
            color: #99f6e4;
            min-width: 86px;
            text-align: center;
        }
        .q-info-poli { font-size: 0.95rem; font-weight: 700; color: var(--text); }
        .q-info-patient { font-size: 0.8rem; color: var(--muted); margin-top: 2px; }
        .q-badge {
            font-size: 0.74rem;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .empty-list {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--muted);
            font-size: 0.95rem;
            padding: 32px 12px;
            text-align: center;
        }

        /* Bottom Grid: Per-Poli Cards */
        .poli-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 14px;
        }
        .poli-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 15px 18px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .poli-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .poli-name { font-size: 0.95rem; font-weight: 800; color: var(--text); }
        .poli-prefix {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 6px;
            background: rgba(8, 127, 131, 0.25);
            color: #5eead4;
        }
        .poli-current {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
        }
        .poli-code {
            font-family: 'JetBrains Mono', monospace;
            font-size: 2rem;
            font-weight: 800;
            color: #ffffff;
        }
        .poli-code.is-empty { color: rgba(255, 255, 255, 0.25); }
        .poli-foot {
            border-top: 1px solid var(--border);
            padding-top: 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.78rem;
            color: var(--muted);
        }
        .poli-next { font-family: 'JetBrains Mono', monospace; font-weight: 700; color: #e2e8f0; }

        .tv-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 0.78rem;
            color: var(--muted);
            padding: 2px 4px;
        }
        .announce-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 16px;
            border-radius: 12px;
            background: rgba(8, 127, 131, 0.2);
            border: 1px solid rgba(20, 184, 166, 0.35);
            font-size: 0.85rem;
            color: #ccfbf1;
        }
        .announce-bar.is-warn {
            background: rgba(245, 158, 11, 0.14);
            border-color: rgba(245, 158, 11, 0.4);
            color: #fde68a;
            cursor: pointer;
        }

        @keyframes pulseDot {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.82); }
        }
        @keyframes callingGlow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0); border-color: rgba(20, 184, 166, 0.35); }
            50% { box-shadow: 0 0 0 8px rgba(56, 189, 248, 0.22); border-color: rgba(56, 189, 248, 0.95); }
        }
        @media (max-width: 980px) {
            .tv-main { grid-template-columns: 1fr; }
            .clock-box { border-left: none; padding-left: 0; text-align: left; }
        }
    </style>
</head>
<body>
<div class="tv-shell">
    <header class="tv-header">
        <div class="brand">
            <div class="brand-mark">+</div>
            <div>
                <div class="brand-title">
                    {{ $selectedPoli ? $selectedPoli->name : ($clinicInfo['name'] ?? 'Klinika') }}
                </div>
                <div class="brand-sub">
                    @if ($selectedPoli)
                        Display Antrean Khusus {{ $selectedPoli->name }} (Prefix {{ $selectedPoli->queue_prefix }}) &bull; {{ $clinicInfo['name'] ?? 'Klinika' }} ({{ $clinicCode }})
                    @else
                        Layar Informasi Antrean Ruang Tunggu &bull; {{ $clinicInfo['city'] ?? '' }} ({{ $clinicCode }})
                    @endif
                </div>
            </div>
        </div>

        <div class="header-right">
            <div class="controls">
                <form method="GET" action="{{ route('queues.display') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    @if ($canSwitchClinic && count($clinicOptions) > 1)
                        <select name="klinik" onchange="if(this.form.poli){this.form.poli.value='';} this.form.submit();" class="select-clinic" aria-label="Pilih Klinik">
                            @foreach ($clinicOptions as $code => $info)
                                <option value="{{ $code }}" @selected($clinicCode === $code)>{{ $info['name'] }} ({{ $code }})</option>
                            @endforeach
                        </select>
                    @elseif ($canSwitchClinic)
                        <input type="hidden" name="klinik" value="{{ $clinicCode }}">
                    @endif

                    @if ($poliOptions->isNotEmpty())
                        <select name="poli" onchange="this.form.submit()" class="select-clinic" aria-label="Filter Poli TV">
                            <option value="">Semua Poli</option>
                            @foreach ($poliOptions as $pOpt)
                                <option value="{{ $pOpt->code }}" @selected($selectedPoli?->id === $pOpt->id)>{{ $pOpt->name }} ({{ $pOpt->queue_prefix }})</option>
                            @endforeach
                        </select>
                    @endif
                </form>

                <button type="button" id="btn-sound" class="btn-ctrl" onclick="toggleSound()">
                    <span id="sound-label">Suara TTS: Mati</span>
                </button>

                <button type="button" id="btn-test-voice" class="btn-ctrl" onclick="testVoice()">
                    Tes Suara
                </button>

                @if ($isAuthenticated)
                    <button type="button" id="btn-privacy" class="btn-ctrl" onclick="togglePrivacy()">
                        <span id="privacy-label">Nama: Inisial</span>
                    </button>
                @endif

                <button type="button" id="btn-fullscreen" class="btn-ctrl" onclick="toggleFullscreen()">
                    Layar Penuh
                </button>

                @if ($isAuthenticated)
                    <a href="{{ route('queues.index') }}" class="btn-ctrl">&larr; Kelola Antrean</a>
                @endif
            </div>

            <span id="live-pill" class="live-pill">
                <span class="live-dot"></span>
                <span id="live-text">LIVE</span>
            </span>

            <div class="clock-box">
                <div class="clock-time" id="tv-clock">--:--:--</div>
                <div class="clock-date" id="tv-date">{{ $initialData['date_label'] }}</div>
            </div>
        </div>
    </header>

    <div id="announce-bar" class="announce-bar is-warn" onclick="enableSoundFromBanner()">
        <span id="announce-text">Klik tombol <strong>Suara TTS</strong> atau area ini untuk mengaktifkan panggilan suara otomatis ruang tunggu.</span>
        <span id="voice-status" style="font-size:0.75rem;opacity:0.85;"></span>
    </div>

    <main class="tv-main">
        <section id="spotlight-panel" class="panel spotlight-panel">
            <div class="panel-label">
                <span>Pemanggilan &amp; Layanan Aktif</span>
                <span id="spotlight-time" style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--muted);"></span>
            </div>

            <div class="spotlight-body" id="spotlight-body"></div>

            <div class="stats-bar" id="stats-bar"></div>
        </section>

        <section class="panel">
            <div class="panel-label">
                <span>Antrean Berjalan &amp; Berikutnya</span>
                <span id="waiting-count" style="font-size:0.78rem;color:var(--muted);"></span>
            </div>
            <div class="queue-list" id="queue-list"></div>
        </section>
    </main>

    <section class="poli-grid" id="poli-grid"></section>

    <footer class="tv-footer">
        <span>Harap perhatikan nomor antrean Anda &bull; Layar diperbarui otomatis secara real-time</span>
        <span id="sync-note">{{ $selectedPoli ? $selectedPoli->name . ' • ' : '' }}Klinik {{ $clinicCode }}</span>
    </footer>
</div>

<script>
const DISPLAY_BASE_URL = @json(route('queues.display'));
const DISPLAY_DATA_URL = @json(route('queues.display.data', array_filter(['klinik' => $clinicCode, 'poli' => $selectedPoli?->code])));
const CLINIC_CODE = @json($clinicCode);
const CAN_SWITCH_CLINIC = @json($canSwitchClinic);
const IS_AUTHENTICATED = @json($isAuthenticated);
let state = @json($initialData);
let currentVersion = state.version || '';
let lastEssentialLogId = Number(state.latest_essential_log_id || 0);
const seenPharmacyKeys = new Set((state.pharmacy_ready_events || []).map(ev => ev.key));
let soundEnabled = false;
let showFullName = false;
let audioCtx = null;
let inFlight = false;
const speechQueue = [];
let speakingNow = false;
let selectedVoice = null;
let speechWatchdog = null;
let speakDelayTimer = null;
let nextPumpTimer = null;
let speechGeneration = 0;
let activeUtterance = null;
let unlockHandler = null;

function buildPoliDisplayUrl(poliCode) {
    const params = new URLSearchParams();
    if (CAN_SWITCH_CLINIC && CLINIC_CODE) params.set('klinik', CLINIC_CODE);
    if (poliCode) params.set('poli', poliCode);
    const qs = params.toString();
    return qs ? `${DISPLAY_BASE_URL}?${qs}` : DISPLAY_BASE_URL;
}

function setVoiceStatus(text) {
    const vsEl = document.getElementById('voice-status');
    if (vsEl) vsEl.textContent = text;
}

function pickIndonesianVoice() {
    if (!('speechSynthesis' in window)) {
        setVoiceStatus('TTS tidak didukung browser');
        return null;
    }
    const voices = window.speechSynthesis.getVoices() || [];
    selectedVoice = voices.find(v => /^id[-_]?id$/i.test(v.lang))
        || voices.find(v => /^id\b/i.test(v.lang) || /indones/i.test(v.name))
        || null;
    setVoiceStatus(selectedVoice ? ('Suara: ' + selectedVoice.name) : 'Suara: Default Browser (id-ID)');
    return selectedVoice;
}

if ('speechSynthesis' in window) {
    pickIndonesianVoice();
    if (typeof window.speechSynthesis.addEventListener === 'function') {
        window.speechSynthesis.addEventListener('voiceschanged', pickIndonesianVoice);
    } else {
        window.speechSynthesis.onvoiceschanged = pickIndonesianVoice;
    }
} else {
    setVoiceStatus('TTS tidak didukung browser');
}

function formatSpokenCode(code) {
    return String(code ?? '')
        .toUpperCase()
        .split('-')
        .map(part => part.split('').map(ch => (ch === '0' ? 'nol' : ch)).join(' '))
        .join(', ');
}

function buildAnnouncementSpeech(ev) {
    const spokenCode = formatSpokenCode(ev.queue_code);
    const target = ev.poli_name || 'poli tujuan';
    const action = ev.action_phrase || 'silakan menuju';
    return `Nomor antrean ${spokenCode}, ${action} ${target}.`;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function patientDisplay(item) {
    if (!item) return '';
    return (IS_AUTHENTICATED && showFullName) ? (item.patient_name || item.patient_masked) : (item.patient_masked || 'Pasien');
}

function render(data) {
    const spot = data.spotlight;
    const spotBody = document.getElementById('spotlight-body');
    const spotTime = document.getElementById('spotlight-time');

    if (spot) {
        spotTime.textContent = spot.called_at ? ('Dipanggil ' + spot.called_at + ' WIB') : '';
        spotBody.innerHTML = `
            <div class="spotlight-code">${escapeHtml(spot.queue_code)}</div>
            <div class="spotlight-poli">${escapeHtml(spot.poli_name)}</div>
            <div class="spotlight-patient">${escapeHtml(patientDisplay(spot))}</div>
            <div class="stage-badge tone-${escapeHtml(spot.tone)}">${escapeHtml(spot.stage_label)}</div>
        `;
    } else {
        spotTime.textContent = '';
        spotBody.innerHTML = `
            <div class="spotlight-code is-empty">--</div>
            <div class="spotlight-poli" style="color:var(--muted);">Belum Ada Panggilan Aktif</div>
            <div class="spotlight-patient" style="color:var(--muted);font-size:0.95rem;">Silakan menunggu panggilan petugas atau dokter</div>
        `;
    }

    const st = data.stats || {};
    document.getElementById('stats-bar').innerHTML = `
        <div class="stat-chip"><div class="stat-val" style="color:var(--amber);">${Number(st.menunggu || 0)}</div><div class="stat-lbl">Menunggu</div></div>
        <div class="stat-chip"><div class="stat-val" style="color:var(--blue);">${Number(st.dipanggil || 0)}</div><div class="stat-lbl">Dipanggil</div></div>
        <div class="stat-chip"><div class="stat-val" style="color:var(--purple);">${Number(st.sedang_dilayani || 0)}</div><div class="stat-lbl">Diproses</div></div>
        <div class="stat-chip"><div class="stat-val" style="color:var(--emerald);">${Number(st.selesai || 0)}</div><div class="stat-lbl">Selesai</div></div>
    `;

    const waiting = data.waiting || [];
    document.getElementById('waiting-count').textContent = waiting.length + ' antrean aktif';
    const listEl = document.getElementById('queue-list');
    if (waiting.length === 0) {
        const emptyTarget = data.selected_poli ? escapeHtml(data.selected_poli.name) : 'hari ini';
        listEl.innerHTML = `<div class="empty-list">Tidak ada antrean yang sedang menunggu atau diproses untuk ${emptyTarget}.</div>`;
    } else {
        listEl.innerHTML = waiting.map(item => `
            <div class="queue-item ${item.status === 'dipanggil' ? 'is-calling' : ''}">
                <div class="q-code">${escapeHtml(item.queue_code)}</div>
                <div style="min-width:0;">
                    <div class="q-info-poli">${escapeHtml(item.poli_name)}</div>
                    <div class="q-info-patient">${escapeHtml(patientDisplay(item))}</div>
                </div>
                <span class="q-badge tone-${escapeHtml(item.tone)}">${escapeHtml(item.stage_label)}</span>
            </div>
        `).join('');
    }

    const polis = data.polis || [];
    const singlePoliMode = Boolean(data.selected_poli);
    document.getElementById('poli-grid').innerHTML = polis.map(p => {
        const cur = p.current;
        const nxt = p.next;
        const poliLink = !singlePoliMode
            ? `<a href="${escapeHtml(buildPoliDisplayUrl(p.code))}" class="poli-prefix" style="text-decoration:none;" title="Buka TV khusus ${escapeHtml(p.name)}">TV ${escapeHtml(p.queue_prefix)} ↗</a>`
            : `<span class="poli-prefix">Prefix ${escapeHtml(p.queue_prefix)}</span>`;
        return `
            <div class="poli-card">
                <div class="poli-card-head">
                    <span class="poli-name">${escapeHtml(p.name)}</span>
                    ${poliLink}
                </div>
                <div class="poli-current">
                    <div class="poli-code ${cur ? '' : 'is-empty'}">${cur ? escapeHtml(cur.queue_code) : '--'}</div>
                    ${cur ? `<span class="q-badge tone-${escapeHtml(cur.tone)}">${escapeHtml(cur.status_label)}</span>` : '<span style="font-size:0.75rem;color:var(--muted);">Siap melayani</span>'}
                </div>
                <div class="poli-foot">
                    <span>Berikutnya: <span class="poli-next">${nxt ? escapeHtml(nxt.queue_code) : '—'}</span></span>
                    <span>Menunggu: <strong>${Number(p.waiting_count || 0)}</strong></span>
                </div>
            </div>
        `;
    }).join('');

    if (data.date_label) {
        document.getElementById('tv-date').textContent = data.date_label;
    }
}

function playChime() {
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        if (!audioCtx) audioCtx = new Ctx();
        if (audioCtx.state === 'suspended') audioCtx.resume();

        [[659.25, 0, 0.22], [880, 0.2, 0.35]].forEach(([freq, delay, dur]) => {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.001, audioCtx.currentTime + delay);
            gain.gain.exponentialRampToValueAtTime(0.22, audioCtx.currentTime + delay + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + delay + dur);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(audioCtx.currentTime + delay);
            osc.stop(audioCtx.currentTime + delay + dur + 0.02);
        });
    } catch (_) {}
}

function clearSpeechTimers() {
    if (speechWatchdog) { clearTimeout(speechWatchdog); speechWatchdog = null; }
    if (speakDelayTimer) { clearTimeout(speakDelayTimer); speakDelayTimer = null; }
    if (nextPumpTimer) { clearTimeout(nextPumpTimer); nextPumpTimer = null; }
}

function detachSoundUnlock() {
    if (unlockHandler) {
        document.removeEventListener('pointerdown', unlockHandler);
        unlockHandler = null;
    }
}

function pumpSpeechQueue() {
    nextPumpTimer = null;
    if (speakingNow || !soundEnabled || speechQueue.length === 0) {
        return;
    }

    const gen = speechGeneration;
    const item = speechQueue.shift();
    speakingNow = true;
    playChime();

    let finished = false;
    const finishItem = (reason = 'end') => {
        if (finished) return;
        finished = true;
        activeUtterance = null;
        if (speechWatchdog) { clearTimeout(speechWatchdog); speechWatchdog = null; }
        if (speakDelayTimer) { clearTimeout(speakDelayTimer); speakDelayTimer = null; }
        if (reason === 'timeout' && 'speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (_) {}
        }
        speakingNow = false;
        if (gen === speechGeneration && soundEnabled) {
            nextPumpTimer = setTimeout(pumpSpeechQueue, 250);
        }
    };

    if (!('speechSynthesis' in window)) {
        nextPumpTimer = setTimeout(() => finishItem('no-tts'), 700);
        return;
    }

    try {
        speechWatchdog = setTimeout(() => finishItem('timeout'), 12500);
        speakDelayTimer = setTimeout(() => {
            speakDelayTimer = null;
            if (finished || gen !== speechGeneration || !soundEnabled) {
                finishItem('aborted');
                return;
            }
            try {
                if (window.speechSynthesis.paused) {
                    window.speechSynthesis.resume();
                }
                const utter = new SpeechSynthesisUtterance(item.text);
                const voice = selectedVoice || pickIndonesianVoice();
                if (voice) {
                    utter.voice = voice;
                }
                utter.lang = voice?.lang || 'id-ID';
                utter.rate = 0.92;
                utter.pitch = 1.0;
                utter.onend = () => finishItem('end');
                utter.onerror = () => finishItem('error');
                activeUtterance = utter;
                window.speechSynthesis.speak(utter);
            } catch (_) {
                finishItem('error');
            }
        }, 420);
    } catch (_) {
        finishItem('error');
    }
}

function announceEvent(ev) {
    const panel = document.getElementById('spotlight-panel');
    panel.classList.remove('is-calling-flash');
    void panel.offsetWidth;
    panel.classList.add('is-calling-flash');

    const announceTextEl = document.getElementById('announce-text');
    if (announceTextEl && ev.banner) {
        announceTextEl.innerHTML = '<strong>Pengumuman:</strong> ' + escapeHtml(ev.banner);
    }

    if (!soundEnabled) return;
    speechQueue.push({ text: buildAnnouncementSpeech(ev) });
    pumpSpeechQueue();
}

function setSoundEnabled(nextState, announceReady = false) {
    detachSoundUnlock();
    soundEnabled = nextState;
    const btn = document.getElementById('btn-sound');
    const lbl = document.getElementById('sound-label');
    const bar = document.getElementById('announce-bar');
    const txt = document.getElementById('announce-text');

    btn.classList.toggle('is-active', soundEnabled);
    lbl.textContent = soundEnabled ? 'Suara TTS: Aktif' : 'Suara TTS: Mati';
    bar.classList.toggle('is-warn', !soundEnabled);

    try {
        localStorage.setItem('klinika_tv_sound', soundEnabled ? '1' : '0');
    } catch (_) {}

    if (soundEnabled) {
        playChime();
        pickIndonesianVoice();
        if (announceReady && txt) {
            txt.textContent = 'Suara panggilan TTS aktif. Pengumuman antrean & loket apotek akan dibacakan otomatis.';
        }
        pumpSpeechQueue();
    } else {
        speechGeneration++;
        speechQueue.length = 0;
        speakingNow = false;
        activeUtterance = null;
        clearSpeechTimers();
        if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (_) {}
        }
        if (txt) {
            txt.innerHTML = 'Klik tombol <strong>Suara TTS</strong> atau area ini untuk mengaktifkan panggilan suara otomatis ruang tunggu.';
        }
    }
}

function toggleSound() {
    setSoundEnabled(!soundEnabled, true);
}

function enableSoundFromBanner() {
    if (!soundEnabled) {
        setSoundEnabled(true, true);
    }
}

function testVoice() {
    if (!soundEnabled) {
        setSoundEnabled(true, false);
    }
    const defaultPrefix = state.selected_poli?.queue_prefix || 'A';
    const defaultPoliName = state.selected_poli?.name || 'Poli Umum';
    const sample = state.spotlight
        ? {
            queue_code: state.spotlight.queue_code,
            poli_name: state.spotlight.poli_name,
            action_phrase: 'silakan menuju',
            banner: `${state.spotlight.queue_code} • ${state.spotlight.poli_name} (Tes Suara)`,
        }
        : {
            queue_code: `${defaultPrefix}-001`,
            poli_name: defaultPoliName,
            action_phrase: 'silakan menuju',
            banner: `${defaultPrefix}-001 • ${defaultPoliName} (Tes Suara)`,
        };
    announceEvent(sample);
}

function togglePrivacy() {
    showFullName = !showFullName;
    const btn = document.getElementById('btn-privacy');
    const lbl = document.getElementById('privacy-label');
    btn.classList.toggle('is-active', showFullName);
    lbl.textContent = showFullName ? 'Nama: Lengkap' : 'Nama: Inisial';
    render(state);
}

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.().catch(() => {});
    }
}

function updateClock() {
    const now = new Date();
    const fmt = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(now).replace(/\./g, ':');
    document.getElementById('tv-clock').textContent = fmt + ' WIB';
}

async function pollDisplay() {
    if (inFlight || document.hidden) return;
    inFlight = true;
    const pill = document.getElementById('live-pill');
    const pillText = document.getElementById('live-text');
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timeoutId = controller ? setTimeout(() => controller.abort(), 5000) : null;

    try {
        const res = await fetch(DISPLAY_DATA_URL, {
            headers: { 'Accept': 'application/json' },
            cache: 'no-store',
            signal: controller ? controller.signal : undefined,
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);

        const next = await res.json();
        pill.classList.remove('is-offline');
        pillText.textContent = 'LIVE';

        const nextEssentialLogId = Number(next.latest_essential_log_id || 0);
        const changed = next.version !== currentVersion;

        if (changed) {
            state = next;
            currentVersion = next.version || '';
            render(state);
        }

        const newEssentialLogs = (next.essential_events || []).filter(ev => Number(ev.id || 0) > lastEssentialLogId);
        newEssentialLogs.forEach(ev => announceEvent(ev));
        lastEssentialLogId = Math.max(lastEssentialLogId, nextEssentialLogId);

        const activePharmacyKeys = new Set();
        (next.pharmacy_ready_events || []).forEach(ev => {
            activePharmacyKeys.add(ev.key);
            if (!seenPharmacyKeys.has(ev.key)) {
                seenPharmacyKeys.add(ev.key);
                announceEvent(ev);
            }
        });
        Array.from(seenPharmacyKeys).forEach(k => {
            if (!activePharmacyKeys.has(k)) {
                seenPharmacyKeys.delete(k);
            }
        });
    } catch (_) {
        pill.classList.add('is-offline');
        pillText.textContent = 'RECONNECTING';
    } finally {
        if (timeoutId) clearTimeout(timeoutId);
        inFlight = false;
    }
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) pollDisplay();
});

try {
    if (localStorage.getItem('klinika_tv_sound') === '1') {
        document.getElementById('announce-text').innerHTML =
            'Preferensi suara tersimpan. <strong>Klik area layar mana saja</strong> untuk membuka blokir audio browser.';
        unlockHandler = (e) => {
            if (e.target && e.target.closest && e.target.closest('#btn-sound, #btn-test-voice')) {
                detachSoundUnlock();
                return;
            }
            if (!soundEnabled) setSoundEnabled(true, true);
        };
        document.addEventListener('pointerdown', unlockHandler);
    }
} catch (_) {}

render(state);
updateClock();
setInterval(updateClock, 1000);
setInterval(pollDisplay, 1500);
</script>
</body>
</html>
