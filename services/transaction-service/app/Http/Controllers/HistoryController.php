<?php

namespace App\Http\Controllers;

use App\Models\CareHistory;
use App\Models\Plant;
use App\Services\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HistoryController
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:Penyiraman,Pemupukan'],
            'plant_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:asc,desc'],
        ]);
        $sort = $filter['sort'] ?? 'desc';
        $mine = fn () => CareHistory::where('user_id', $request->attributes->get('user_id'));

        $rows = $mine()
            ->when($filter['type'] ?? null, fn ($q, $type) => $q->where('care_type', $type))
            ->when($filter['plant_id'] ?? null, fn ($q, $id) => $q->where('plant_id', $id))
            ->when($filter['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($q) => $q->where('plant_name', 'like', $like)->orWhere('notes', 'like', $like));
            })
            ->orderBy('care_date', $sort)->orderBy('id', $sort)->limit(500)->get();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'stats' => [
                'total' => $mine()->count(),
                'watering' => $mine()->where('care_type', 'Penyiraman')->count(),
                'fertilizing' => $mine()->where('care_type', 'Pemupukan')->count(),
                'this_month' => $mine()->whereBetween('care_date', [today()->startOfMonth(), today()->endOfMonth()])->count(),
            ],
        ]);
    }

    /** Catatan manual: tidak menggeser jadwal, tetapi tetap melewati Saga agar masuk log audit. */
    public function store(Request $request, Outbox $outbox)
    {
        $data = $this->validated($request);
        $plant = $this->plant($request, $data['plant_id']);

        $history = DB::transaction(function () use ($data, $plant, $outbox) {
            $eventId = (string) Str::uuid();
            $history = CareHistory::create($data + [
                'user_id' => $plant->user_id,
                'plant_name' => $plant->name,
                'plant_image' => $plant->image_url,
                'saga_status' => 'pending',
                'event_id' => $eventId,
            ]);
            $outbox->record('care.completed', $eventId, [
                'history_id' => $history->id,
                'plant_id' => $plant->id,
                'plant_name' => $plant->name,
                'user_id' => $plant->user_id,
                'mode' => $data['care_type'] === 'Penyiraman' ? 'watering' : 'fertilizing',
                'next_date' => null,
            ]);

            return $history;
        });

        return response()->json(['success' => true, 'message' => 'Riwayat ditambahkan.', 'data' => $history], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $this->validated($request);
        $history = $this->find($request, $id);
        if ($data['plant_id'] !== $history->plant_id) {
            $plant = $this->plant($request, $data['plant_id']);
            $data += ['plant_name' => $plant->name, 'plant_image' => $plant->image_url];
        }
        $history->update($data);

        return response()->json(['success' => true, 'message' => 'Riwayat diperbarui.', 'data' => $history]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->find($request, $id)->delete();

        return response()->json(['success' => true, 'message' => 'Riwayat dihapus.']);
    }

    private function find(Request $request, int $id): CareHistory
    {
        return CareHistory::where('user_id', $request->attributes->get('user_id'))->findOrFail($id);
    }

    private function plant(Request $request, int $id): Plant
    {
        return Plant::where('user_id', $request->attributes->get('user_id'))->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'plant_id' => ['required', 'integer'],
            'care_type' => ['required', 'in:Penyiraman,Pemupukan'],
            'care_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return ['plant_id' => (int) $data['plant_id']] + $data;
    }
}
