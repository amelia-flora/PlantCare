<?php

namespace App\Http\Controllers;

use App\Models\CareHistory;
use App\Models\Plant;
use App\Services\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlantController
{
    private const DEFAULT_IMAGE = 'assets/images/monstera.jpg';

    private const DEFAULT_FERTILIZER = 'Pupuk Cair Organik';

    public function index(Request $request)
    {
        $plants = Plant::with('schedules')->where('user_id', $request->attributes->get('user_id'))->orderBy('id')->get();

        return response()->json(['success' => true, 'data' => $plants->map->toApi()]);
    }

    public function show(Request $request, int $id)
    {
        $plant = $this->find($request, $id);
        $histories = CareHistory::where('plant_id', $id)->orderByDesc('care_date')->orderByDesc('id')->limit(3)->get();

        return response()->json(['success' => true, 'data' => $plant->toApi() + ['recent_histories' => $histories]]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $plant = DB::transaction(function () use ($request, $data) {
            $userId = $request->attributes->get('user_id');
            $plant = Plant::create($data + ['user_id' => $userId]);
            foreach (['watering' => $data['watering_frequency'], 'fertilizing' => $data['fertilizing_frequency']] as $mode => $days) {
                $plant->schedules()->create([
                    'user_id' => $userId,
                    'mode' => $mode,
                    'frequency_days' => $days,
                    'next_date' => today()->addDays((int) $days),
                    'time_slot' => 'Pagi Hari',
                    'fertilizer_type' => $mode === 'fertilizing' ? $data['fertilizer_type'] : null,
                ]);
            }

            return $plant;
        });

        return response()->json([
            'success' => true, 'message' => 'Tanaman berhasil ditambahkan.', 'data' => $plant->load('schedules')->toApi(),
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $this->validated($request);

        $plant = DB::transaction(function () use ($request, $id, $data) {
            $plant = $this->find($request, $id);
            $plant->update($data);

            foreach ($plant->schedules()->lockForUpdate()->get() as $schedule) {
                $days = (int) $data[$schedule->mode === 'watering' ? 'watering_frequency' : 'fertilizing_frequency'];
                if ($days !== (int) $schedule->frequency_days) {
                    $schedule->frequency_days = $days;
                    $schedule->next_date = ($schedule->last_date ?? today())->copy()->addDays($days);
                }
                if ($schedule->mode === 'fertilizing') {
                    $schedule->fertilizer_type = $data['fertilizer_type'];
                }
                $schedule->save();
            }

            return $plant;
        });

        return response()->json([
            'success' => true, 'message' => 'Data tanaman diperbarui.', 'data' => $plant->load('schedules')->toApi(),
        ]);
    }

    public function destroy(Request $request, int $id, Outbox $outbox)
    {
        DB::transaction(function () use ($request, $id, $outbox) {
            $plant = $this->find($request, $id);
            $plant->delete(); // jadwal ikut terhapus lewat foreign key; riwayat tetap disimpan
            $outbox->record('plant.deleted', (string) Str::uuid(), [
                'plant_id' => $plant->id, 'user_id' => $plant->user_id, 'plant_name' => $plant->name,
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Tanaman dihapus.']);
    }

    private function find(Request $request, int $id): Plant
    {
        return Plant::with('schedules')->where('user_id', $request->attributes->get('user_id'))->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:80'],
            'location' => ['required', 'string', 'max:100'],
            'acquired_date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:2000'],
            'watering_frequency' => ['required', 'integer', 'min:1', 'max:90'],
            'fertilizing_frequency' => ['required', 'integer', 'min:1', 'max:365'],
            'fertilizer_type' => ['nullable', 'string', 'max:120'],
            'image_url' => ['nullable', 'string', 'max:255', 'regex:#^(https?://|assets/images/)#i'],
        ]);
        $data['fertilizer_type'] = ($data['fertilizer_type'] ?? null) ?: self::DEFAULT_FERTILIZER;
        $data['image_url'] = ($data['image_url'] ?? null) ?: self::DEFAULT_IMAGE;

        return $data;
    }
}
