<?php

namespace App\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        try {
            if (Schema::hasTable('cache')) {
                $enforceBrowser = Cache::get('cbt:override:enforce_exam_browser_check');
                if (is_bool($enforceBrowser)) {
                    config(['exam.enforce_browser_check' => $enforceBrowser]);
                }
            }
        } catch (Throwable) {
            // Abaikan saat database / tabel cache belum tersedia.
        }
    }
}
