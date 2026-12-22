<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ClinicService extends Model
{
    use BelongsToClinic, HasFactory;

    public const CATEGORIES = [
        'Pemeriksaan Awal' => 'Pemeriksaan Awal (Perawat)',
        'Konsultasi' => 'Konsultasi Dokter',
        'Tindakan Medis' => 'Tindakan & Prosedur Medis',
        'Administrasi & Lainnya' => 'Administrasi & Layanan Tambahan',
    ];

    public const DEFAULT_CATALOG = [
        [
            'code' => 'SRV-001',
            'name' => 'Pemeriksaan awal',
            'category' => 'Pemeriksaan Awal',
            'icd9_code' => null,
            'price' => 20000,
            'description' => 'Asesmen awal & pengukuran tanda vital oleh perawat.',
        ],
        [
            'code' => 'SRV-002',
            'name' => 'Konsultasi Medis & KIE',
            'category' => 'Konsultasi',
            'icd9_code' => '89.03',
            'price' => 80000,
            'description' => 'Konsultasi dokter umum, pemeriksaan fisik, dan edukasi pasien.',
        ],
        [
            'code' => 'SRV-003',
            'name' => 'Pemeriksaan Fisik Lanjutan',
            'category' => 'Tindakan Medis',
            'icd9_code' => '89.7',
            'price' => 35000,
            'description' => 'Pemeriksaan fisik terarah atau evaluasi lanjutan.',
        ],
        [
            'code' => 'SRV-004',
            'name' => 'Nebulisasi',
            'category' => 'Tindakan Medis',
            'icd9_code' => '93.94',
            'price' => 35000,
            'description' => 'Terapi inhalasi uap pernapasan.',
        ],
        [
            'code' => 'SRV-005',
            'name' => 'Perawatan Luka Sederhana',
            'category' => 'Tindakan Medis',
            'icd9_code' => '93.57',
            'price' => 35000,
            'description' => 'Pembersihan dan balut luka ringan.',
        ],
        [
            'code' => 'SRV-006',
            'name' => 'Injeksi Intramuskular',
            'category' => 'Tindakan Medis',
            'icd9_code' => '99.29',
            'price' => 35000,
            'description' => 'Tindakan penyuntikan obat intramuskular.',
        ],
        [
            'code' => 'SRV-007',
            'name' => 'Pemeriksaan GDS Point of Care',
            'category' => 'Tindakan Medis',
            'icd9_code' => '90.59',
            'price' => 35000,
            'description' => 'Cek gula darah sewaktu cepat di ruang periksa.',
        ],
        [
            'code' => 'SRV-008',
            'name' => 'Ekstraksi Cerumen',
            'category' => 'Tindakan Medis',
            'icd9_code' => '96.52',
            'price' => 35000,
            'description' => 'Pembersihan serumen telinga.',
        ],
        [
            'code' => 'SRV-009',
            'name' => 'Surat Keterangan Dokter',
            'category' => 'Administrasi & Lainnya',
            'icd9_code' => null,
            'price' => 15000,
            'description' => 'Penerbitan surat keterangan sehat atau sakit.',
        ],
    ];

    protected $fillable = [
        'klinik_id',
        'code',
        'name',
        'category',
        'icd9_code',
        'price',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getFormattedPriceAttribute(): string
    {
        return 'Rp' . number_format((float) $this->price, 0, ',', '.');
    }

    public function getDotPriceAttribute(): string
    {
        return number_format((float) $this->price, 0, ',', '.');
    }

    public static function seedDefaultsForClinic(string $klinikId): void
    {
        if (! Schema::hasTable('clinic_services') || trim($klinikId) === '') {
            return;
        }

        foreach (self::DEFAULT_CATALOG as $row) {
            static::withoutClinicScope()->firstOrCreate(
                [
                    'klinik_id' => $klinikId,
                    'code' => $row['code'],
                ],
                [
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'icd9_code' => $row['icd9_code'],
                    'price' => $row['price'],
                    'description' => $row['description'],
                    'is_active' => true,
                ]
            );
        }
    }

    public static function nextCodeForClinic(string $klinikId): string
    {
        $codes = static::withoutClinicScope()
            ->where('klinik_id', $klinikId)
            ->pluck('code');

        $max = 0;
        foreach ($codes as $code) {
            if (preg_match('/^SRV-(\d+)$/i', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return sprintf('SRV-%03d', $max + 1);
    }
}
