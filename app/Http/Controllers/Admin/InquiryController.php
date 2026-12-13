<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateInquiryStatusRequest;
use App\Models\PartnerEnquiry;
use App\Models\VolunteerApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InquiryController extends Controller
{
    /**
     * Display a listing of volunteer applications and partner enquiries.
     */
    public function index(Request $request): View
    {
        $tab = $request->query('tab', 'volunteers');
        $status = $request->query('status', 'all');
        $search = $request->query('q');

        // Volunteers query
        $volunteersQuery = VolunteerApplication::latest();
        if ($status !== 'all' && in_array($status, ['pending', 'reviewed', 'contacted'])) {
            $volunteersQuery->where('status', $status);
        }
        if ($search) {
            $volunteersQuery->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('skills', 'like', "%{$search}%");
            });
        }
        $volunteers = $volunteersQuery->paginate(15, ['*'], 'volunteers_page')->withQueryString();

        // Partners query
        $partnersQuery = PartnerEnquiry::latest();
        if ($status !== 'all' && in_array($status, ['pending', 'reviewed', 'contacted'])) {
            $partnersQuery->where('status', $status);
        }
        if ($search) {
            $partnersQuery->where(function ($q) use ($search) {
                $q->where('organization_name', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }
        $partners = $partnersQuery->paginate(15, ['*'], 'partners_page')->withQueryString();

        // Pending & total counts aggregated into single query per inquiry type
        $volunteerCounts = VolunteerApplication::selectRaw(
            'COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count',
            ['pending']
        )->first();
        $partnerCounts = PartnerEnquiry::selectRaw(
            'COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count',
            ['pending']
        )->first();

        $pendingVolunteersCount = (int) ($volunteerCounts->pending_count ?? 0);
        $pendingPartnersCount = (int) ($partnerCounts->pending_count ?? 0);
        $totalVolunteersCount = (int) ($volunteerCounts->total_count ?? 0);
        $totalPartnersCount = (int) ($partnerCounts->total_count ?? 0);

        return view('admin.inquiries.index', compact(
            'volunteers',
            'partners',
            'tab',
            'status',
            'search',
            'pendingVolunteersCount',
            'pendingPartnersCount',
            'totalVolunteersCount',
            'totalPartnersCount'
        ));
    }

    /**
     * Update the status of a volunteer application.
     */
    public function updateVolunteerStatus(UpdateInquiryStatusRequest $request, VolunteerApplication $volunteer): RedirectResponse
    {
        $validated = $request->validated();

        $volunteer->update(['status' => $validated['status']]);

        return back()->with('success', "Status updated to {$validated['status']} for {$volunteer->full_name}.");
    }

    /**
     * Delete a volunteer application.
     */
    public function destroyVolunteer(VolunteerApplication $volunteer): RedirectResponse
    {
        $name = $volunteer->full_name;
        $volunteer->delete();

        return back()->with('success', "Volunteer application for {$name} deleted successfully.");
    }

    /**
     * Update the status of a partner enquiry.
     */
    public function updatePartnerStatus(UpdateInquiryStatusRequest $request, PartnerEnquiry $partner): RedirectResponse
    {
        $validated = $request->validated();

        $partner->update(['status' => $validated['status']]);

        return back()->with('success', "Status updated to {$validated['status']} for {$partner->organization_name}.");
    }

    /**
     * Delete a partner enquiry.
     */
    public function destroyPartner(PartnerEnquiry $partner): RedirectResponse
    {
        $org = $partner->organization_name;
        $partner->delete();

        return back()->with('success', "Partner enquiry for {$org} deleted successfully.");
    }
}
