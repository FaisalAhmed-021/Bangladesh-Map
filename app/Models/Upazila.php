<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Upazila extends Model
{
    protected $fillable = ['district_id', 'slug', 'name', 'bn_name', 'kind'];

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }
}
