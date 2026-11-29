<?php

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar akun di panel admin: logo Degan Ndhul, bukan inisial polos.
 */
class BrandAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        return asset('images/website/logo-mark.png');
    }
}
