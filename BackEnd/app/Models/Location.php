<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = ['name', 'spot', 'latitude', 'longitude'];

    public function stationAttributes(?int $machinesCount = null): array
    {
        return $this->only(['id', 'name', 'spot', 'latitude', 'longitude'])
            + ['machines_count' => (int) ($machinesCount ?? $this->machines_count ?? $this->machines()->count())];
    }

    public function machines(): HasMany
    {
        return $this->hasMany(RvmMachine::class);
    }
}
