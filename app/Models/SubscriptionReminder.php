<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionReminder extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'kind',
        'sent_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_on' => 'date',
        ];
    }
}
