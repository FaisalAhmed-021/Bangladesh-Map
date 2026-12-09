<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Place extends Model
{
    public const CATEGORIES = [
        'tourist' => 'Tourist attraction',
        'historical' => 'Historical site',
        'nature' => 'Nature & park',
        'religious' => 'Religious place',
        'education' => 'Education & culture',
        'market' => 'Market & food',
        'government' => 'Government & landmark',
        'other' => 'Other',
    ];

    protected $fillable = [
        'name', 'bn_name', 'category', 'summary', 'description', 'address',
        'latitude', 'longitude', 'division_id', 'district_id', 'upazila_id', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PlaceImage::class)->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id');
    }
}
