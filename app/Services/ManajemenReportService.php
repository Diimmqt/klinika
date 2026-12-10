<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineMovement;
use App\Models\Payment;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyedia data laporan dan statistik untuk Role Manajemen
 * berbasis query database aktual per klinik aktif.
 */
class ManajemenReportService
{
    public function getPeriods(): array
    {
        return [
            'hari_ini' => [
                'label' => 'Hari Ini',
                'subtitle' => 'Data operasional harian berjalan',
            ],
            '7_hari' => [
                'label' => '7 Hari Terakhir',
                'subtitle' => 'Akumulasi kinerja sepekan terakhir',
            ],
            '30_hari' => [
                'label' => '30 Hari Terakhir',
                'subtitle' => 'Akumulasi kinerja bulanan berjalan',
            ],
        ];
    }

    public function getPoliList(): array
    {
        $names = Poli::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return $names !== [] ? $names : ['Poli Umum'];
    }

    public function getClinicOverview(string $period = '7_hari'): array
    {
        $period = $this->normalizePeriod($period);
        $visits = $this->getVisitStatistics($period);
        $transactions = $this->getTransactionReport($period);
        $pharmacy = $this->getPharmacyReport();
        $operations = $this->getOperationalMonitoring();

        $totalVisits = $visits['kpis']['total_kunjungan'];
        $totalRevenue = $transactions['kpis']['total_pendapatan'];
        $totalPrescriptions = $pharmacy['kpis']['total_resep'];
        $avgSla = $operations['kpis']['rata_rata_tunggu_menit'];

        $alerts = [];
        if ($pharmacy['kpis']['stok_menipis'] > 0) {
            $alerts[] = [
                'severity' => 'warning',
                'title' => $pharmacy['kpis']['stok_menipis'] . ' item obat berada di bawah batas stok minimum',
                'detail' => 'Periksa daftar stok obat di modul Farmasi untuk pengadaan ulang.',
                'route' => 'manajemen.pharmacy',
            ];
        }
        if ($transactions['kpis']['belum_lunas'] > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => $transactions['kpis']['belum_lunas'] . ' tagihan belum lunas',
                'detail' => 'Tinjau daftar transaksi yang masih menunggu penyelesaian pembayaran.',
                'route' => 'manajemen.transactions',
            ];
        }

        $recentReports = [
            [
                'kode' => 'LAP-KNJ',
                'nama' => 'Statistik Kunjungan Pasien',
                'kategori' => 'Pelayanan',
                'ringkasan' => number_format($totalVisits, 0, ',', '.') . ' kunjungan pada periode terpilih',
                'status' => 'Tersedia',
                'route' => 'manajemen.visits',
            ],
            [
                'kode' => 'LAP-TRX',
                'nama' => 'Laporan Transaksi & Keuangan',
                'kategori' => 'Keuangan',
                'ringkasan' => $this->formatRupiah($totalRevenue) . ' pendapatan terverifikasi',
                'status' => $transactions['kpis']['belum_lunas'] > 0 ? 'Perlu Atensi' : 'Tersedia',
                'route' => 'manajemen.transactions',
            ],
            [
                'kode' => 'LAP-FRM',
                'nama' => 'Laporan Farmasi & Stok Obat',
                'kategori' => 'Farmasi',
                'ringkasan' => $pharmacy['kpis']['item_obat_aktif'] . ' obat aktif • ' . $pharmacy['kpis']['stok_menipis'] . ' stok menipis',
                'status' => $pharmacy['kpis']['stok_menipis'] > 0 ? 'Perlu Atensi' : 'Tersedia',
                'route' => 'manajemen.pharmacy',
            ],
            [
                'kode' => 'LAP-OPR',
                'nama' => 'Pemantauan Operasional Klinik',
                'kategori' => 'Operasional',
                'ringkasan' => $operations['kpis']['poli_aktif'] . ' poli aktif • ' . $operations['kpis']['antrean_menunggu'] . ' antrean menunggu',
                'status' => 'Tersedia',
                'route' => 'manajemen.operations',
            ],
        ];

        return [
            'period' => $period,
            'period_meta' => $this->getPeriods()[$period],
            'kpis' => [
                'total_kunjungan' => $totalVisits,
                'kunjungan_delta' => 'Data aktual database',
                'total_pendapatan' => $totalRevenue,
                'pendapatan_delta' => 'Data aktual database',
                'total_resep' => $totalPrescriptions,
                'tingkat_tebus_persen' => $pharmacy['kpis']['tingkat_tebus_persen'],
                'rata_tunggu_menit' => $avgSla,
                'okupansi_poli_persen' => $operations['kpis']['okupansi_poli_persen'],
            ],
            'alerts' => $alerts,
            'daily_trend' => $visits['daily_trend'],
            'weekly_highlights' => $visits['daily_trend'],
            'poli_breakdown' => $visits['poli_breakdown'],
            'poli_summary' => $visits['poli_breakdown'],
            'payment_breakdown' => $transactions['method_breakdown'],
            'recent_reports' => $recentReports,
        ];
    }

    public function getVisitStatistics(string $period = '7_hari', string $poli = 'semua'): array
    {
        $period = $this->normalizePeriod($period);
        $poliList = $this->getPoliList();
        $poli = in_array($poli, $poliList, true) ? $poli : 'semua';

        if (Schema::hasTable('invoices')) {
            Invoice::syncCompletedVisitsForClinic(User::activeClinicCode());
        }

        [$startDate, $endDate] = $this->dateRangeForPeriod($period);

        $baseQuery = Visit::query()
            ->whereDate('visit_date', '>=', $startDate)
            ->whereDate('visit_date', '<=', $endDate);

        if ($poli !== 'semua') {
            $poliId = Poli::query()->where('name', $poli)->value('id');
            $baseQuery->where('poli_id', $poliId ?? 0);
        }

        $periodVisits = (clone $baseQuery)
            ->with(['patient', 'poli', 'practitioner', 'queue', 'invoice'])
            ->get();

        $totalKunjungan = $periodVisits->count();
        $selesai = $periodVisits->whereIn('status', ['completed', 'selesai'])->count();
        $dalamLayanan = max(0, $totalKunjungan - $selesai);
        $batal = $periodVisits->whereIn('status', ['cancelled', 'batal'])->count();

        $patientIds = $periodVisits->pluck('patient_id')->unique()->filter()->values();
        $firstVisitIdByPatient = [];
        if ($patientIds->isNotEmpty()) {
            $firstVisitIdByPatient = Visit::query()
                ->whereIn('patient_id', $patientIds)
                ->selectRaw('patient_id, MIN(id) as first_id')
                ->groupBy('patient_id')
                ->pluck('first_id', 'patient_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $isNewVisit = fn (Visit $v): bool => ($firstVisitIdByPatient[$v->patient_id] ?? 0) === (int) $v->id;
        $pasienBaru = $periodVisits->filter($isNewVisit)->count();
        $pasienLama = max(0, $totalKunjungan - $pasienBaru);

        $daysCount = $period === 'hari_ini' ? 1 : ($period === '30_hari' ? 30 : 7);
        $rataHarian = round($totalKunjungan / max(1, $daysCount), 1);

        $trendStart = $period === '30_hari' ? $endDate->copy()->subDays(6) : $startDate->copy();
        $rawDaily = (clone $baseQuery)
            ->whereDate('visit_date', '>=', $trendStart)
            ->selectRaw('DATE(visit_date) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $trendDays = [];
        $cursor = $trendStart->copy();
        while ($cursor->lte($endDate)) {
            $key = $cursor->format('Y-m-d');
            $trendDays[] = [
                'label' => $cursor->translatedFormat('j M'),
                'value' => (int) ($rawDaily[$key] ?? 0),
            ];
            $cursor->addDay();
        }

        $maxTrend = max(1, (int) collect($trendDays)->max('value'));
        $dailyTrend = array_map(function (array $row) use ($maxTrend) {
            $pct = $row['value'] > 0 ? max(8, (int) round(($row['value'] / $maxTrend) * 100)) : 4;

            return [
                'label' => $row['label'],
                'hari' => $row['label'],
                'value' => $row['value'],
                'count' => $row['value'],
                'total' => $row['value'],
                'height_pct' => $pct,
            ];
        }, $trendDays);

        $polis = Poli::query()->where('is_active', true)->orderBy('name')->get();
        $allRangeVisits = Visit::query()
            ->with(['queue', 'invoice'])
            ->whereDate('visit_date', '>=', $startDate)
            ->whereDate('visit_date', '<=', $endDate)
            ->get();

        $totalAllPolis = max(1, $allRangeVisits->count());
        $poliBreakdown = $polis->map(function (Poli $p) use ($allRangeVisits, $totalAllPolis, $isNewVisit) {
            $pVisits = $allRangeVisits->where('poli_id', $p->id);
            $count = $pVisits->count();
            $doneCount = $pVisits->whereIn('status', ['completed', 'selesai'])->count();
            $newCount = $pVisits->filter($isNewVisit)->count();
            $oldCount = max(0, $count - $newCount);

            $durations = $pVisits->map(function (Visit $v) {
                $q = $v->queue;
                if ($q && $q->started_at && $q->finished_at) {
                    return max(1, (int) $q->started_at->diffInMinutes($q->finished_at));
                }

                return null;
            })->filter();

            $avgDuration = $durations->isNotEmpty() ? (int) round($durations->avg()) : 0;
            $revenue = (int) $pVisits->sum(fn (Visit $v) => ($v->invoice && $v->invoice->status === 'paid') ? $v->invoice->total_amount : 0);
            $sharePct = (int) round(($count / $totalAllPolis) * 100);

            return [
                'name' => $p->name,
                'poli' => $p->name,
                'count' => $count,
                'kunjungan' => $count,
                'selesai' => $doneCount,
                'pasien_baru' => $newCount,
                'pasien_lama' => $oldCount,
                'avg_durasi_menit' => $avgDuration,
                'pendapatan' => $revenue,
                'share_pct' => $sharePct,
                'persentase' => $sharePct,
                'persentase_kunjungan' => $sharePct,
            ];
        })->all();

        $demographics = [];
        if ($totalKunjungan > 0) {
            $buckets = [
                '< 18 Tahun' => 0,
                '18–35 Tahun' => 0,
                '36–55 Tahun' => 0,
                '> 55 Tahun' => 0,
            ];
            foreach ($periodVisits as $v) {
                $age = $v->patient?->age;
                if ($age === null) {
                    continue;
                }
                if ($age < 18) {
                    $buckets['< 18 Tahun']++;
                } elseif ($age <= 35) {
                    $buckets['18–35 Tahun']++;
                } elseif ($age <= 55) {
                    $buckets['36–55 Tahun']++;
                } else {
                    $buckets['> 55 Tahun']++;
                }
            }
            $demographics = collect($buckets)->map(fn (int $cnt, string $label) => [
                'kelompok' => $label,
                'jumlah' => $cnt,
                'persen' => (int) round(($cnt / max(1, $totalKunjungan)) * 100),
            ])->values()->all();
        }

        $recentVisits = $periodVisits
            ->sortByDesc('id')
            ->take(10)
            ->map(fn (Visit $v) => [
                'visit_number' => $v->visit_number,
                'patient_name' => $v->patient?->name ?? '—',
                'poli' => $v->poli?->name ?? '—',
                'doctor' => $v->practitioner?->name ?? '—',
                'date' => $v->visit_date?->translatedFormat('j M Y') ?? '—',
                'status' => ucfirst((string) $v->status),
            ])
            ->values()
            ->all();

        return [
            'period' => $period,
            'period_meta' => $this->getPeriods()[$period],
            'poli' => $poli,
            'selected_poli' => $poli,
            'poli_list' => $poliList,
            'kpis' => [
                'total_kunjungan' => $totalKunjungan,
                'pasien_baru' => $pasienBaru,
                'pasien_lama' => $pasienLama,
                'selesai' => $selesai,
                'tingkat_selesai_persen' => $totalKunjungan > 0 ? round(($selesai / $totalKunjungan) * 100, 1) : 0.0,
                'dalam_layanan' => $dalamLayanan,
                'batal' => $batal,
                'rata_harian' => $rataHarian,
            ],
            'daily_trend' => $dailyTrend,
            'poli_breakdown' => $poliBreakdown,
            'by_poli' => $poliBreakdown,
            'demographics' => $demographics,
            'recent_visits' => $recentVisits,
        ];
    }

    public function getTransactionReport(
        string $period = '7_hari',
        string $method = 'semua',
        string $status = 'semua'
    ): array {
        $period = $this->normalizePeriod($period);
        [$startDate, $endDate] = $this->dateRangeForPeriod($period);
        $clinicCode = User::activeClinicCode();

        if (Schema::hasTable('invoices')) {
            Invoice::syncCompletedVisitsForClinic($clinicCode);
        }

        $totalPendapatan = 0;
        $totalTransaksi = 0;
        $lunasCount = 0;
        $belumLunasCount = 0;
        $methodBreakdown = [];
        $byCategory = [];
        $recentTransactions = [];

        $normalizedStatus = match (strtolower($status)) {
            'lunas', 'terverifikasi', 'paid' => 'paid',
            'menunggu', 'belum dibayar', 'unpaid' => 'unpaid',
            default => '',
        };
        $normalizedMethod = match (strtolower($method)) {
            'transfer/debit', 'transfer' => 'Transfer',
            'tunai' => 'Tunai',
            'qris' => 'QRIS',
            default => $method !== 'semua' ? $method : '',
        };

        if (Schema::hasTable('invoices')) {
            $invoices = Invoice::query()
                ->with(['visit.patient', 'visit.poli', 'latestPayment'])
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->when($normalizedStatus !== '', fn ($q) => $q->where('status', $normalizedStatus))
                ->when($normalizedMethod !== '', fn ($q) => $q->whereHas('latestPayment', fn ($pq) => $pq->where('payment_method', $normalizedMethod)))
                ->latest('id')
                ->get();

            $totalTransaksi = $invoices->count();
            $paidInvoices = $invoices->where('status', 'paid');
            $lunasCount = $paidInvoices->count();
            $belumLunasCount = max(0, $totalTransaksi - $lunasCount);
            $totalPendapatan = (int) $paidInvoices->sum('total_amount');

            if (Schema::hasTable('payments')) {
                $rawMethods = Payment::query()
                    ->whereDate('created_at', '>=', $startDate)
                    ->whereDate('created_at', '<=', $endDate)
                    ->when($normalizedMethod !== '', fn ($q) => $q->where('payment_method', $normalizedMethod))
                    ->selectRaw('payment_method, COUNT(*) as count, SUM(amount) as total')
                    ->groupBy('payment_method')
                    ->get();

                $sumMethods = max(1, (int) $rawMethods->sum('total'));
                $methodBreakdown = $rawMethods->map(function ($m) use ($sumMethods) {
                    $total = (int) $m->total;
                    $pct = (int) round(($total / $sumMethods) * 100);
                    $name = (string) ($m->payment_method ?? 'Tunai');

                    return [
                        'metode' => $name,
                        'method' => strtoupper($name),
                        'jumlah' => (int) $m->count,
                        'count' => (int) $m->count,
                        'nominal' => $total,
                        'total' => $total,
                        'persentase' => $pct,
                        'share_pct' => $pct,
                    ];
                })->all();
            }

            if ($totalPendapatan > 0) {
                $servicesTotal = (int) $paidInvoices->sum('services_amount');
                $medicinesTotal = (int) $paidInvoices->sum('medicines_amount');
                $byCategory = [
                    [
                        'kategori' => 'Layanan & Tindakan',
                        'nominal' => $servicesTotal,
                        'persen' => (int) round(($servicesTotal / $totalPendapatan) * 100),
                    ],
                    [
                        'kategori' => 'Farmasi & Obat',
                        'nominal' => $medicinesTotal,
                        'persen' => (int) round(($medicinesTotal / $totalPendapatan) * 100),
                    ],
                ];
            }

            $recentTransactions = $invoices->take(15)->map(function (Invoice $inv) {
                $isPaid = $inv->status === 'paid';
                $itemNames = collect($inv->items ?? [])->pluck('name')->filter()->take(2)->implode(', ');

                return [
                    'kode' => $inv->invoice_number,
                    'invoice_number' => $inv->invoice_number,
                    'tanggal' => $inv->created_at?->translatedFormat('j M Y') ?? '—',
                    'date' => $inv->created_at?->translatedFormat('j M Y') ?? '—',
                    'pasien' => $inv->visit?->patient?->name ?? '—',
                    'poli' => $inv->visit?->poli?->name ?? '—',
                    'layanan' => $itemNames !== '' ? $itemNames : ($inv->visit?->visit_number ?? 'Pelayanan Klinik'),
                    'metode' => $inv->latestPayment?->payment_method ?? '—',
                    'nominal' => (int) $inv->total_amount,
                    'amount' => (int) $inv->total_amount,
                    'status' => $isPaid ? 'Lunas' : 'Menunggu',
                ];
            })->all();
        }

        $rataPerTransaksi = $lunasCount > 0 ? (int) round($totalPendapatan / $lunasCount) : 0;

        return [
            'period' => $period,
            'period_meta' => $this->getPeriods()[$period],
            'method' => $method,
            'selected_method' => $method,
            'status' => $status,
            'selected_status' => $status,
            'kpis' => [
                'total_pendapatan' => $totalPendapatan,
                'total_transaksi' => $totalTransaksi,
                'jumlah_transaksi' => $totalTransaksi,
                'lunas' => $lunasCount,
                'lunas_count' => $lunasCount,
                'transaksi_lunas' => $lunasCount,
                'belum_lunas' => $belumLunasCount,
                'belum_lunas_count' => $belumLunasCount,
                'transaksi_tertunda' => $belumLunasCount,
                'piutang_pending' => $belumLunasCount,
                'rata_per_transaksi' => $rataPerTransaksi,
                'rata_transaksi' => $rataPerTransaksi,
            ],
            'method_breakdown' => $methodBreakdown,
            'by_method' => $methodBreakdown,
            'by_category' => $byCategory,
            'recent_transactions' => $recentTransactions,
            'transactions' => $recentTransactions,
        ];
    }

    public function getPharmacyReport(
        string $category = 'semua',
        string $stockStatus = 'semua',
        string $search = ''
    ): array {
        $totalObat = 0;
        $stokAman = 0;
        $stokMenipis = 0;
        $stokHabis = 0;
        $mendekatiEd = 0;
        $totalResep = 0;
        $resepSelesai = 0;
        $categories = [];
        $items = [];
        $topPrescribed = [];

        if (Schema::hasTable('medicines')) {
            $meds = Medicine::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

            $categories = $meds->pluck('category')->filter()->unique()->values()->all();
            $totalObat = $meds->count();

            $nearestExpiryByMed = Schema::hasTable('medicine_batches')
                ? MedicineBatch::query()
                    ->where('quantity', '>', 0)
                    ->whereNotNull('expiry_date')
                    ->selectRaw('medicine_id, MIN(expiry_date) as min_exp')
                    ->groupBy('medicine_id')
                    ->pluck('min_exp', 'medicine_id')
                : collect();

            $out7dByMed = Schema::hasTable('medicine_movements')
                ? MedicineMovement::query()
                    ->whereDate('created_at', '>=', Carbon::today()->subDays(6))
                    ->selectRaw('medicine_id, SUM(qty_out) as total_out')
                    ->groupBy('medicine_id')
                    ->pluck('total_out', 'medicine_id')
                : collect();

            $mapped = $meds->map(function (Medicine $med) use ($nearestExpiryByMed, $out7dByMed, &$stokAman, &$stokMenipis, &$stokHabis, &$mendekatiEd) {
                $stock = (int) $med->stock;
                $minStock = (int) $med->min_stock;
                $expRaw = $nearestExpiryByMed[$med->id] ?? null;
                $expDate = $expRaw ? Carbon::parse($expRaw) : null;
                $nearExpiry = $expDate && $expDate->lte(Carbon::today()->addDays(120));

                if ($nearExpiry) {
                    $mendekatiEd++;
                }

                if ($stock <= 0) {
                    $stokHabis++;
                    $stokMenipis++;
                    $statusLabel = 'Menipis';
                } elseif ($stock <= $minStock) {
                    $stokMenipis++;
                    $statusLabel = 'Menipis';
                } elseif ($nearExpiry) {
                    $statusLabel = 'Dekat ED';
                } else {
                    $stokAman++;
                    $statusLabel = 'Aman';
                }

                return [
                    'kode' => $med->code,
                    'nama' => $med->full_name,
                    'name' => $med->full_name,
                    'kategori' => $med->category ?: 'Umum',
                    'category' => $med->category ?: 'Umum',
                    'stok' => $stock,
                    'stock' => $stock,
                    'min_stok' => $minStock,
                    'min_stock' => $minStock,
                    'unit' => $med->unit ?: 'unit',
                    'keluar_7h' => (int) ($out7dByMed[$med->id] ?? 0),
                    'kadaluarsa' => $expDate ? $expDate->translatedFormat('j M Y') : '—',
                    'status' => $statusLabel,
                ];
            });

            $items = $mapped->filter(function (array $item) use ($category, $stockStatus, $search) {
                if ($category !== 'semua' && $item['kategori'] !== $category) {
                    return false;
                }
                if ($stockStatus !== 'semua' && $item['status'] !== $stockStatus) {
                    return false;
                }
                if ($search !== '') {
                    $q = strtolower(trim($search));

                    return str_contains(strtolower($item['kode'] . ' ' . $item['nama']), $q);
                }

                return true;
            })->values()->all();
        }

        $rxVisits = Visit::query()
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(fn (Visit $v) => ! empty($v->doctor_examination) && empty($v->doctor_examination['is_draft']) && ! empty($v->prescriptions));

        $totalResep = $rxVisits->count();
        $resepSelesai = $rxVisits->filter(fn (Visit $v) => ! is_null($v->medication_dispensed_at))->count();

        $rxCounts = [];
        $cutoff = Carbon::today()->subDays(6);
        foreach ($rxVisits as $v) {
            if ($v->visit_date && $v->visit_date->lt($cutoff)) {
                continue;
            }
            foreach ($v->prescriptions as $rx) {
                $name = trim((string) ($rx['medicine_name'] ?? ''));
                if ($name !== '') {
                    $rxCounts[$name] = ($rxCounts[$name] ?? 0) + max(1, (int) ($rx['quantity'] ?? 1));
                }
            }
        }
        arsort($rxCounts);
        $topPrescribed = collect($rxCounts)->take(5)->map(fn (int $qty, string $name) => [
            'nama' => $name,
            'keluar_7h' => $qty,
        ])->values()->all();

        $tingkatTebus = $totalResep > 0 ? round(($resepSelesai / $totalResep) * 100, 1) : 0.0;

        return [
            'stock_status' => $stockStatus,
            'selected_status' => $stockStatus,
            'category' => $category,
            'selected_category' => $category,
            'search' => $search,
            'kpis' => [
                'total_obat' => $totalObat,
                'item_obat_aktif' => $totalObat,
                'stok_aman' => $stokAman,
                'stok_menipis' => $stokMenipis,
                'stok_habis' => $stokHabis,
                'mendekati_ed' => $mendekatiEd,
                'nilai_inventori' => 0,
                'total_resep' => $totalResep,
                'total_resep_mingguan' => $totalResep,
                'resep_selesai' => $resepSelesai,
                'tingkat_tebus_persen' => $tingkatTebus,
                'tingkat_pemenuhan_persen' => $tingkatTebus,
                'resep_terlayani_persen' => $tingkatTebus,
            ],
            'categories' => $categories,
            'prescriptions_summary' => [],
            'top_prescribed' => $topPrescribed,
            'items' => $items,
            'medicines' => $items,
        ];
    }

    public function getOperationalMonitoring(string $poli = 'semua', string $status = 'semua'): array
    {
        Practitioner::syncMissingUsersForClinic(User::activeClinicCode());

        $poliList = $this->getPoliList();
        $poli = in_array($poli, $poliList, true) ? $poli : 'semua';

        $today = Carbon::today();
        $polis = Poli::query()
            ->where('is_active', true)
            ->when($poli !== 'semua', fn ($q) => $q->where('name', $poli))
            ->with(['practitioners' => fn ($q) => $q->where('practitioners.is_active', true)->orderBy('practitioners.name')])
            ->orderBy('name')
            ->get();

        $totalPoliAktif = $polis->count();
        $activePractitioners = Practitioner::query()
            ->where('is_active', true)
            ->with('polis')
            ->orderBy('name')
            ->get();
        $totalTenagaAktif = $activePractitioners->count();

        $todayQueues = Queue::query()
            ->whereDate('queue_date', $today)
            ->get();

        $antreanMenunggu = $todayQueues->whereIn('status', ['waiting', 'menunggu'])->count();
        $sedangDiperiksa = $todayQueues->whereIn('status', ['dipanggil', 'sedang_dilayani'])->count();
        $antreanSelesai = $todayQueues->whereIn('status', ['done', 'selesai'])->count();

        $waitDurations = $todayQueues->map(function (Queue $q) {
            $target = $q->called_at ?? $q->started_at;
            if ($target && $q->created_at) {
                return max(0, (int) $q->created_at->diffInMinutes($target));
            }

            return null;
        })->filter(fn ($v) => $v !== null);
        $avgWaitMinutes = $waitDurations->isNotEmpty() ? (int) round($waitDurations->avg()) : 0;

        $poliServices = $polis->map(function (Poli $p) use ($todayQueues) {
            $pQueues = $todayQueues->where('poli_id', $p->id);
            $waiting = $pQueues->whereIn('status', ['waiting', 'menunggu'])->count();
            $inExam = $pQueues->whereIn('status', ['dipanggil', 'sedang_dilayani'])->count();
            $done = $pQueues->whereIn('status', ['done', 'selesai'])->count();

            $pWaits = $pQueues->map(function (Queue $q) {
                $target = $q->called_at ?? $q->started_at;

                return ($target && $q->created_at) ? max(0, (int) $q->created_at->diffInMinutes($target)) : null;
            })->filter(fn ($v) => $v !== null);
            $poliAvgWait = $pWaits->isNotEmpty() ? (int) round($pWaits->avg()) : 0;

            $doctors = $p->practitioners->where('practitioner_type', 'dokter')->pluck('name')->implode(', ');
            $nurses = $p->practitioners->where('practitioner_type', 'perawat')->pluck('name')->implode(', ');

            return [
                'poli' => $p->name,
                'ruang' => $p->code,
                'status_poli' => $p->is_active ? 'Aktif' : 'Nonaktif',
                'status' => $p->is_active ? 'Aktif' : 'Nonaktif',
                'dokter' => $doctors !== '' ? $doctors : 'Belum ditugaskan',
                'doctor' => $doctors !== '' ? $doctors : 'Belum ditugaskan',
                'perawat' => $nurses !== '' ? $nurses : 'Perawat klinik',
                'antrean_menunggu' => $waiting,
                'sedang_diperiksa' => $inExam,
                'selesai_hari_ini' => $done,
                'visits_today' => $pQueues->count(),
                'kapasitas_persen' => min(100, $pQueues->count() * 10),
                'rata_tunggu_menit' => $poliAvgWait,
            ];
        })->all();

        $staffSchedules = $activePractitioners
            ->map(function (Practitioner $pr) {
                $poliNames = $pr->polis->pluck('name')->unique()->implode(', ');
                $firstPivot = $pr->polis->first()?->pivot;
                $shift = $firstPivot
                    ? str_replace(':', '.', substr((string) $firstPivot->start_time, 0, 5)) . '–' . str_replace(':', '.', substr((string) $firstPivot->end_time, 0, 5))
                    : 'Jam operasional';

                return [
                    'nama' => $pr->name,
                    'peran' => $pr->profession_label,
                    'poli' => $poliNames !== '' ? $poliNames : 'Semua Poli',
                    'shift' => $shift,
                    'status' => $pr->polis->isNotEmpty() ? 'Bertugas' : 'Terjadwal',
                ];
            })
            ->filter(function (array $row) use ($poli, $status) {
                if ($poli !== 'semua' && ! str_contains($row['poli'], $poli) && $row['poli'] !== 'Semua Poli') {
                    return false;
                }
                if ($status !== 'semua' && $row['status'] !== $status) {
                    return false;
                }

                return true;
            })
            ->values()
            ->all();

        $okupansi = $totalPoliAktif > 0 ? min(100, (int) round(($todayQueues->count() / max(1, $totalPoliAktif * 10)) * 100)) : 0;

        $slaMetrics = [
            [
                'tahap' => 'Pendaftaran ke Pemeriksaan',
                'status' => $avgWaitMinutes <= 20 ? 'Sesuai SLA' : 'Perlu Atensi',
                'capaian_menit' => $avgWaitMinutes,
                'target_menit' => 20,
            ],
        ];

        return [
            'poli' => $poli,
            'selected_poli' => $poli,
            'status' => $status,
            'selected_status' => $status,
            'poli_list' => $poliList,
            'kpis' => [
                'poli_aktif' => $totalPoliAktif,
                'dokter_aktif' => $activePractitioners->where('practitioner_type', 'dokter')->count(),
                'antrean_menunggu' => $antreanMenunggu,
                'antrean_berjalan' => $antreanMenunggu,
                'antrean_aktif' => $antreanMenunggu,
                'sedang_diperiksa' => $sedangDiperiksa,
                'antrean_selesai' => $antreanSelesai,
                'rata_rata_tunggu_menit' => $avgWaitMinutes,
                'sla_target_menit' => 20,
                'target_sla_menit' => 20,
                'tenaga_aktif' => $totalTenagaAktif,
                'tenaga_bertugas' => $totalTenagaAktif,
                'sla_tercapai_persen' => $avgWaitMinutes <= 20 ? 100 : 80,
                'okupansi_poli_persen' => $okupansi,
                'kepatuhan_sop_persen' => 100,
            ],
            'poli_services' => $poliServices,
            'poli_status' => $poliServices,
            'staff_schedules' => $staffSchedules,
            'schedules' => $staffSchedules,
            'sla_metrics' => $slaMetrics,
            'bottlenecks' => [],
        ];
    }

    public function formatRupiah(int|float $amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    private function normalizePeriod(string $period): string
    {
        return array_key_exists($period, $this->getPeriods()) ? $period : '7_hari';
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRangeForPeriod(string $period): array
    {
        $end = Carbon::today();
        $start = match ($period) {
            'hari_ini' => $end->copy(),
            '30_hari' => $end->copy()->subDays(29),
            default => $end->copy()->subDays(6),
        };

        return [$start, $end];
    }
}
