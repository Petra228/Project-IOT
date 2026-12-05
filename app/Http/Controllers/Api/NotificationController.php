<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $limit = (int) config('aeromonitor.notifications_limit', 20);

        $notifications = $user->unreadNotifications()
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function ($notification): array {
                $data = is_array($notification->data) ? $notification->data : [];

                return [
                    'id' => $notification->id,
                    'title' => $data['title'] ?? 'Alert',
                    'message' => $data['message'] ?? '',
                    'deviceName' => $data['device_name'] ?? '',
                    'targetUrl' => $data['target_url'] ?? '/alerts',
                    'read' => $notification->read_at !== null,
                    'createdAtHuman' => $notification->created_at?->diffForHumans() ?? '',
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'unreadCount' => $user->unreadNotifications()->count(),
            'items' => $notifications,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->unreadNotifications->markAsRead();

        return response()->json([
            'ok' => true,
            'unreadCount' => 0,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $notification = $user->notifications()->where('id', $id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $data = is_array($notification->data) ? $notification->data : [];

        return response()->json([
            'ok' => true,
            'unreadCount' => $user->unreadNotifications()->count(),
            'targetUrl' => $data['target_url'] ?? '/alerts',
        ]);
    }
}
