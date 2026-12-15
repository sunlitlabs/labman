<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use App\Support\Nav;

/** The overview page under Settings: what needs attention, then every Settings page. */
class AdminController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $admin = Access::isAdmin($user);

        // From the same list as the tabs, so they can never disagree. Only Settings' own pages: the other
        // sections have their place in the menu. The Overview itself is not listed.
        $section = collect(Nav::sections($user))->firstWhere('key', 'settings');
        $items = array_values(array_filter($section['items'] ?? [], fn (array $i) => $i['route'] !== 'admin.index'));

        return view('admin.index', [
            'items' => $items,
            'admin' => $admin,
            'pending' => $admin ? User::query()->where('status', User::STATUS_PENDING)->count() : 0,
        ]);
    }
}
