<?php

namespace App\Http\Controllers;

use App\Models\ProjectApiSnapshot;
use App\Models\User;
use App\Models\UserProject;
use App\Services\MediaKernelsClient;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminUserController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            function (Request $request, Closure $next) {
                $response = $next($request);
                $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
                $response->headers->set('Pragma', 'no-cache');
                return $response;
            },
        ];
    }

    /**
     * Resolve available projects from live API with snapshot/default fallback when offline.
     */
    private function resolveAvailableProjects(MediaKernelsClient $mk): array
    {
        try {
            $rawProjects = $mk->listProjects(0, 100);
            $projects = is_array($rawProjects) ? array_values($rawProjects) : [];
            if (!empty($projects)) {
                return $projects;
            }
        } catch (\Throwable $e) {
            // Fallback below
        }

        $snap = ProjectApiSnapshot::findLatestSnapshot(0, 'all', 'system_project_list');
        if ($snap && !empty($snap->payload)) {
            $decoded = json_decode((string) $snap->payload, true);
            $items = is_array($decoded) ? ($decoded['data'] ?? $decoded) : [];
            if (is_array($items) && !empty($items)) {
                return array_values($items);
            }
        }

        return [
            [
                'id'           => 16978,
                'name'         => 'Prabowo',
                'project_name' => 'Prabowo',
            ],
        ];
    }

    /**
     * Display list of all users
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        $users = User::with('projectAssignments')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'search'));
    }

    /**
     * Show form to create new user
     */
    public function create(MediaKernelsClient $mk)
    {
        $projects = $this->resolveAvailableProjects($mk);

        return view('admin.users.create', compact('projects'));
    }

    /**
     * Store new user
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255|alpha_dash',
            'email'       => 'required|email|unique:users,email|ends_with:@smadiment.com',
            'password'    => 'required|string|min:8|max:128',
            'projects'    => 'required|array|min:1',
            'projects.*'  => 'required|integer',
            'access_type' => 'nullable|in:trial,permanent',
            'trial_days'  => 'nullable|integer|min:1|max:3650',
            'notice_days' => 'nullable|integer|in:1,7,30',
        ], [
            'email.ends_with'  => 'Email must be in format: username@smadiment.com',
            'name.alpha_dash'  => 'Username can only contain letters, numbers, dashes and underscores',
            'password.min'     => 'Password must be at least 8 characters.',
        ]);

        $plainPassword = $validated['password'];
        $accessType = $request->input('access_type', $request->filled('trial_days') ? 'trial' : 'permanent');

        $trialEndsAt = null;
        if ($accessType === 'trial' && $request->filled('trial_days')) {
            $trialEndsAt = now()->addDays($request->integer('trial_days'));
        }

        $user = User::create([
            'name'                   => $validated['name'],
            'email'                  => Str::lower($validated['email']),
            'password'               => Hash::make($plainPassword),
            'trial_ends_at'          => $trialEndsAt,
            'subscription_notice_at' => ($trialEndsAt && $request->filled('notice_days'))
                ? $trialEndsAt->copy()->subDays($request->integer('notice_days'))
                : null,
        ]);

        foreach (array_unique($validated['projects']) as $projectId) {
            UserProject::create([
                'user_id'    => $user->id,
                'project_id' => (int) $projectId,
            ]);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User created successfully!')
            ->with('generated_password', $plainPassword)
            ->with('user_email', $user->email);
    }

    /**
     * Show edit form
     */
    public function edit(User $user, MediaKernelsClient $mk)
    {
        $projects = $this->resolveAvailableProjects($mk);
        $assignedProjectIds = $user->assignedProjectIds();

        return view('admin.users.edit', compact('user', 'projects', 'assignedProjectIds'));
    }

    /**
     * Update user
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:255|alpha_dash',
            'email'          => 'required|email|unique:users,email,' . $user->id . '|ends_with:@smadiment.com',
            'projects'       => 'required|array|min:1',
            'projects.*'     => 'required|integer',
            'reset_password' => 'nullable|boolean',
            'password'       => 'nullable|string|min:8|max:128',
            'access_type'    => 'nullable|in:trial,permanent',
            'trial_ends_at'  => 'nullable|date',
            'notice_days'    => 'nullable|integer|in:1,7,30',
        ], [
            'email.ends_with' => 'Email must be in format: username@smadiment.com',
            'name.alpha_dash' => 'Username can only contain letters, numbers, dashes and underscores',
            'password.min'    => 'Password must be at least 8 characters.',
        ]);

        $accessType = $request->input('access_type', $request->filled('trial_ends_at') ? 'trial' : 'permanent');
        $trialEndsAt = ($accessType === 'trial' && $request->filled('trial_ends_at'))
            ? Carbon::parse($request->input('trial_ends_at'))
            : null;

        $user->update([
            'name'                   => $validated['name'],
            'email'                  => Str::lower($validated['email']),
            'trial_ends_at'          => $trialEndsAt,
            'subscription_notice_at' => ($trialEndsAt && $request->filled('notice_days'))
                ? $trialEndsAt->copy()->subDays($request->integer('notice_days'))
                : null,
        ]);

        // Use exact password from form (if reset requested) so preview and DB always match, or CSPRNG fallback
        $newPassword = null;
        if ($request->boolean('reset_password')) {
            $newPassword = $request->filled('password')
                ? (string) $validated['password']
                : Str::password(14, symbols: false);

            $user->update([
                'password' => Hash::make($newPassword),
            ]);
        }

        UserProject::where('user_id', $user->id)->delete();

        foreach (array_unique($validated['projects']) as $projectId) {
            UserProject::create([
                'user_id'    => $user->id,
                'project_id' => (int) $projectId,
            ]);
        }

        $redirect = redirect()->route('admin.users.index')->with('success', 'User updated successfully!');

        if ($newPassword) {
            $redirect->with('generated_password', $newPassword)
                     ->with('user_email', $user->email);
        }

        return $redirect;
    }

    /**
     * Delete user
     */
    public function destroy(User $user)
    {
        $userName = $user->name;
        $user->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User '{$userName}' has been deleted.");
    }
}
