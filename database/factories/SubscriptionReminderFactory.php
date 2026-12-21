<?php

namespace Database\Factories;

use App\Enums\SubscriptionReminderKind;
use App\Models\SubscriptionReminder;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionReminder>
 */
class SubscriptionReminderFactory extends Factory
{
    protected $model = SubscriptionReminder::class;

    private static int $anchorCursor = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'kind' => SubscriptionReminderKind::GraceStarted,
            'anchor_on' => now()->addDays(++self::$anchorCursor)->toDateString(),
            'sent_on' => today()->toDateString(),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->id,
        ]);
    }
}
