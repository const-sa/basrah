<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HelpBotQuestion extends Model
{
    protected $guarded = [];

    protected $casts = [
        'answered' => 'boolean',
        'helpful' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
