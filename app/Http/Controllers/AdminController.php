<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Support\Access;
use App\Support\Nav;

/** The overview page under Settings: what needs attention, then every page of Servers, Network, Deployments and Settings. */
class AdminController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $admin = Access::isAdmin($user);

        // One source for the top bar, the tabs and this page, so they can never disagree. The Overview itself is not listed.
        $groups = collect(Nav::sections($user))
            ->filter(fn (array $s) => $s['items'] !== [])
            ->map(fn (array $s) => ['title' => $s['title'], 'items' => array_values(array_filter($s['items'], fn (array $i) => $i['route'] !== 'admin.index'))])
            ->filter(fn (array $s) => $s['items'] !== [])
            ->values()->all();

        return view('admin.index', [
            'groups' => $groups,
            'admin' => $admin,
            'pending' => $admin ? User::query()->where('status', User::STATUS_PENDING)->count() : 0,
            'counts' => ['servers' => Server::count(), 'services' => Service::count(), 'users' => Access::allows($user, 'users') ? User::count() : null],
        ]);
    }
}
