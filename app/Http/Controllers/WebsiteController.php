<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Services\Website\OutletDirectory;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Website publik Degan Ndhul (profil, menu, outlet). Ditampilkan lewat HomeController di alamat utama.
 */
class WebsiteController extends Controller
{
    public function __construct(private OutletDirectory $directory) {}

    public function home(): View
    {
        return view('website.home', [
            'outlets' => $this->directory->all(),
            'menu' => $this->menu(),
            'gallery' => collect(config('website.gallery'))->filter(fn (array $photo) => self::assetExists($photo['file']))->values(),
        ]);
    }

    /**
     * Foto lokasi outlet. Hanya untuk outlet yang tampil di website; file tetap di disk privat.
     */
    public function outletPhoto(Outlet $outlet): StreamedResponse
    {
        abort_unless($outlet->is_active && $outlet->website_visible && $outlet->hasWebsitePhoto(), 404);

        return Storage::disk(config('website.photo_disk'))->response($outlet->website_photo_path, null, [
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * URL foto statis di public/images/website, atau null bila file belum ada.
     */
    public static function asset(string $file): ?string
    {
        return self::assetExists($file)
            ? asset('images/website/'.$file).'?v='.filemtime(public_path('images/website/'.$file))
            : null;
    }

    private static function assetExists(string $file): bool
    {
        return is_file(public_path('images/website/'.$file));
    }

    /**
     * Menu dari config: kategori dengan varian rasa dijabarkan per rasa.
     *
     * @return list<array{id: string, label: string, description: string, photo: ?string, photo_file: string, min_price: int,
     *     items: list<array{name: string, note: ?string, price: int, color: string}>}>
     */
    private function menu(): array
    {
        return collect(config('website.menu'))->map(function (array $category) {
            $items = $category['items'] ?? collect(config('website.flavors'))->map(fn (string $color, string $flavor) => [
                'name' => ($flavor === 'Original' ? 'Es Degan' : 'Es Degan '.$flavor).$category['suffix'],
                'price' => $category['prices'][$flavor] ?? $category['default_price'],
                'color' => $color,
            ])->values()->all();

            $items = array_map(fn (array $item) => $item + ['note' => null], $items);

            return [
                'id' => $category['id'],
                'label' => $category['label'],
                'description' => $category['description'],
                'photo' => self::asset($category['photo']),
                'photo_file' => $category['photo'],
                'min_price' => min(array_column($items, 'price')),
                'items' => $items,
            ];
        })->all();
    }
}
