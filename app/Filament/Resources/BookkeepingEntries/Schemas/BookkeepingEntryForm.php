<?php

namespace App\Filament\Resources\BookkeepingEntries\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Schema;

class BookkeepingEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('outlet_id')
                    ->relationship('outlet', 'name')
                    ->required(),
                DatePicker::make('entry_date')
                    ->required(),
                TextInput::make('shift')
                    ->required()
                    ->numeric(),
                Select::make('employee_id')
                    ->relationship('employee', 'name'),
                TimePicker::make('start_time'),
                TimePicker::make('end_time'),
                TextInput::make('transaksi')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('cash')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('qris')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('gofood')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('grabfood')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('spfood')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('tf_pesanan')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('selisih')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('created_by')
                    ->numeric(),
            ]);
    }
}
