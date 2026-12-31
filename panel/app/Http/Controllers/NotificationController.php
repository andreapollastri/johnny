<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The bell: what Johnny told this account. Admins hear about the server; users, about the
 * buckets assigned to them.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications', [
            'notifications' => $request->user()->notifications()->latest()->paginate(30),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /** Open one: it is read, and its page opens. */
    public function show(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Only pages of this panel, by path ("/buckets/media", never "//elsewhere") or by its whole
        // address: a notification never sends anyone elsewhere.
        $here = is_string($url) && (preg_match('~^/(?![/\\\\])~', $url) || str_starts_with($url, rtrim((string) config('app.url'), '/').'/'));

        return $here ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('status', 'All read.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->user()->notifications()->whereNotNull('read_at')->delete();

        return redirect()->route('notifications.index')->with('status', 'Read notifications cleared.');
    }
}
