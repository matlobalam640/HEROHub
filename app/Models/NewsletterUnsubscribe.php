<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsletterUnsubscribe extends Model
{
    protected $fillable = [
        'email',
        'reason',
        'unsubscribed_at',
    ];

    protected $casts = [
        'unsubscribed_at' => 'datetime',
    ];
}
