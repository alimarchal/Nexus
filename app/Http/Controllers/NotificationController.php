<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * The top bar bell (issue #287): unread count and latest notifications as JSON, open one (marks it read and goes to
 * the form), mark all read, and a full list filtered by read or unread.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['unread', 'read'], true) ? (string) $request->query('filter') : 'all';

        $notifications = $request->user()->notifications()
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($filter === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->paginate(25)
            ->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'filter' => $filter,
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->limit(10)->get()->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? 'Update',
                'message' => $notification->data['message'] ?? '',
                'request_number' => $notification->data['request_number'] ?? null,
                'customer_name' => $notification->data['customer_name'] ?? null,
                'actor_name' => $notification->data['actor_name'] ?? null,
                'reason' => $notification->data['reason'] ?? null,
                'ago' => $notification->created_at?->diffForHumans(),
                'read' => $notification->read_at !== null,
                'url' => route('notifications.open', $notification->id),
            ])->values(),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        return redirect()->to((string) ($found->data['url'] ?? route('notifications.index')));
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back()->with('success', 'All notifications are marked as read.');
    }
}
