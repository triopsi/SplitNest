<?php

use Illuminate\Support\Facades\Schedule;

/** Write an observable marker only in the disposable production-image smoke-test container. */
Schedule::call(function (): void {
    file_put_contents(storage_path('scheduler-smoke.txt'), "ran\n", FILE_APPEND);
})->everyMinute();
