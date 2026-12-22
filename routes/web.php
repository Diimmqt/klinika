<?php

use App\Http\Controllers\Admin\AdminKlinikController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\ClinicSatusehatController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SuperAdminController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ApotekerController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispenseController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ManajemenController;
use App\Http\Controllers\NurseController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PendaftaranController;
use App\Http\Controllers\PoliController;
use App\Http\Controllers\PractitionerController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

// ── Public Landing Page & Display TV Antrean ─────────────────
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/kontak', [LandingController::class, 'submitContact'])
    ->middleware('throttle:5,1')
    ->name('landing.contact');
Route::get('/display-antrean', [QueueController::class, 'display'])
    ->middleware('throttle:60,1')
    ->name('queues.display');
Route::get('/display-antrean/data', [QueueController::class, 'displayData'])
    ->middleware('throttle:120,1')
    ->name('queues.display.data');

// ── Auth ─────────────────────────────────────────────────────
Route::get('/activate-account/{user}', ActivateAccountController::class)->name('account.activate');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::match(['get', 'post'], '/logout', [LoginController::class, 'logout'])->name('logout');
Route::get('/lupa-kata-sandi', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
Route::post('/lupa-kata-sandi', [PasswordResetController::class, 'sendForgotEmail'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');

// ── Role Manajemen (Read-only & langsung dapat diuji via URL) ─
Route::prefix('manajemen')->name('manajemen.')->group(function () {
    Route::get('/', [ManajemenController::class, 'index'])->name('index');
    Route::get('/kunjungan', [ManajemenController::class, 'visits'])->name('visits');
    Route::get('/transaksi', [ManajemenController::class, 'transactions'])->name('transactions');
    Route::get('/farmasi', [ManajemenController::class, 'pharmacy'])->name('pharmacy');
    Route::get('/operasional', [ManajemenController::class, 'operations'])->name('operations');
});

// ── Protected ────────────────────────────────────────────────
Route::middleware('auth')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/pengaturan', [PasswordResetController::class, 'settings'])->name('account.settings');
    Route::post('/pengaturan/kata-sandi', [PasswordResetController::class, 'updatePassword'])->name('account.password.update');
    Route::post('/pengaturan/kirim-reset-email', [PasswordResetController::class, 'sendSelfResetEmail'])->name('account.password.email');

    Route::post('patients/{patient}/cari-ihs', [PatientController::class, 'syncIhs'])->name('patients.sync-ihs');
    Route::resource('patients', PatientController::class);
    Route::get('/patients/{patient}/visits/create', [VisitController::class, 'createForPatient'])->name('patients.visits.create');

    Route::get('/visits/confirm', [VisitController::class, 'showConfirm'])->name('visits.confirm.show');
    Route::post('/visits/confirm', [VisitController::class, 'confirm'])->name('visits.confirm');
    Route::resource('visits', VisitController::class)->whereNumber('visit');
    Route::get('/kunjungan', [VisitController::class, 'index']);

    Route::get('queues', [QueueController::class, 'index'])->name('queues.index');
    Route::patch('queues/{queue}/status', [QueueController::class, 'updateStatus'])->name('queues.update-status');

    Route::prefix('pendaftaran')->name('pendaftaran.')->group(function () {
        Route::get('/', [PendaftaranController::class, 'dashboard'])->name('dashboard');
    });

    Route::post('apoteker/kunjungan/{visit}/serahkan', [DispenseController::class, 'store'])->name('apoteker.dispense');

    Route::middleware('role:super_admin|admin_klinik')->group(function () {
        Route::resource('poli', PoliController::class)
            ->names('polis')
            ->parameters(['poli' => 'poli']);
        Route::patch('poli/{poli}/toggle-status', [PoliController::class, 'toggleStatus'])->name('polis.toggle-status');
        Route::post('poli/{poli}/sync-satusehat', [PoliController::class, 'syncSatusehat'])->name('polis.sync-satusehat');

        Route::resource('tenaga-kesehatan', PractitionerController::class)
            ->names('practitioners')
            ->parameters(['tenaga-kesehatan' => 'practitioner']);
        Route::patch('tenaga-kesehatan/{practitioner}/toggle-status', [PractitionerController::class, 'toggleStatus'])
            ->name('practitioners.toggle-status');
        Route::post('tenaga-kesehatan/{practitioner}/sync-satusehat', [PractitionerController::class, 'syncSatusehat'])->name('practitioners.sync-satusehat');
    });

    Route::prefix('perawat')->name('perawat.')->group(function () {
        Route::get('/', [NurseController::class, 'index'])->name('index');
        Route::get('queue', [NurseController::class, 'queue'])->name('queue');
        Route::get('examination/{queue}', [NurseController::class, 'examination'])->name('examination');
        Route::post('examination/{queue}', [NurseController::class, 'storeExamination'])->name('examination.store');
    });

    Route::prefix('dokter')->name('dokter.')->group(function () {
        Route::get('/', [DoctorController::class, 'index'])->name('index');
        Route::get('queue', [DoctorController::class, 'queue'])->name('queue');
        Route::get('examination/{queue}', [DoctorController::class, 'examination'])->name('examination');
        Route::post('examination/{queue}', [DoctorController::class, 'storeExamination'])->name('examination.store');
        Route::get('patient/{patient}/rme', [DoctorController::class, 'rme'])->name('rme');
    });

    Route::prefix('kasir')->name('kasir.')->group(function () {
        Route::get('/', [CashierController::class, 'index'])->name('index');
        Route::get('/invoices', [CashierController::class, 'invoices'])->name('invoices');
        Route::get('/penyusunan-tagihan', [CashierController::class, 'createBilling'])->name('billing.create');
        Route::post('/penyusunan-tagihan', [CashierController::class, 'storeBilling'])->name('billing.store');
        Route::get('/invoices/{invoice}', [CashierController::class, 'show'])->name('show');
        Route::get('/invoices/{invoice}/payment', [CashierController::class, 'payment'])->name('payment');
        Route::get('/invoices/{invoice}/confirm', [CashierController::class, 'confirm'])->name('confirm');
        Route::post('/invoices/{invoice}/payment', [CashierController::class, 'processPayment'])->name('process-payment');
        Route::get('/invoices/{invoice}/receipt', [CashierController::class, 'receipt'])->name('receipt');
        Route::get('/rekap-kas', [CashierController::class, 'rekapKas'])->name('rekap');
        Route::post('/rekap-kas/tutup-shift', [CashierController::class, 'tutupShift'])->name('tutup-shift');
    });

    Route::prefix('apoteker')->name('apoteker.')->group(function () {
        Route::get('/', [ApotekerController::class, 'index'])->name('index');
        Route::get('/resep', [ApotekerController::class, 'resepIndex'])->name('resep.index');
        Route::get('/resep/{rx}', [ApotekerController::class, 'resepShow'])->name('resep.show');
        Route::post('/resep/{visit}/status', [ApotekerController::class, 'updateResepStatus'])->name('resep.status');
        Route::get('/obat', [ApotekerController::class, 'obatIndex'])->name('obat.index');
        Route::post('/obat', [ApotekerController::class, 'obatStore'])->name('obat.store');
        Route::get('/stok', [ApotekerController::class, 'stokIndex'])->name('stok.index');
        Route::post('/stok', [ApotekerController::class, 'stokStore'])->name('stok.store');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:super_admin|admin_klinik')->group(function () {
        Route::get('/', [SuperAdminController::class, 'index'])->name('dashboard');
        Route::post('/switch-clinic', [UserController::class, 'switchClinic'])->name('switch-clinic');
        Route::get('/operasional', [AdminKlinikController::class, 'operasional'])->name('operasional');
        Route::get('/master/jadwal-dokter', [AdminKlinikController::class, 'jadwalDokter'])->name('master.jadwal-dokter');
        Route::post('/master/jadwal-dokter', [AdminKlinikController::class, 'updateJadwalDokter'])->name('master.jadwal-dokter.update');
        Route::get('/master/poli', [AdminKlinikController::class, 'masterPoli'])->name('master.poli');
        Route::post('/master/poli', [AdminKlinikController::class, 'updateMasterPoli'])->name('master.poli.update');
        Route::get('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::resource('users', UserController::class);
        Route::resource('roles', RoleController::class);
        Route::resource('permissions', PermissionController::class)->except(['show']);
        Route::get('audits', [AuditController::class, 'index'])->name('audits.index');
        Route::get('clinics', [ClinicSatusehatController::class, 'clinicsIndex'])->name('clinics.index');
        Route::post('clinics', [ClinicSatusehatController::class, 'clinicsStore'])->name('clinics.store');
        Route::post('clinics/{clinic}/manage', [ClinicSatusehatController::class, 'clinicsManage'])->name('clinics.manage');
        Route::get('satusehat', [ClinicSatusehatController::class, 'satusehatIndex'])->name('satusehat.index');
        Route::put('satusehat', [ClinicSatusehatController::class, 'satusehatUpdate'])->name('satusehat.update');
        Route::post('satusehat/test', [ClinicSatusehatController::class, 'satusehatTest'])->name('satusehat.test');
        Route::post('satusehat/sync-locations', [ClinicSatusehatController::class, 'satusehatSyncLocations'])->name('satusehat.sync-locations');
        Route::post('satusehat/sync-pending', [ClinicSatusehatController::class, 'satusehatSyncPending'])->name('satusehat.sync-pending');
        Route::post('satusehat/logs/{log}/retry', [ClinicSatusehatController::class, 'satusehatRetryLog'])->name('satusehat.retry');
        Route::post('satusehat/visits/{visit}/retry', [ClinicSatusehatController::class, 'satusehatRetryVisit'])->name('satusehat.retry-visit');
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('settings', [SettingController::class, 'update'])->name('settings.update');
    });
});
