<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVisitRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $klinikId = auth()->check() ? User::activeClinicCode() : null;

        return [
            'patient_id' => [
                'required',
                $klinikId
                    ? Rule::exists('patients', 'id')->where('klinik_id', $klinikId)
                    : 'exists:patients,id',
            ],
            'poli_id' => [
                'required',
                $klinikId
                    ? Rule::exists('polis', 'id')->where('klinik_id', $klinikId)
                    : 'exists:polis,id',
            ],
            'practitioner_id' => [
                'nullable',
                $klinikId
                    ? Rule::exists('practitioners', 'id')->where('klinik_id', $klinikId)
                    : 'exists:practitioners,id',
            ],
            'visit_date' => [
                'required',
                'date',
            ],
            'complaint' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'patient_id' => 'Pasien',
            'poli_id' => 'Poli Tujuan',
            'practitioner_id' => 'Dokter Tujuan',
            'visit_date' => 'Tanggal Kunjungan',
            'complaint' => 'Keluhan Pasien',
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_id.required' => 'Pilih pasien yang terdaftar terlebih dahulu.',
            'patient_id.exists' => 'Data pasien yang dipilih tidak ditemukan di sistem.',
            'poli_id.required' => 'Poli tujuan pelayanan wajib dipilih.',
            'poli_id.exists' => 'Poli tujuan tidak valid.',
            'practitioner_id.exists' => 'Dokter tujuan tidak ditemukan di klinik ini.',
            'visit_date.required' => 'Tanggal kunjungan wajib diisi.',
            'visit_date.date' => 'Format tanggal kunjungan tidak valid.',
        ];
    }
}
