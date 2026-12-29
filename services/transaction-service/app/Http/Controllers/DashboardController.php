<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request)
    {
        $plants = Plant::with('schedules')->where('user_id', $request->attributes->get('user_id'))->orderBy('id')->get();
        $tasks = $plants->flatMap(fn (Plant $p) => $p->schedules->map->toApi($p))->sortBy('next_date');
        $due = $tasks->whereIn('status', ['overdue', 'due-today']);

        return response()->json(['success' => true, 'data' => [
            'stats' => [
                'total_plants' => $plants->count(),
                'need_watering' => $due->where('mode', 'watering')->count(),
                'need_fertilizing' => $due->where('mode', 'fertilizing')->count(),
                'completed_today' => $tasks->where('status', 'completed')->count(),
            ],
            'today_tasks' => $due->values(),
            'upcoming_tasks' => $tasks->where('status', 'upcoming')->take(6)->values(),
            'plants' => $plants->take(4)->map->toApi()->values(),
        ]]);
    }
}
