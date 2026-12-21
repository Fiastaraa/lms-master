<?php

namespace App\Models;

use App\Enums\SubscriptionReminderKind;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SubscriptionReminderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionReminder extends Model
{
    /** @use HasFactory<SubscriptionReminderFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'kind',
        'anchor_on',
        'sent_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SubscriptionReminderKind::class,
            'anchor_on' => 'date',
            'sent_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
