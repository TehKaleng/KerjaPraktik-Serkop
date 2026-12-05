<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

/**
 * Supaya website berjalan benar saat dibuka lewat Cloudflare Tunnel (https://xxxx.trycloudflare.com).
 *
 * - Header X-Forwarded-* dari Cloudflare dipercaya, jadi Laravel tahu request aslinya https.
 * - Semua URL (aset, tautan email verifikasi, tautan bertanda halaman konfirmasi) memakai APP_URL.
 *
 * Saat APP_URL masih http://localhost, provider ini tidak mengubah apa pun.
 */
class TunnelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        TrustProxies::at('*');

        $appUrl = (string) config('app.url');

        if (str_starts_with($appUrl, 'https://')) {
            URL::forceRootUrl($appUrl);
            URL::forceScheme('https');
        }
    }
}