<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'key',
        'user_id',
        'method',
        'path',
        'status_code',
        'response_body',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'response_body' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
