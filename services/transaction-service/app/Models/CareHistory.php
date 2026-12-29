<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CareHistory extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['event_id'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'plant_id' => 'integer', 'care_date' => 'date:Y-m-d'];
    }
}
