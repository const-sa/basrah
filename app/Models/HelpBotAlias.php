<?php

namespace App\Models;

use App\Services\HelpBot\ArabicText;
use Illuminate\Database\Eloquent\Model;

class HelpBotAlias extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (HelpBotAlias $alias) {
            $alias->normalized = ArabicText::normalize($alias->question);
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
