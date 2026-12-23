<?php

namespace App\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Module 2 and Module 3 remain decoupled: an authorised user creates
        // template-backed Creative Briefs for an approved Project via Module 3.

        if (app()->isLocal() && empty(ini_get('curl.cainfo')) && is_file('C:\\laragon\\etc\\ssl\\cacert.pem')) {
            Http::globalOptions(['verify' => 'C:\\laragon\\etc\\ssl\\cacert.pem']);
        }
    }
}
