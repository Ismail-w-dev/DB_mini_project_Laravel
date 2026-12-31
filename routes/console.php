<?php

use App\Services\StandbySnapshot;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('standby:check {--deep : Compare all table counts and checksums with the published inventory}', function (StandbySnapshot $snapshot) {
    try {
        if (config('database.default') !== 'pgsql') {
            $this->error('The primary connection must be pgsql.');

            return 1;
        }

        $captured = $snapshot->open((bool) $this->option('deep'));
        if (! $captured) {
            $this->error($snapshot->problem);

            return 1;
        }

        $this->info("Standby readable. {$snapshot->tables} tables captured at {$captured}.");
        if (! config('database.standby.enabled')) {
            $this->warn('Automatic failover is disabled.');
        }

        return 0;
    } finally {
        $snapshot->close();
    }
})->purpose('Check standby access, schema and freshness without interrupting the primary');
