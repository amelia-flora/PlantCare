<?php

namespace App\Http\Controllers;

use App\Models\CareHistory;
use App\Models\Schedule;
use App\Services\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScheduleController
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'mode' => ['required', 'in:watering,fertilizing'],
            'status' => ['nullable', 'in:all,overdue,due-today,upcoming,completed'],
            'q' => ['nullable', 'string', 'max:100'],
            'fertilizer' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'in:next_date_asc,next_date_desc,name_asc,name_desc'],
        ]);

        $all = Schedule::with('plant')->where('user_id', $request->attributes->get('user_id'))
            ->where('mode', $filter['mode'])->get()->map->toApi();
        $counts = ['all' => $all->count()];
        foreach (array_keys(Schedule::LABELS) as $status) {
            $counts[$status] = $all->where('status', $status)->count();
        }

        $q = mb_strtolower($filter['q'] ?? '');
        $status = $filter['status'] ?? 'all';
        $fertilizer = $filter['fertilizer'] ?? 'all';
        $items = $all
            ->when($status !== 'all', fn ($c) => $c->where('status', $status))
            ->when($fertilizer !== 'all', fn ($c) => $c->where('fertilizer_type', $fertilizer))
            ->when($q !== '', fn ($c) => $c->filter(fn ($i) => str_contains(mb_strtolower(implode(' ', [
                $i['plant_name'], $i['plant_location'], $i['plant_category'], $i['fertilizer_type'], $i['notes'],
            ])), $q)));

        [$by, $desc] = match ($filter['sort'] ?? 'next_date_asc') {
            'next_date_desc' => ['next_date', true],
            'name_asc' => ['plant_name', false],
            'name_desc' => ['plant_name', true],
            default => ['next_date', false],
        };

        return response()->json([
            'success' => true,
            'data' => $items->sortBy($by, SORT_NATURAL | SORT_FLAG_CASE, $desc)->values(),
            'counts' => $counts,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'next_date' => ['required', 'date_format:Y-m-d'],
            'frequency_days' => ['required', 'integer', 'min:1', 'max:365'],
            'time_slot' => ['nullable', 'in:Pagi Hari,Siang Hari,Sore Hari'],
            'fertilizer_type' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $schedule = DB::transaction(function () use ($request, $id, $data) {
            $schedule = $this->lock($request, $id);
            if ($schedule->mode === 'watering') {
                if ((int) $data['frequency_days'] > 90) {
                    throw ValidationException::withMessages([
                        'frequency_days' => 'Frekuensi penyiraman maksimal 90 hari.',
                    ]);
                }
                unset($data['fertilizer_type']);
            }
            $schedule->update(array_filter($data, fn ($v, $k) => $v !== null || $k === 'notes', ARRAY_FILTER_USE_BOTH));
            // Halaman detail membaca frekuensi & jenis pupuk dari tanaman, jadi keduanya disamakan.
            $schedule->plant->update($schedule->mode === 'watering'
                ? ['watering_frequency' => $schedule->frequency_days]
                : ['fertilizing_frequency' => $schedule->frequency_days, 'fertilizer_type' => $schedule->fertilizer_type]);

            return $schedule;
        });

        return response()->json(['success' => true, 'message' => 'Jadwal diperbarui.', 'data' => $schedule->toApi()]);
    }

    /** Langkah pertama Saga: jadwal maju dan riwayat dibuat 'pending', lalu care.completed dikirim. */
    public function complete(Request $request, int $id, Outbox $outbox)
    {
        $schedule = DB::transaction(function () use ($request, $id, $outbox) {
            // Baris dikunci: dua klik di dua node berbeda tetap diproses bergantian.
            $schedule = $this->lock($request, $id);
            abort_if($schedule->status() === 'completed', 409, 'Jadwal ini sudah ditandai selesai hari ini.');

            $eventId = (string) Str::uuid();
            $schedule->update([
                'prev_next_date' => $schedule->next_date,
                'prev_last_date' => $schedule->last_date,
                'next_date' => today()->addDays((int) $schedule->frequency_days),
                'last_date' => today(),
                'completed_date' => today(),
                'last_event_id' => $eventId,
            ]);
            $history = CareHistory::create([
                'plant_id' => $schedule->plant_id,
                'user_id' => $schedule->user_id,
                'plant_name' => $schedule->plant->name,
                'plant_image' => $schedule->plant->image_url,
                'care_type' => $schedule->careType(),
                'care_date' => today(),
                'notes' => $schedule->notes,
                'saga_status' => 'pending',
                'event_id' => $eventId,
            ]);
            $outbox->record('care.completed', $eventId, [
                'history_id' => $history->id,
                'plant_id' => $schedule->plant_id,
                'plant_name' => $schedule->plant->name,
                'user_id' => $schedule->user_id,
                'mode' => $schedule->mode,
                'next_date' => $schedule->next_date->toDateString(),
            ]);

            return $schedule;
        });

        return response()->json(['success' => true, 'message' => 'Perawatan dicatat.', 'data' => $schedule->toApi()]);
    }

    public function undo(Request $request, int $id, Outbox $outbox)
    {
        $schedule = DB::transaction(function () use ($request, $id, $outbox) {
            $schedule = $this->lock($request, $id);
            abort_if($schedule->status() !== 'completed', 409, 'Jadwal ini belum ditandai selesai hari ini.');

            $eventId = $schedule->last_event_id;
            $nextDate = $schedule->next_date->toDateString();
            CareHistory::where('event_id', $eventId)->delete();
            $schedule->restorePrevious();
            $outbox->record('care.undone', $eventId, [
                'plant_id' => $schedule->plant_id,
                'plant_name' => $schedule->plant->name,
                'user_id' => $schedule->user_id,
                'mode' => $schedule->mode,
                'next_date' => $nextDate,
            ]);

            return $schedule;
        });

        return response()->json(['success' => true, 'message' => 'Tanda selesai dibatalkan.', 'data' => $schedule->toApi()]);
    }

    /** Dipanggil pemindai pengingat di worker-service. */
    public function due(Request $request)
    {
        $page = Schedule::with('plant')->whereDate('next_date', '<=', today())
            ->where(fn ($q) => $q->whereNull('completed_date')->orWhereDate('completed_date', '!=', today()))
            ->where('id', '>', (int) $request->query('after', 0))
            ->orderBy('id')->limit(200)->get();

        return response()->json([
            'success' => true,
            'data' => $page->map(fn (Schedule $s) => ['user_id' => $s->user_id] + $s->toApi()),
            'next_after' => $page->count() === 200 ? $page->last()->id : null,
        ]);
    }

    private function lock(Request $request, int $id): Schedule
    {
        return Schedule::with('plant')->where('user_id', $request->attributes->get('user_id'))->lockForUpdate()->findOrFail($id);
    }
}
