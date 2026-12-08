<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;

/**
 * queue:work memproses banyak job dalam satu proses.
 * Konteks tenant dan tim izin di awal job dikosongkan, lalu
 * konteks pemanggil (request yang sama, pada queue sync) dipulihkan.
 */
class IsolateQueuedJobs
{
    /**
     * @var list<array{0: ?Tenant, 1: int|string|null}>
     */
    private array $stack = [];

    public function register(): void
    {
        Queue::before(function (JobProcessing $event): void {
            unset($event);

            $this->stack[] = [TenantContext::get(), getPermissionsTeamId()];
            TenantContext::forget();
            setPermissionsTeamId(null);
        });

        Queue::after(function (JobProcessed $event): void {
            unset($event);
            $this->restore();
        });

        Queue::exceptionOccurred(function (JobExceptionOccurred $event): void {
            unset($event);
            $this->restore();
        });
    }

    private function restore(): void
    {
        $frame = array_pop($this->stack);

        if (! is_array($frame)) {
            TenantContext::forget();
            setPermissionsTeamId(null);

            return;
        }

        TenantContext::set($frame[0]);
        setPermissionsTeamId($frame[1]);
    }
}
