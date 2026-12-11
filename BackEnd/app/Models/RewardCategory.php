<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RewardCategory extends Model
{
    protected $fillable = ['name', 'name_en', 'name_id', 'slug'];

    public function items(): HasMany
    {
        return $this->hasMany(RewardItem::class);
    }

    public function labels(): array
    {
        return $this->only(['id', 'name', 'name_en', 'name_id']);
    }
}
