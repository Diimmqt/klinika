<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePoliRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $poli = $this->route('poli');
        $klinikId = $poli?->klinik_id ?: User::activeClinicCode();

        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('polis', 'code')->where('klinik_id', $klinikId)->ignore($poli)],
            'name' => ['required', 'string', 'max:120'],
            'queue_prefix' => ['required', 'string', 'max:5', 'alpha_num', Rule::unique('polis', 'queue_prefix')->where('klinik_id', $klinikId)->ignore($poli)],
            'satusehat_location_id' => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'kode poli',
            'name' => 'nama poli',
            'queue_prefix' => 'kode antrean',
            'satusehat_location_id' => 'ID Lokasi SATUSEHAT',
            'is_active' => 'status',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'queue_prefix' => strtoupper(trim((string) $this->input('queue_prefix'))),
            'satusehat_location_id' => $this->filled('satusehat_location_id')
                ? trim((string) $this->input('satusehat_location_id'))
                : null,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }
}

