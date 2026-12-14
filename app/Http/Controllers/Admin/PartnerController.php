<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePartnerRequest;
use App\Http\Requests\Admin\UpdatePartnerRequest;
use App\Models\Partner;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PartnerController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of partner organizations.
     */
    public function index(): View
    {
        $partners = Partner::ordered()->get();

        return view('admin.partners.index', [
            'partners' => $partners,
        ]);
    }

    /**
     * Show the form for creating a new partner.
     */
    public function create(): View
    {
        return view('admin.partners.create');
    }

    /**
     * Store a newly created partner in storage.
     */
    public function store(StorePartnerRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $catalog = app(MediaCatalogService::class);

        DB::transaction(function () use ($request, &$validated, $catalog): void {
            if ($request->hasFile('logo')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('logo'),
                    'uploads/partners',
                    [
                        'source_type' => 'partner',
                        'title' => $validated['name'],
                        'is_public' => false,
                    ],
                    600,
                    300,
                    85
                );
                $validated['logo'] = $registered['path'];
            } elseif ($request->filled('logo')) {
                $validated['logo'] = $request->input('logo');
            }

            Partner::create($validated);
        });

        $catalog->forgetActivePathsCache();

        $returnPage = $request->input('return_page');
        if (in_array($returnPage, ['home', 'about'], true)) {
            return redirect()->route('admin.pages.edit', $returnPage)->with('success', 'Partner organization added successfully.');
        }

        return redirect()->route('admin.partners.index')->with('success', 'Partner organization added successfully.');
    }

    /**
     * Show the form for editing the specified partner.
     */
    public function edit(Partner $partner): View
    {
        return view('admin.partners.edit', [
            'partner' => $partner,
        ]);
    }

    /**
     * Update the specified partner in storage.
     */
    public function update(UpdatePartnerRequest $request, Partner $partner): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $catalog = app(MediaCatalogService::class);
        $oldLogo = null;

        DB::transaction(function () use ($request, $partner, &$validated, $catalog, &$oldLogo): void {
            if ($request->hasFile('logo')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('logo'),
                    'uploads/partners',
                    [
                        'source_type' => 'partner',
                        'title' => $validated['name'],
                        'is_public' => false,
                    ],
                    600,
                    300,
                    85
                );
                if ($partner->logo && str_starts_with($partner->logo, 'uploads/partners/')) {
                    $oldLogo = $partner->logo;
                }
                $validated['logo'] = $registered['path'];
            } elseif ($request->filled('logo')) {
                $validated['logo'] = $request->input('logo');
            } else {
                unset($validated['logo']);
            }

            $partner->update($validated);
        });

        if ($oldLogo) {
            $catalog->deleteFileIfUnreferenced($oldLogo, 'uploads/partners/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.partners.index')->with('success', 'Partner organization updated successfully.');
    }

    /**
     * Remove the specified partner from storage.
     */
    public function destroy(Request $request, Partner $partner): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $logo = $partner->logo;

        DB::transaction(function () use ($partner): void {
            $partner->delete();
        });

        if ($logo && str_starts_with($logo, 'uploads/partners/')) {
            $catalog->deleteFileIfUnreferenced($logo, 'uploads/partners/');
        }
        $catalog->forgetActivePathsCache();

        $returnPage = $request->input('return_page');
        if (in_array($returnPage, ['home', 'about'], true)) {
            return redirect()->route('admin.pages.edit', $returnPage)->with('success', 'Partner organization deleted successfully.');
        }

        return redirect()->route('admin.partners.index')->with('success', 'Partner organization deleted successfully.');
    }

    /**
     * Toggle the active status of the specified partner.
     */
    public function toggleActive(Partner $partner): RedirectResponse
    {
        $partner->is_active = ! $partner->is_active;
        $partner->save();

        $status = $partner->is_active ? 'visible' : 'hidden';

        return redirect()->back()->with('success', "Partner is now {$status}.");
    }
}
