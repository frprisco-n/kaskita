<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\Request;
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

    public function show(Member $member): View
    {
        $member->load('user');

        return view('admin.members.show', [
            'member' => $member,
        ]);
    }
}
