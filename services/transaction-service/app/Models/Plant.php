<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'acquired_date' => 'date:Y-m-d'];
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    /** Bentuk data untuk frontend. Relasi schedules harus sudah dimuat. */
    public function toApi(): array
    {
        return $this->attributesToArray() + [
            'watering_schedule' => $this->schedules->firstWhere('mode', 'watering')?->toApi($this),
            'fertilizing_schedule' => $this->schedules->firstWhere('mode', 'fertilizing')?->toApi($this),
        ];
    }
}
