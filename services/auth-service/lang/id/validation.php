<?php

return [
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'integer' => ':attribute harus berupa angka bulat.',
    'boolean' => ':attribute harus bernilai ya atau tidak.',
    'date' => ':attribute bukan tanggal yang valid.',
    'date_format' => ':attribute harus berformat :format.',
    'before_or_equal' => ':attribute tidak boleh melewati hari ini.',
    'after_or_equal' => ':attribute tidak boleh sebelum hari ini.',
    'in' => ':attribute yang dipilih tidak valid.',
    'regex' => 'Format :attribute tidak valid.',
    'unique' => ':attribute sudah dipakai.',
    'min' => ['numeric' => ':attribute minimal :min.', 'string' => ':attribute minimal :min karakter.'],
    'max' => ['numeric' => ':attribute maksimal :max.', 'string' => ':attribute maksimal :max karakter.'],
    'attributes' => [
        'username' => 'Username', 'password' => 'Kata sandi',
        'name' => 'Nama tanaman', 'category' => 'Kategori', 'location' => 'Lokasi',
        'acquired_date' => 'Tanggal diperoleh', 'description' => 'Deskripsi',
        'watering_frequency' => 'Frekuensi penyiraman', 'fertilizing_frequency' => 'Frekuensi pemupukan',
        'fertilizer_type' => 'Jenis pupuk', 'image_url' => 'URL foto',
        'next_date' => 'Tanggal berikutnya', 'frequency_days' => 'Frekuensi', 'time_slot' => 'Waktu anjuran',
        'notes' => 'Catatan', 'plant_id' => 'Tanaman', 'care_type' => 'Jenis perawatan', 'care_date' => 'Tanggal perawatan',
        'remind_hour' => 'Jam pengingat',
    ],
];
