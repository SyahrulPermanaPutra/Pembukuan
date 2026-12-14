<?php

namespace App\Filament\Resources\Outlets\Schemas;

use App\Models\BusinessLine;
use App\Support\IndonesianCalendar;
use App\Support\PanelLine;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class OutletForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Outlet')
                    ->columns(2)
                    ->schema([
                        Select::make('business_line_id')
                            ->label('Lini bisnis')
                            ->options(fn () => PanelLine::options())
                            ->default(fn () => PanelLine::id())
                            ->required()
                            ->live()
                            ->helperText('Jadwal, absensi, & karyawan outlet ini mengikuti lini bisnisnya.')
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label('Nama outlet')
                            ->required()
                            ->maxLength(100)
                            ->unique(ignoreRecord: true),
                        TextInput::make('code')
                            ->label('Kode')
                            ->helperText('Huruf kecil tanpa spasi, mis. keputih')
                            ->required()
                            ->alphaDash()
                            ->maxLength(30)
                            ->unique(ignoreRecord: true),
                        TextInput::make('pos_outlet_id')
                            ->label('ID outlet di POS (XenPOS)')
                            ->helperText('Total transaksi rekap diambil otomatis dari POS. Kosongkan bila outlet tidak memakai XenPOS.')
                            ->integer()
                            ->minValue(1)
                            ->unique(ignoreRecord: true),
                        TextInput::make('sort_order')
                            ->label('Urutan tampil')
                            ->numeric()
                            ->default(0),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->inline(false),
                        Toggle::make('with_middle')
                            ->label('Tambahkan shift Middle (11.30–19.00, diisi otomatis)')
                            ->helperText('Shift Pagi & Sore dibuat otomatis (kecuali lini berstasiun/cafe: shift dibuat sendiri). Atur detailnya di tab Shift setelah disimpan.')
                            ->dehydrated(false)
                            ->visibleOn('create')
                            ->columnSpanFull(),
                    ]),
                Section::make('Kebutuhan orang per hari')
                    ->description('Total orang tiap stasiun per hari. Shift tiap orang mengikuti request-nya; minimal per shift (mis. OP 1, CL 1) diatur di tab Shift.')
                    ->visible(fn (Get $get) => BusinessLine::find($get('business_line_id'))?->usesStations() ?? false)
                    ->schema([
                        Repeater::make('stationNeeds')
                            ->hiddenLabel()
                            ->relationship()
                            ->columns(3)
                            ->schema([
                                Select::make('station_id')->label('Stasiun')
                                    ->options(fn (Get $get) => BusinessLine::find($get('../../business_line_id'))?->stations()->pluck('name', 'id') ?? [])
                                    ->required()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                TextInput::make('weekday_need')->label('Senin–Jumat')->numeric()->minValue(0)->maxValue(50)->default(0)->required(),
                                TextInput::make('weekend_need')->label('Sabtu–Minggu')->numeric()->minValue(0)->maxValue(50)->default(0)->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Tambah stasiun')
                            ->helperText('Mis. Bar 4, Kitchen 4, CS & Server 2. Stasiun yang tidak dicantumkan = hanya minimal per shift. Dipakai saat generate jadwal.'),
                    ]),
                Section::make('Jam operasional untuk jadwal')
                    ->description('Saat generate, tiap stasiun dijaga minimal 1 orang selama jam buka, dari gabungan shift yang ada.')
                    ->visible(fn (Get $get) => BusinessLine::find($get('business_line_id'))?->usesStations() ?? false)
                    ->schema([
                        Repeater::make('operating_hours')
                            ->hiddenLabel()
                            ->columns(2)
                            ->schema([
                                CheckboxList::make('days')->label('Hari')->options(IndonesianCalendar::DAYS)->columns(4)->required()->columnSpanFull(),
                                TimePicker::make('open')->label('Buka')->seconds(false)->required(),
                                TimePicker::make('close')->label('Tutup')->seconds(false)->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Tambah jam')
                            ->helperText('Tutup lebih awal dari buka = keesokan harinya (08:00–03:00). Jam sama = 24 jam (08:00–08:00). Hari yang tidak dicentang = jam buka tidak dijaga.'),
                    ]),
                Section::make('Lokasi')
                    ->description('Dipakai untuk info jarak di portal karyawan dan geofence absensi.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('address')->label('Alamat')->maxLength(255)->columnSpanFull(),
                        TextInput::make('phone')->label('No. telepon')->tel()->maxLength(30),
                        TextInput::make('opening_hours')->label('Jam operasional')->placeholder('08.00 – 23.00')->maxLength(100),
                        TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90)->step('any')->required()
                            ->helperText('Wajib: tanpa koordinat, lokasi absen tidak bisa dicek. Ambil dari Google Maps (klik kanan titik outlet).'),
                        TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180)->step('any')->required(),
                        TextInput::make('geofence_radius_m')
                            ->label('Radius geofence (meter)')
                            ->numeric()
                            ->minValue(10)
                            ->maxValue(2000)
                            ->placeholder((string) config('absensi.default_radius_m'))
                            ->helperText('Kosongkan untuk memakai radius default.'),
                    ]),
                Section::make('Website (deganndhul.com)')
                    ->description('Outlet aktif otomatis tampil di website. Alamat, telepon, dan jam operasional diambil dari bagian Lokasi.')
                    ->columns(2)
                    ->collapsible()
                    ->schema([
                        Toggle::make('website_visible')
                            ->label('Tampil di website')
                            ->default(true)
                            ->inline(false),
                        TextInput::make('website_area')
                            ->label('Keterangan area')
                            ->placeholder('Sukolilo · dekat ITS')
                            ->maxLength(100),
                        FileUpload::make('website_photo_path')
                            ->label('Foto lokasi outlet')
                            ->helperText('Foto tampak depan outlet. Otomatis dipotong 4:3 dan diperkecil ke lebar 1600px.')
                            ->image()
                            ->imageEditor()
                            ->imageAspectRatio('4:3')
                            ->automaticallyCropImagesToAspectRatio()
                            ->automaticallyResizeImagesToWidth('1600')
                            ->disk(config('website.photo_disk'))
                            ->directory(config('website.photo_directory'))
                            ->visibility('private')
                            ->maxSize(5120)
                            ->columnSpanFull(),
                        TextInput::make('maps_url')
                            ->label('Link Google Maps (opsional)')
                            ->helperText('Kosongkan untuk memakai titik koordinat outlet.')
                            ->url()
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
