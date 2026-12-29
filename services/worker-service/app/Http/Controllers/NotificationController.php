<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController
{
    public function index(Request $request)
    {
        $rows = $this->mine($request)->orderBy('is_read')->orderByDesc('id')->limit(50)
            ->get(['id', 'plant_id', 'mode', 'title', 'message', 'trigger_type', 'is_read', 'created_at'])
            ->each(fn ($n) => $n->is_read = (bool) $n->is_read);

        return response()->json([
            'success' => true,
            'data' => $rows,
            'unread_count' => $this->mine($request)->where('is_read', false)->count(),
        ]);
    }

    public function read(Request $request, int $id)
    {
        abort_unless($this->mine($request)->where('id', $id)->exists(), 404);
        $this->mine($request)->where('id', $id)->update(['is_read' => true]);

        return response()->json(['success' => true]);
    }

    public function readAll(Request $request)
    {
        $this->mine($request)->where('is_read', false)->update(['is_read' => true]);

        return response()->json(['success' => true]);
    }

    public function preferences(Request $request)
    {
        $pref = DB::table('notification_preferences')->where('user_id', $request->attributes->get('user_id'))->first();

        return response()->json(['success' => true, 'data' => [
            'enable_in_app' => (bool) ($pref->enable_in_app ?? true),
            'enable_browser' => (bool) ($pref->enable_browser ?? false),
            'remind_hour' => substr($pref->remind_hour ?? '07:00', 0, 5),
        ]]);
    }

    public function updatePreferences(Request $request)
    {
        $data = $request->validate([
            'enable_in_app' => ['required', 'boolean'],
            'enable_browser' => ['required', 'boolean'],
            'remind_hour' => ['nullable', 'date_format:H:i'],
        ]);
        DB::table('notification_preferences')->updateOrInsert(
            ['user_id' => $request->attributes->get('user_id')],
            array_filter($data, fn ($v) => $v !== null),
        );

        return $this->preferences($request);
    }

    public function reminders(Request $request)
    {
        $rows = DB::table('reminders')->where('user_id', $request->attributes->get('user_id'))
            ->orderByDesc('remind_date')->limit(100)->get(['id', 'plant_id', 'mode', 'remind_date', 'status']);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    private function mine(Request $request)
    {
        return DB::table('notifications')->where('user_id', $request->attributes->get('user_id'));
    }
}
