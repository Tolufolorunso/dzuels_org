<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTeamMemberRequest;
use App\Http\Requests\Admin\UpdateTeamMemberRequest;
use App\Models\TeamMember;
use App\Services\ImageOptimizerService;
use App\Services\MediaCatalogService;
use App\Support\SafeMediaPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TeamMemberController extends Controller
{
    public function __construct(
        protected ImageOptimizerService $optimizer
    ) {}

    /**
     * Display a listing of team members.
     */
    public function index(Request $request): View
    {
        $group = $request->query('group');

        $query = TeamMember::ordered();
        if ($group && in_array($group, ['trustee', 'management', 'advisor'], true)) {
            $query->byGroup($group);
        }
        $members = $query->get();

        $rawCounts = TeamMember::selectRaw('`group`, COUNT(*) as total')->groupBy('group')->pluck('total', 'group');
        $groupCounts = [
            'all' => (int) $rawCounts->sum(),
            'trustee' => (int) ($rawCounts->get('trustee') ?? 0),
            'management' => (int) ($rawCounts->get('management') ?? 0),
            'advisor' => (int) ($rawCounts->get('advisor') ?? 0),
        ];

        return view('admin.team.index', [
            'members' => $members,
            'currentGroup' => $group,
            'groupCounts' => $groupCounts,
        ]);
    }

    /**
     * Show the form for creating a new team member.
     */
    public function create(): View
    {
        return view('admin.team.create');
    }

    /**
     * Store a newly created team member in storage.
     */
    public function store(StoreTeamMemberRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $catalog = app(MediaCatalogService::class);

        DB::transaction(function () use ($request, &$validated, $catalog): void {
            if ($request->hasFile('photo')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('photo'),
                    'uploads/team',
                    [
                        'source_type' => 'team',
                        'title' => $validated['name'],
                        'is_public' => false,
                    ],
                    800,
                    800
                );
                $validated['photo'] = $registered['path'];
            } elseif ($request->filled('photo')) {
                $validated['photo'] = $request->input('photo');
            } else {
                $validated['photo'] = null;
            }

            TeamMember::create($validated);
        });

        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.team.index')->with('success', 'Team member added successfully.');
    }

    /**
     * Show the form for editing the specified team member.
     */
    public function edit(TeamMember $team): View
    {
        return view('admin.team.edit', [
            'member' => $team,
        ]);
    }

    /**
     * Update the specified team member in storage.
     */
    public function update(UpdateTeamMemberRequest $request, TeamMember $team): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $catalog = app(MediaCatalogService::class);
        $oldPhotoToDelete = null;

        DB::transaction(function () use ($request, $team, &$validated, $catalog, &$oldPhotoToDelete): void {
            if ($request->hasFile('photo')) {
                $registered = $catalog->optimizeAndRegister(
                    $request->file('photo'),
                    'uploads/team',
                    [
                        'source_type' => 'team',
                        'title' => $validated['name'],
                        'is_public' => false,
                    ],
                    800,
                    800
                );

                if ($team->photo && SafeMediaPath::resolvePublicFile($team->photo, ['uploads/team'])) {
                    $oldPhotoToDelete = $team->photo;
                }

                $validated['photo'] = $registered['path'];
            } elseif ($request->filled('photo')) {
                $newPhoto = $request->input('photo');
                if ($team->photo && $team->photo !== $newPhoto && SafeMediaPath::resolvePublicFile($team->photo, ['uploads/team'])) {
                    $oldPhotoToDelete = $team->photo;
                }
                $validated['photo'] = $newPhoto;
            } elseif ($request->boolean('remove_photo') || ($request->has('photo') && $request->input('photo') === null)) {
                if ($team->photo && SafeMediaPath::resolvePublicFile($team->photo, ['uploads/team'])) {
                    $oldPhotoToDelete = $team->photo;
                }
                $validated['photo'] = null;
            } else {
                unset($validated['photo']);
            }

            $team->update($validated);
        });

        if ($oldPhotoToDelete) {
            $catalog->deleteFileIfUnreferenced($oldPhotoToDelete, 'uploads/team/');
        }
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.team.index')->with('success', 'Team member updated successfully.');
    }

    /**
     * Remove the specified team member from storage.
     */
    public function destroy(TeamMember $team): RedirectResponse
    {
        $catalog = app(MediaCatalogService::class);
        $photo = $team->photo;

        DB::transaction(function () use ($team): void {
            $team->delete();
        });

        $catalog->deleteFileIfUnreferenced($photo, 'uploads/team/');
        $catalog->forgetActivePathsCache();

        return redirect()->route('admin.team.index')->with('success', 'Team member deleted successfully.');
    }

    /**
     * Toggle the active status of the specified team member.
     */
    public function toggleActive(TeamMember $team): RedirectResponse
    {
        $team->is_active = ! $team->is_active;
        $team->save();

        $status = $team->is_active ? 'visible' : 'hidden';

        return redirect()->back()->with('success', "Team member is now {$status}.");
    }
}
