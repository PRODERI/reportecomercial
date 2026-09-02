<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DataSnapshot extends Model
{
    protected $fillable = ['source', 'extracted_at', 'status', 'error_message', 'payload'];

    protected $casts = [
        'extracted_at' => 'datetime',
        'payload' => 'array',
    ];

    public function scopeLatestForSource(Builder $query, string $source): Builder
    {
        return $query->where('source', $source)->latest('extracted_at');
    }
}
