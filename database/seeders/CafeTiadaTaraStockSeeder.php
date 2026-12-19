<?php

namespace Database\Seeders;

use App\Models\BusinessLine;
use App\Models\Station;
use App\Models\StockCategory;
use App\Models\StockItem;
use Illuminate\Database\Seeder;

/**
 * Master barang stok lini Cafe (Toko Kopi Tiada Tara), dari spreadsheet rekap stok owner (Des 2026):
 * tab DASHBOARD (min stock) untuk Bar & Kitchen, tab CAKE untuk roti.
 * Barang Bar/Kitchen langsung dihubungkan ke stasiunnya (boleh diminta stasiun itu ke gudang).
 * Barang yang sudah ada (nama sama di lini ini) tidak diubah; saldo awal 0 — isi lewat Stok Opname.
 *   php artisan db:seed --class=CafeTiadaTaraStockSeeder --force
 */
class CafeTiadaTaraStockSeeder extends Seeder
{
    /**
     * Stasiun (null = tanpa stasiun) => daftar [kategori, nama, satuan, stok minimum].
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: int}>>
     */
    private const ITEMS = [
        'Bar' => [
            ['Dairy', 'UHT Diamond', 'pcs', 60],
            ['Dairy', 'UHT Rich Milk', 'pcs', 36],
            ['Topping', 'Susu Kental Manis @1000 ml', 'pcs', 10],
            ['Sugar', 'Gula Pasir', 'pcs', 20],
            ['Syrup', 'Gula Aren (5kg)', 'pack', 10],
            ['Topping', 'Oreo', 'pcs', 5],
            ['Topping', 'Oreo Crumb (500gr)', 'pcs', 5],
            ['Dairy', 'Creamer @1000 gram', 'pcs', 5],
            ['Dairy', 'Creamer Magic @500 gram', 'pcs', 24],
            ['Powder', 'Bubuk Coklat @1000 gram', 'pcs', 3],
            ['Powder', 'Bubuk Stroberi', 'pcs', 3],
            ['Powder', 'Bubuk Matcha @800 gram', 'pcs', 2],
            ['Powder', 'Bubuk Vanilla @1000 gram', 'pcs', 3],
            ['Juice', 'Blueberry Juice', 'pcs', 5],
            ['Syrup', 'Sirup Salted Caramel @2000 ml', 'btl', 1],
            ['Syrup', 'Sirup Butterscotch @2000 ml', 'btl', 1],
            ['Syrup', 'Sirup Vanilla', 'btl', 2],
            ['Syrup', 'Sirup Hazelnut', 'btl', 2],
            ['Syrup', 'Sirup Baileys @750 ml', 'btl', 2],
            ['Syrup', 'Sirup Coconut', 'btl', 2],
            ['Syrup', 'Sirup Lemon', 'btl', 2],
            ['Syrup', 'Sirup Leci', 'btl', 3],
            ['Syrup', 'Sirup Peach', 'btl', 2],
            ['Syrup', 'Sirup Raspberry', 'btl', 3],
            ['Syrup', 'Sirup Blue Lagoon', 'btl', 1],
            ['Syrup', 'Sirup Rose', 'btl', 1],
            ['Soda', 'Soda', 'btl', 5],
            ['Soda', 'Green Sand', 'btl', 3],
            ['Other', 'Air Mineral 500ml', 'btl', 24],
            ['Dairy', 'Yakult', 'btl', 20],
            ['Beans', 'House Blend (1kg)', 'pcs', 15],
            ['Beans', 'Full Arabica (1kg)', 'pcs', 15],
            ['Tea', 'Black Tea @1.000', 'pcs', 1],
            ['Tea', 'Thai Tea', 'pcs', 2],
            ['Tea', 'Oolong Tea @1000 ml', 'pcs', 1],
            ['Juice', 'Orange Juice', 'btl', 5],
            ['Juice', 'Pineaple Juice', 'btl', 5],
            ['Plant Based', 'Kayu manis powder', 'pcs', 1],
            ['Dairy', 'Millac', 'pcs', 1],
            ['Dairy', 'Icehot Creamer', 'pcs', 3],
            ['ATK', 'Thermal Kasir 58', 'pcs', 20],
            ['Other', 'Gelas Cup', 'pcs', 1000],
            ['Other', 'Tutup cup', 'pcs', 1000],
            ['Other', 'Sedotan @250 pcs', 'pack', 5],
            ['Other', 'Tusuk Gigi', 'pack', 2],
            ['Other', 'Tissue Tangan', 'pack', 10],
            ['Other', 'Tissue Meja', 'pcs', 10],
            ['Other', 'Cup Hot', 'pcs', 100],
            ['Other', 'Tutup Hot', 'pcs', 100],
            ['Other', 'Shine road', 'pcs', 1],
            ['ATK', 'Thermal Kasir uk57', 'pcs', 10],
            ['Other', 'Deterjen Liquid', 'jerigen', 1],
            ['Other', 'General Cleaner', 'jerigen', 1],
            ['Other', 'Floor Cleaner', 'jerigen', 1],
            ['Other', 'Handsoap', 'jerigen', 1],
            ['Other', 'Kabel Ties', 'pack', 1],
            ['Topping', 'Goldenfil Strawberry jam', 'pcs', 1],
            ['Syrup', 'Sirup Cream Cheese', 'btl', 2],
            ['Other', 'Karbol', 'jerigen', 1],
            ['Other', 'Glass Cleaning', 'jerigen', 1],
            ['Dairy', 'UHT Milk life', 'pcs', 36],
        ],
        'Kitchen' => [
            ['Snack', 'Kentang', 'pack', 5],
            ['Snack', 'Mix Platter Sosis', 'pcs', 30],
            ['Snack', 'Mix Platter Nugget', 'pcs', 30],
            ['Snack', 'Mix Platter Siomay', 'pcs', 30],
            ['Snack', 'Tahu Walik', 'porsi', 30],
            ['Snack', 'Cireng Salju', 'pack', 15],
            ['Snack', 'Cireng Ayam', 'porsi', 15],
            ['Snack', 'Cireng Keju', 'porsi', 15],
            ['Snack', 'Risol Truffle', 'pcs', 5],
            ['Snack', 'Risol Lasagna', 'pcs', 5],
            ['Snack', 'Risol Chessy', 'pcs', 5],
            ['Snack', 'Dimsum Mercon', 'porsi', 10],
            ['Snack', 'Donat', 'pcs', 20],
            ['Snack', 'Churros', 'porsi', 10],
            ['Snack', 'Pizza Meat Loaf', 'pcs', 5],
            ['Snack', 'Pizza Pepperoni', 'pcs', 5],
            ['Mains Pasta', 'Bumbu Aglio E Olio', 'porsi', 10],
            ['Mains Mie', 'Bakmie', 'pack', 10],
            ['Protein', 'Pentol (@500gr / @750gr)', 'pack', 3],
            ['Mains', 'Ayam Kremez', 'porsi', 20],
            ['Mains', 'Ayam Serundeng', 'porsi', 20],
            ['Mains', 'Ayam Bumbu Hitam', 'porsi', 20],
            ['Mains', 'Ayam Bumbu Pedas', 'porsi', 20],
            ['Mains', 'Daging Krengsengan', 'porsi', 20],
            ['Mains', 'Daging Blackpeper', 'porsi', 20],
            ['Mains', 'Taichan', 'porsi', 20],
            ['Crackers', 'Kerupuk @350 gram', 'pack/kg', 20],
            ['Oil', 'Minyak Merah (Bawang Merah)', 'btl', 3],
            ['Oil', 'Minyak Bawang (Bawang Putih)', 'btl', 3],
            ['Oil', 'Minyak Khusus (Kulit Ayam)', 'btl', 3],
            ['Oil', 'Minyak Wijen', 'btl', 3],
            ['Sauce', 'Kecap Asin Raja Rasa', 'btl', 2],
            ['Sauce', 'Saori saus tiram', 'btl', 2],
            ['Oil', 'Minyak Ikan', 'btl', 1],
            ['Oil', 'Minyak Goreng', 'pcs', 1],
            ['Raw', 'Ayam fillet', 'gram', 1],
            ['Sauce', 'Saos Sambal', 'jerigen', 1], // spreadsheet: min 3000 (salah ketik? max 1)
            ['Spice', 'Garam @250 gram', 'pcs', 1],
            ['Spice', 'Lada', 'pcs', 3],
            ['Topping', 'Bawang Goreng', 'pcs', 1],
            ['Oil', 'Chilli Oil', 'pcs', 1],
            ['Topping', 'Mentega (1kg)', 'pcs', 3],
            ['Topping', 'Meses (500gr)', 'pcs', 2],
            ['Flour', 'Tepung Kriuk Jempol @1000 gram', 'pcs', 2],
            ['Flour', 'Tepung Roti @380 gram', 'pcs', 2],
            ['Flour', 'Tepung Maizena @250 gram', 'pcs', 2],
            ['Mains', 'Ayam Suwir (500gr)', 'pcs', 2],
            ['Sauce', 'Kecap manis Sawi @1500 ml', 'pcs', 3],
            ['Topping', 'Totole @80 gram', 'pcs', 2],
            ['Topping', 'Gula halus', 'pcs', 2],
            ['Topping', 'Kulit Pangsit (1kg)', 'pcs', 3],
            ['Plant Based', 'Spagheti @1000 gram', 'pack', 2],
            ['Spice', 'Knorr @1 kg', 'pack', 3],
            ['Flour', 'Bubble Crumb @500 gram', 'pack', 2],
            ['Sauce', 'Kecap manis ABC @600 gram', 'pack', 1],
            ['Other', 'Sumpit', 'pack', 1],
            ['Other', 'Plastik PE Uk. 25', 'pack', 2],
            ['Spice', 'Mayonaise @1100 gram', 'pack', 5],
            ['Other', 'Oregano', 'pack', 2],
            ['Other', 'Sarung tangan plastik', 'pack', 2],
            ['Other', 'Sponge', 'pcs', 1],
            ['Flour', 'Tepung terigu @5 KG', 'pack', 3],
            ['Other', 'Kamper 1 pack @5 biji', 'pack', 2],
            ['Flour', 'Kerry Cheese @1 KG', 'pack', 1],
            ['Other', 'Plastik Tebal 1 Kg', 'pcs', 2],
            ['Other', 'Sponge Besi', 'pcs', 1],
            ['Other', 'Plastik Chili Oil', 'pack', 2],
            ['Other', 'Plastik PP isi 1', 'pack', 1],
            ['Other', 'Plastik PP isi 2', 'pack', 1],
            ['Other', 'Plastik PP isi 4', 'pack', 1],
            ['Other', 'Kertas Snack', 'pack', 1],
            ['Other', 'Kertas Kudapan', 'pack', 1],
            ['Other', 'Plastik Ceria', 'pack', 1],
            ['Other', 'Plastik Wrapping 35x500m', 'pack', 1],
            ['Other', 'Vixal Pro 2L', 'jerigen', 1],
            ['Other', 'Kresek kamboja', 'pack', 1],
            ['Other', 'Plastik kijang 1/2kg', 'pack', 3],
            ['Sauce', 'Saus Inggris', 'btl', 1],
            ['Other', 'Kresek dozer Uk. sedang', 'pack', 1],
            ['Flour', 'Tepung bubble', 'pack', 0],
        ],
        // Tab CAKE: belum ada satuan/minimum di spreadsheet, dan tidak ada stasiun Cake.
        '' => [
            ['Roti', 'Salt Bread', 'pcs', 0],
            ['Roti', 'Korean Garlic Salt Bread', 'pcs', 0],
            ['Roti', 'Chocolate Salt Bread', 'pcs', 0],
            ['Roti', 'Ubee Brulee Salt Bread', 'pcs', 0],
            ['Roti', 'OG Banana Bread', 'pcs', 0],
            ['Roti', 'Banana Cream Cheese Crumble', 'pcs', 0],
            ['Roti', 'Smoked Beef Chees Salt Bread', 'pcs', 0],
        ],
    ];

    public function run(): void
    {
        $line = BusinessLine::where('code', 'cafe')->first();
        if ($line === null) {
            $this->command?->error('Lini Cafe (kode cafe) belum ada. Jalankan CafeTiadaTaraSeeder dulu.');

            return;
        }

        $created = 0;
        $total = 0;
        $order = (int) StockItem::forLine($line)->max('sort_order') + 1;
        foreach (self::ITEMS as $stationName => $items) {
            $station = $stationName === '' ? null : Station::firstWhere(['business_line_id' => $line->id, 'name' => $stationName]);
            foreach ($items as [$category, $name, $unit, $minimum]) {
                $item = StockItem::firstOrCreate(['business_line_id' => $line->id, 'name' => $name], fn () => [
                    'unit' => $unit,
                    'stock_category_id' => StockCategory::idFor($line->id, $category),
                    'default_min_quantity' => $minimum,
                    'is_active' => true,
                    'sort_order' => $order,
                ]);
                $order++;
                $station && $item->stations()->syncWithoutDetaching([$station->id]);
                $created += (int) $item->wasRecentlyCreated;
                $total++;
            }
        }

        $this->command?->info("Barang stok {$line->name}: {$created} baru, ".($total - $created).' sudah ada (tidak diubah).');
    }
}
