<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('analytics:prune', function () {
    $deleted = DB::table('analytics_pageviews')->where('created_at', '<', now()->utc()->subYear())->delete();
    $this->info("Deleted {$deleted} expired analytics pageviews.");
})->purpose('Delete analytics pageviews older than 12 months');

Schedule::command('analytics:prune')->daily();
