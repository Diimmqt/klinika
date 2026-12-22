<?php

namespace App\Http\Requests;

use App\Models\ClinicService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('admin_klinik');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $service = $this->route('service');
        $klinikId = $service?->klinik_id ?: $this->user()->clinicCode();

        return [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9\-]+$/',
                Rule::unique('clinic_services', 'code')->where('klinik_id', $klinikId)->ignore($service),
            ],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_keys(ClinicService::CATEGORIES))],
            'icd9_code' => ['nullable', 'string', 'max:20'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'kode layanan',
            'name' => 'nama layanan',
            'category' => 'kategori layanan',
            'icd9_code' => 'kode ICD-9-CM',
            'price' => 'harga tarif',
            'description' => 'keterangan',
            'is_active' => 'status layanan',
        ];
    }

    protected function prepareForValidation(): void
    {
        $rawPrice = trim((string) $this->input('price', ''));
        $withoutPrefix = trim((string) preg_replace('/^[Rr][Pp]\s*/', '', $rawPrice));
        $cleanPrice = str_replace('.', '', $withoutPrefix);

        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'category' => trim((string) $this->input('category')),
            'icd9_code' => $this->filled('icd9_code') ? trim((string) $this->input('icd9_code')) : null,
            'price' => $cleanPrice,
            'description' => $this->filled('description') ? trim((string) $this->input('description')) : null,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }
}
