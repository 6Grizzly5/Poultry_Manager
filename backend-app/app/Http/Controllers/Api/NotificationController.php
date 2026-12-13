<?php
namespace App\Http\Controllers\Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class NotificationController
{
    public function index(Request $r): JsonResponse
    {
        $items = $r->user()->notifications()->latest()->limit(30)->get()->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read' => $n->read_at !== null, 'created_at' => $n->created_at]);
        return response()->json(['data' => $items, 'unread' => $r->user()->unreadNotifications()->count()]);
    }
    public function readAll(Request $r): JsonResponse { $r->user()->unreadNotifications->markAsRead(); return response()->json(['data' => ['unread' => 0]]); }
}
