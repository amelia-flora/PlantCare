<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    public const LABELS = [
        'overdue' => 'Terlambat', 'due-today' => 'Jatuh Hari Ini', 'upcoming' => 'Mendatang', 'completed' => 'Selesai',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return array_fill_keys(
            ['next_date', 'last_date', 'completed_date', 'prev_next_date', 'prev_last_date'],
            'date:Y-m-d',
        ) + ['user_id' => 'integer', 'plant_id' => 'integer'];
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    /** Status dihitung dari tanggal menurut zona waktu aplikasi (Asia/Jakarta). */
    public function status(): string
    {
        return match (true) {
            (bool) $this->completed_date?->isToday() => 'completed',
            $this->next_date->isToday() => 'due-today',
            $this->next_date->isPast() => 'overdue',
            default => 'upcoming',
        };
    }

    public function careType(): string
    {
        return $this->mode === 'watering' ? 'Penyiraman' : 'Pemupukan';
    }

    public function toApi(?Plant $plant = null): array
    {
        $plant ??= $this->plant;
        $status = $this->status();

        return [
            'id' => $this->id,
            'plant_id' => $this->plant_id,
            'plant_name' => $plant->name,
            'plant_image' => $plant->image_url,
            'plant_location' => $plant->location,
            'plant_category' => $plant->category,
            'mode' => $this->mode,
            'frequency_days' => $this->frequency_days,
            'next_date' => $this->next_date->toDateString(),
            'last_date' => $this->last_date?->toDateString(),
            'time_slot' => $this->time_slot,
            'fertilizer_type' => $this->fertilizer_type,
            'notes' => $this->notes,
            'status' => $status,
            'status_label' => self::LABELS[$status],
        ];
    }

    /** Mengembalikan jadwal ke keadaan sebelum ditandai selesai (undo & kompensasi Saga). */
    public function restorePrevious(): void
    {
        $this->update([
            'next_date' => $this->prev_next_date ?? $this->next_date,
            'last_date' => $this->prev_last_date,
            'completed_date' => null,
            'prev_next_date' => null,
            'prev_last_date' => null,
            'last_event_id' => null,
        ]);
    }
}
