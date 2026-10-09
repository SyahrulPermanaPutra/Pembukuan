<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends Model
{
    protected $fillable = ['name', 'code', 'is_active'];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BookkeepingEntry::class);
    }
}
