<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClinicServiceRequest;
use App\Models\ClinicService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClinicServiceController extends Controller
{
    public function index(Request $request): View
    {
        $klinikId = (string) auth()->user()->clinicCode();
        if (! ClinicService::withoutClinicScope()->where('klinik_id', $klinikId)->exists()) {
            ClinicService::seedDefaultsForClinic($klinikId);
        }

        $search = trim((string) $request->query('search', ''));
        $category = (string) $request->query('category', '');
        $status = (string) $request->query('status', '');

        $query = ClinicService::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('icd9_code', 'like', "%{$search}%");
            });
        }

        if ($category !== '' && array_key_exists($category, ClinicService::CATEGORIES)) {
            $query->where('category', $category);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $services = $query
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $activePrices = ClinicService::where('is_active', true);
        $minPrice = (int) ($activePrices->min('price') ?? 0);
        $maxPrice = (int) ((clone $activePrices)->max('price') ?? 0);

        $stats = [
            'total' => ClinicService::count(),
            'active' => ClinicService::where('is_active', true)->count(),
            'inactive' => ClinicService::where('is_active', false)->count(),
            'price_range' => ClinicService::where('is_active', true)->exists()
                ? 'Rp' . number_format($minPrice, 0, ',', '.') . ' – Rp' . number_format($maxPrice, 0, ',', '.')
                : '—',
        ];

        $categories = ClinicService::CATEGORIES;

        return view('services.index', compact(
            'services',
            'stats',
            'categories',
            'search',
            'category',
            'status'
        ));
    }

    public function create(): View
    {
        $categories = ClinicService::CATEGORIES;
        $suggestedCode = ClinicService::nextCodeForClinic((string) auth()->user()->clinicCode());

        return view('services.create', compact('categories', 'suggestedCode'));
    }

    public function store(StoreClinicServiceRequest $request): RedirectResponse
    {
        $service = ClinicService::create($request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', "Tarif layanan '{$service->name}' ({$service->formatted_price}) berhasil ditambahkan.");
    }

    public function edit(ClinicService $service): View
    {
        $categories = ClinicService::CATEGORIES;

        return view('services.edit', compact('service', 'categories'));
    }

    public function update(StoreClinicServiceRequest $request, ClinicService $service): RedirectResponse
    {
        $service->update($request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', "Tarif layanan '{$service->name}' berhasil diperbarui menjadi {$service->formatted_price}.");
    }

    public function toggleStatus(ClinicService $service): RedirectResponse
    {
        $service->update(['is_active' => ! $service->is_active]);
        $label = $service->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Tarif layanan '{$service->name}' berhasil {$label}.");
    }

    public function destroy(ClinicService $service): RedirectResponse
    {
        $name = $service->name;
        $service->delete();

        return redirect()
            ->route('services.index')
            ->with('success', "Tarif layanan '{$name}' berhasil dihapus.");
    }
}
