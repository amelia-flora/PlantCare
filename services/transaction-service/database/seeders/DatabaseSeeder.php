<?php

namespace Database\Seeders;

use App\Models\CareHistory;
use App\Models\Plant;
use Illuminate\Database\Seeder;

/** Delapan tanaman contoh untuk akun demo 'admin' (user_id 1). */
class DatabaseSeeder extends Seeder
{
    private const USER_ID = 1;

    public function run(): void
    {
        if (Plant::where('user_id', self::USER_ID)->exists()) {
            return;
        }

        // nama, kategori, lokasi, foto, siram tiap, pupuk tiap, jenis pupuk, selisih hari siram & pupuk berikutnya, deskripsi
        $plants = [
            ['Monstera Deliciosa', 'Tanaman Tropis', 'Ruang Tamu', 'monstera', 7, 30, 'Pupuk Cair Organik', 0, 5, 'Daun besar berlubang alami. Suka cahaya terang tidak langsung.'],
            ['Golden Pothos', 'Tanaman Indoor', 'Dapur', 'pothos', 5, 30, 'Pupuk NPK Seimbang', -2, 12, 'Tanaman rambat yang mudah dirawat dan tahan cahaya redup.'],
            ['Snake Plant', 'Sukulen', 'Kamar Tidur', 'snake', 14, 60, 'Pupuk Kaktus', 6, 20, 'Tahan kering. Biarkan media tanam kering sebelum disiram lagi.'],
            ['Peace Lily', 'Tanaman Indoor', 'Ruang Kerja', 'peacelily', 5, 45, 'Pupuk Cair Organik', 1, 0, 'Bunga putih anggun. Daunnya terkulai saat butuh air.'],
            ['Calathea Orbifolia', 'Tanaman Hias Daun', 'Ruang Keluarga', 'calathea', 4, 30, 'Pupuk Daun', 0, -3, 'Menyukai kelembapan tinggi dan air tanpa kaporit.'],
            ['Philodendron', 'Tanaman Tropis', 'Teras', 'philodendron', 7, 30, 'Pupuk NPK Seimbang', 3, 9, 'Tumbuh cepat, cocok dirambatkan pada tiang moss.'],
            ['ZZ Plant', 'Sukulen', 'Lorong', 'zz', 14, 60, 'Pupuk Lepas Lambat', 10, 31, 'Menyimpan air di rimpangnya, sangat toleran.'],
            ['Fiddle Leaf Fig', 'Tanaman Hias Daun', 'Ruang Tamu', 'fiddle', 7, 30, 'Pupuk Cair Organik', -1, 15, 'Butuh cahaya terang dan posisi yang tidak dipindah-pindah.'],
        ];

        foreach ($plants as $i => [$name, $category, $location, $image, $water, $fert, $fertType, $nextWater, $nextFert, $desc]) {
            $plant = Plant::create([
                'user_id' => self::USER_ID, 'name' => $name, 'category' => $category, 'location' => $location,
                'image_url' => "assets/images/{$image}.jpg", 'watering_frequency' => $water, 'fertilizing_frequency' => $fert,
                'fertilizer_type' => $fertType, 'description' => $desc, 'acquired_date' => today()->subDays(90 + $i * 20),
            ]);
            foreach ([['watering', $water, $nextWater, null], ['fertilizing', $fert, $nextFert, $fertType]] as [$mode, $days, $offset, $type]) {
                $last = today()->addDays($offset - $days);
                $plant->schedules()->create([
                    'user_id' => self::USER_ID, 'mode' => $mode, 'frequency_days' => $days, 'fertilizer_type' => $type,
                    'next_date' => today()->addDays($offset), 'last_date' => $last,
                ]);
                CareHistory::create([
                    'user_id' => self::USER_ID, 'plant_id' => $plant->id, 'plant_name' => $name, 'plant_image' => $plant->image_url,
                    'care_type' => $mode === 'watering' ? 'Penyiraman' : 'Pemupukan', 'care_date' => $last,
                    'saga_status' => 'confirmed',
                ]);
            }
        }
    }
}
