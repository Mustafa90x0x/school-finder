<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReadinessStep extends Model
{
    protected $fillable = [
        'organization_id',
        'code',
        'category',
        'title',
        'description',
        'status',
        'done_at',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'done_at' => 'datetime',
            'sort' => 'integer',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}