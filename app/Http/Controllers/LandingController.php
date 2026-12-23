<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\SettingController;
use App\Mail\ContactInquiryMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Throwable;

class LandingController extends Controller
{
    public function index(): View
    {
        $hasLoginRoute = Route::has('login');
        $hasRegisterRoute = Route::has('register');
        $contactInfo = [
            'email' => $this->resolveContactEmail(),
            'phone' => config('klinika.contact.phone', ''),
            'address' => config('klinika.contact.address', ''),
            'hours' => config('klinika.contact.hours', 'Senin – Jumat, 08.00 – 17.00 WIB'),
        ];

        $teamRoles = [
            [
                'key' => 'pendaftaran',
                'label' => 'Pendaftaran',
                'badge' => '01 • Loket',
                'summary' => 'Registrasi pasien, No. RM otomatis, pencarian IHS, & antrean poli.',
                'image' => 'images/landing/roles/pendaftaran.jpeg',
                'position' => '50% 15%',
                'preview_tab' => 'pendaftaran',
            ],
            [
                'key' => 'perawat',
                'label' => 'Perawat',
                'badge' => '02 • Triase',
                'summary' => 'Pemeriksaan awal, tanda vital (TTV), alergi, & kesiapan masuk poli.',
                'image' => 'images/landing/roles/perawat.jpeg',
                'position' => '50% 12%',
                'preview_tab' => 'perawat',
            ],
            [
                'key' => 'dokter',
                'label' => 'Dokter',
                'badge' => '03 • Medis',
                'summary' => 'Riwayat RME, catatan SOAP, diagnosis ICD-10, tindakan, & e-Resep.',
                'image' => 'images/landing/roles/dokter.jpeg',
                'position' => '50% 18%',
                'preview_tab' => 'dokter',
            ],
            [
                'key' => 'apoteker',
                'label' => 'Apoteker',
                'badge' => '04 • Farmasi',
                'summary' => 'Verifikasi resep final, penyerahan obat, batch, & mutasi stok.',
                'image' => 'images/landing/roles/apoteker.jpeg',
                'position' => '50% 14%',
                'preview_tab' => 'apoteker',
            ],
            [
                'key' => 'kasir',
                'label' => 'Kasir',
                'badge' => '05 • Kasir',
                'summary' => 'Invoice otomatis dari master tarif, pembayaran, kwitansi, & tutup shift.',
                'image' => 'images/landing/roles/kasir.jpeg',
                'position' => '50% 34%',
                'preview_tab' => 'kasir',
            ],
            [
                'key' => 'admin-manajemen',
                'label' => 'Admin & Manajemen',
                'badge' => '06 • Kendali',
                'summary' => 'Master poli, jadwal praktik, tarif layanan, pengguna, SATUSEHAT, & laporan.',
                'image' => 'images/landing/roles/manajemen.jpeg',
                'position' => '50% 14%',
                'preview_tab' => 'admin',
            ],
        ];

        $features = [
            [
                'number' => '01',
                'title' => 'Manajemen Pasien & Pendaftaran',
                'description' => 'Kelola identitas pasien, penerbitan nomor rekam medis otomatis, validasi NIK/NIK ibu, dan registrasi kunjungan baru maupun pasien lama.',
                'highlight' => 'Identitas jelas, registrasi cepat',
                'tags' => ['No. RM Otomatis', 'Pencarian IHS / NIK'],
                'featured' => true,
                'icon' => 'users',
            ],
            [
                'number' => '02',
                'title' => 'Rekam Medis Elektronik (RME)',
                'description' => 'Catat pemeriksaan awal, tanda vital, SOAP dokter, diagnosis ICD-10, tindakan ICD-9-CM, dan e-Resep dalam satu riwayat kunjungan.',
                'highlight' => 'Riwayat klinis terstruktur & final',
                'tags' => ['SOAP & TTV', 'ICD-10 & ICD-9-CM'],
                'featured' => false,
                'icon' => 'document-text',
            ],
            [
                'number' => '03',
                'title' => 'Manajemen Antrean & Kunjungan',
                'description' => 'Pantau status antrean per poli secara langsung dari pendaftaran, triase perawat, pemeriksaan dokter, hingga kunjungan selesai.',
                'highlight' => 'Alur antarunit tanpa hambatan',
                'tags' => ['Antrean per Poli', 'Status Real-Time'],
                'featured' => false,
                'icon' => 'queue-list',
            ],
            [
                'number' => '04',
                'title' => 'Manajemen Farmasi & Persediaan',
                'description' => 'Teruskan resep final dokter ke apoteker secara otomatis, verifikasi penyerahan obat, serta pantau batch dan ambang stok minimum.',
                'highlight' => 'Resep dan stok saling terhubung',
                'tags' => ['Verifikasi e-Resep', 'Batch & Stok Minimum'],
                'featured' => false,
                'icon' => 'beaker',
            ],
            [
                'number' => '05',
                'title' => 'Kasir, Tarif & Rekap Shift',
                'description' => 'Susun tagihan otomatis berdasar master tarif klinik, proses pembayaran tunai/nontunai, cetak kwitansi, dan tutup shift rekap kas.',
                'highlight' => 'Tarif terkunci, kas transparan',
                'tags' => ['Master Tarif Terkunci', 'Kwitansi & Tutup Shift'],
                'featured' => false,
                'icon' => 'chart-bar',
            ],
            [
                'number' => '06',
                'title' => 'Multi-Klinik, RBAC & Audit',
                'description' => 'Pisahkan data operasional per klinik mitra, atur 8 peran petugas dengan aktivasi email terverifikasi, dan rekam log aktivitas administratif.',
                'highlight' => 'Keamanan & tata kelola terjaga',
                'tags' => ['Isolasi Data Klinik', '8 Peran & Aktivasi Email'],
                'featured' => false,
                'icon' => 'shield-check',
            ],
        ];

        $journeySteps = [
            [
                'step' => '01',
                'title' => 'Pendaftaran Pasien',
                'role' => 'Petugas Pendaftaran',
                'description' => 'Identitas pasien dan kunjungan dicatat, lalu nomor antrean poli disiapkan otomatis.',
                'output' => 'No. RM & Tiket Antrean',
            ],
            [
                'step' => '02',
                'title' => 'Pemeriksaan Awal',
                'role' => 'Perawat',
                'description' => 'Perawat mencatat tanda vital, keluhan awal, alergi, dan kesiapan pasien sebelum masuk poli.',
                'output' => 'TTV & Asesmen Awal',
            ],
            [
                'step' => '03',
                'title' => 'Pemeriksaan Dokter',
                'role' => 'Dokter',
                'description' => 'Dokter meninjau riwayat RME, melengkapi SOAP, diagnosis, tindakan, serta menerbitkan resep.',
                'output' => 'RME Final & e-Resep',
            ],
            [
                'step' => '04',
                'title' => 'Resep & Farmasi',
                'role' => 'Apoteker',
                'description' => 'Apoteker memverifikasi resep final, menyiapkan obat, dan mencatat pengurangan stok otomatis.',
                'output' => 'Serah Obat & Mutasi Stok',
            ],
            [
                'step' => '05',
                'title' => 'Pembayaran & Selesai',
                'role' => 'Kasir',
                'description' => 'Kasir menyusun invoice sesuai tarif layanan, memproses pembayaran, mencetak kwitansi, dan merekap kas.',
                'output' => 'Kwitansi & Rekap Kas',
            ],
        ];

        $workspaceMatrix = [
            [
                'role' => 'Pendaftaran',
                'scope' => 'Data pasien, kunjungan & antrean poli',
                'badge' => 'Operasional',
            ],
            [
                'role' => 'Perawat',
                'scope' => 'Antrean poli & pemeriksaan awal (tanda vital)',
                'badge' => 'Asesmen Awal',
            ],
            [
                'role' => 'Dokter',
                'scope' => 'Pemeriksaan medis, SOAP, RME & resep',
                'badge' => 'Klinis',
            ],
            [
                'role' => 'Apoteker',
                'scope' => 'Verifikasi resep, data obat & stok farmasi',
                'badge' => 'Farmasi',
            ],
            [
                'role' => 'Kasir',
                'scope' => 'Invoice otomatis berdasar master tarif, pembayaran & rekap shift',
                'badge' => 'Keuangan',
            ],
            [
                'role' => 'Admin & Manajemen',
                'scope' => 'Master poli, jadwal praktik, tarif layanan, pengguna, SATUSEHAT & laporan',
                'badge' => 'Administrasi',
            ],
        ];

        $satusehatPillars = [
            [
                'title' => 'Kredensial OAuth2 Mandiri per Klinik',
                'description' => 'Setiap klinik mitra mengelola Organization ID, Client ID, dan Client Secret SATUSEHAT masing-masing secara terenkripsi (mendukung mode Sandbox, Production, atau lokal mandiri).',
            ],
            [
                'title' => 'Pemetaan Resource HL7 FHIR R4 Berantai',
                'description' => 'Sinkronisasi terstruktur mulai dari Location (Poli), Practitioner (Nakes), Patient (IHS / NIK Ibu), Encounter, Observation (TTV), AllergyIntolerance, Condition (ICD-10), Procedure (ICD-9-CM), hingga MedicationRequest & MedicationDispense (KFA).',
            ],
            [
                'title' => 'Antrean Asinkron & Panel Kirim Ulang (Retry)',
                'description' => 'Pengiriman berjalan di latar belakang tanpa menghambat pelayanan pasien di loket atau poli, dilengkapi log status per kunjungan dan tombol kirim ulang bagi Admin Klinik.',
            ],
        ];

        $advantages = [
            [
                'icon' => 'building',
                'title' => 'Arsitektur Multi-Klinik Terisolasi',
                'description' => 'Data pasien, kunjungan, jadwal praktik, pengguna, dan kredensial SATUSEHAT terpisah otomatis per kode klinik sehingga aman dipakai banyak fasyankes.',
            ],
            [
                'icon' => 'flow',
                'title' => 'Alur Pelayanan Tanpa Catat Ulang',
                'description' => 'Data pasien dan kunjungan mengalir langsung dari pendaftaran ke perawat, dokter, farmasi, hingga kasir tanpa input ulang di ruang kerja terpisah.',
            ],
            [
                'icon' => 'clipboard',
                'title' => 'Tarif Layanan & Stok Obat Terkendali',
                'description' => 'Master tarif ditetapkan terpusat oleh Admin Klinik dan terkunci saat ditagihkan di kasir, sementara penyerahan obat di apotek otomatis memotong stok.',
            ],
            [
                'icon' => 'shield',
                'title' => 'Hak Akses 8 Peran & Aktivasi Terverifikasi',
                'description' => 'Setiap petugas hanya melihat modul sesuai perannya melalui RBAC, dengan undangan aktivasi email dan pencatatan aktivitas administratif.',
            ],
        ];

        $faqs = [
            [
                'question' => 'Apa itu KLINIKA?',
                'answer' => 'KLINIKA adalah aplikasi manajemen operasional multi-klinik dan Rekam Medis Elektronik (RME) berbasis web yang menghubungkan pendaftaran pasien, pemeriksaan awal perawat, pemeriksaan dokter, pelayanan farmasi, kasir, serta administrasi klinik dalam satu sistem.',
            ],
            [
                'question' => 'Siapa saja yang dapat menggunakan KLINIKA?',
                'answer' => 'Seluruh unit kerja di klinik memiliki ruang kerja khusus sesuai perannya, meliputi Petugas Pendaftaran, Perawat, Dokter, Apoteker, Kasir, Manajemen, Admin Klinik, dan Super Admin.',
            ],
            [
                'question' => 'Apakah semua pengguna bisa melihat data yang sama?',
                'answer' => 'Tidak. KLINIKA menerapkan pembatasan hak akses berbasis peran (RBAC) serta isolasi data per klinik. Menu, tarif, dan informasi medis yang tampil selalu mengikuti peran aktif dan klinik penempatan masing-masing petugas.',
            ],
            [
                'question' => 'Bagaimana cara mendapatkan akun untuk masuk ke KLINIKA?',
                'answer' => 'Pembuatan akun staf klinik dilakukan terpusat oleh Admin Klinik melalui undangan aktivasi email resmi dengan tautan bertanda tangan (24 jam) dan kata sandi awal acak, sehingga keamanan akses klinik tetap terkendali.',
            ],
            [
                'question' => 'Bagaimana dukungan integrasi SATUSEHAT di KLINIKA?',
                'answer' => 'KLINIKA mendukung koneksi API SATUSEHAT berbasis HL7 FHIR R4 secara mandiri per klinik (mode Sandbox maupun Production) dengan enkripsi kredensial OAuth2, sinkronisasi asinkron di latar belakang, serta mode lokal mandiri bagi klinik yang belum terhubung.',
            ],
            [
                'question' => 'Bagaimana pengelolaan tarif layanan dan keamanan RME dijaga?',
                'answer' => 'Master tarif layanan dikelola oleh Admin Klinik dan terkunci saat masuk ke invoice kasir untuk mencegah selisih tagihan. Setiap perubahan penting, finalisasi RME, dan status sinkronisasi tercatat secara rapi untuk audit klinik.',
            ],
        ];

        return view('landing.index', compact(
            'hasLoginRoute',
            'hasRegisterRoute',
            'contactInfo',
            'teamRoles',
            'features',
            'journeySteps',
            'workspaceMatrix',
            'satusehatPillars',
            'advantages',
            'faqs',
        ));
    }

    public function submitContact(Request $request): RedirectResponse
    {
        if ($request->filled('website')) {
            return redirect(route('landing') . '#kontak')
                ->with('contact_success', 'Terima kasih. Pesan Anda telah kami terima.');
        }

        $validated = $request->validateWithBag('contact', [
            'name' => ['required', 'string', 'max:120'],
            'clinic_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'topic' => ['required', 'in:demo,fitur,satusehat,akses,lainnya'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'clinic_name.required' => 'Nama klinik atau instansi wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'topic.required' => 'Silakan pilih topik kebutuhan.',
            'message.required' => 'Pesan wajib diisi.',
            'message.min' => 'Pesan minimal terdiri dari 10 karakter.',
        ]);

        $inquiry = [
            'name' => $validated['name'],
            'clinic_name' => $validated['clinic_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'topic' => $validated['topic'],
            'message' => $validated['message'],
            'submitted_at' => now()->format('d M Y, H:i') . ' WIB',
        ];

        $recipientEmail = $this->resolveContactEmail();

        Log::info('KLINIKA landing contact inquiry received', [
            ...$inquiry,
            'recipient' => $recipientEmail,
            'ip' => $request->ip(),
        ]);

        try {
            Mail::to($recipientEmail)->send(new ContactInquiryMail($inquiry));
        } catch (Throwable $exception) {
            Log::error('Failed to send KLINIKA landing contact inquiry email', [
                'recipient' => $recipientEmail,
                'sender_email' => $inquiry['email'],
                'error' => $exception->getMessage(),
            ]);

            if (app()->isLocal()) {
                return redirect(route('landing') . '#kontak')
                    ->with('contact_warning', 'Pesan tersimpan di log, namun pengiriman email SMTP gagal: ' . $exception->getMessage());
            }
        }

        return redirect(route('landing') . '#kontak')
            ->with('contact_success', 'Terima kasih, ' . $validated['name'] . '. Pesan Anda telah tercatat dan akan ditindaklanjuti oleh tim administrasi KLINIKA.');
    }

    private function resolveContactEmail(): string
    {
        $configured = config('klinika.contact.email');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $systemSettings = Cache::get('system_settings', SettingController::DEFAULT_SETTINGS);

        return $systemSettings['admin_email'] ?? 'admin@klinika.test';
    }
}
