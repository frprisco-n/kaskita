<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMemberRequest;
use App\Http\Requests\Admin\UpdateMemberRequest;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Request $request): View
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'active', 'inactive'], true)
            ? $rawStatus
            : 'all';

        $escapedSearch = addcslashes($search, '%_\\');

        $members = Member::query()
            ->with('user')
            ->when($status !== 'all', function ($query) use ($status) {
                $query->where('membership_status', $status);
            })
            ->when($search !== '', function ($query) use ($escapedSearch) {
                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('member_number', 'like', "%{$escapedSearch}%")
                        ->orWhereHas('user', function ($userQuery) use ($escapedSearch) {
                            $userQuery->where('name', 'like', "%{$escapedSearch}%")
                                ->orWhere('email', 'like', "%{$escapedSearch}%");
                        });
                });
            })
            ->orderBy('member_number')
            ->paginate(10)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== 'all' ? $status : null,
            ], fn (?string $value): bool => $value !== null));

        return view('admin.members.index', [
            'members' => $members,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('admin.members.create');
    }

    public function store(StoreMemberRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $member = DB::transaction(function () use ($validated): Member {
            $user = new User;
            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'member',
                'is_active' => true,
            ])->save();

            return Member::create([
                'user_id' => $user->id,
                'member_number' => $validated['member_number'],
                'membership_status' => 'active',
                'joined_at' => $validated['joined_at'],
                'left_at' => null,
            ]);
        });

        return redirect()
            ->route('admin.members.show', $member)
            ->with('status', 'Anggota baru berhasil ditambahkan.');
    }

    public function show(Member $member): View
    {
        $member->load('user');

        return view('admin.members.show', [
            'member' => $member,
        ]);
    }

    public function edit(Member $member): View
    {
        $member->load('user');

        return view('admin.members.edit', [
            'member' => $member,
        ]);
    }

    public function update(UpdateMemberRequest $request, Member $member): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($member, $validated): void {
            $userData = [
                'name' => $validated['name'],
                'email' => $validated['email'],
            ];

            if (filled($validated['password'] ?? null)) {
                $userData['password'] = $validated['password'];
            }

            $member->user->fill($userData)->save();

            $member->update([
                'member_number' => $validated['member_number'],
                'joined_at' => $validated['joined_at'],
            ]);
        });

        return redirect()
            ->route('admin.members.show', $member)
            ->with('status', 'Data anggota berhasil diperbarui.');
    }

    public function deactivate(Member $member): RedirectResponse
    {
        $member->load('user');

        abort_unless($member->user->role === 'member', 403);

        if ($member->membership_status === 'inactive' && ! $member->user->is_active) {
            return redirect()
                ->route('admin.members.show', $member)
                ->with('error', 'Anggota ini sudah berstatus tidak aktif.');
        }

        DB::transaction(function () use ($member): void {
            $member->update([
                'membership_status' => 'inactive',
                'left_at' => $member->left_at ?? now()->toDateString(),
            ]);

            $member->user->forceFill([
                'is_active' => false,
                'remember_token' => null,
            ])->save();
        });

        return redirect()
            ->route('admin.members.show', $member)
            ->with('status', 'Anggota berhasil dinonaktifkan.');
    }

    public function activate(Member $member): RedirectResponse
    {
        $member->load('user');

        abort_unless($member->user->role === 'member', 403);

        if ($member->membership_status === 'active' && $member->user->is_active) {
            return redirect()
                ->route('admin.members.show', $member)
                ->with('error', 'Anggota ini sudah berstatus aktif.');
        }

        DB::transaction(function () use ($member): void {
            $member->update([
                'membership_status' => 'active',
                'left_at' => null,
            ]);

            $member->user->forceFill([
                'is_active' => true,
            ])->save();
        });

        return redirect()
            ->route('admin.members.show', $member)
            ->with('status', 'Anggota berhasil diaktifkan kembali.');
    }
}
