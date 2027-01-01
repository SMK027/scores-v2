<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use App\View\Composers\LayoutComposer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Support\SiteSettings::class);

        // Supervision : compte du staff réel transmis pendant une prise de contrôle (voir ScoresSupervisionClient).
        // extend() plutôt que singleton() : le fournisseur du package est enregistré après celui-ci.
        $this->app->extend(\LeoFranz\SupervisionClient\SupervisionClient::class, fn ($client, $app) => $client::class === \LeoFranz\SupervisionClient\SupervisionClient::class
            ? new \App\Support\ScoresSupervisionClient(
                $app['config']['supervision'],
                new \LeoFranz\SupervisionClient\LocalStore($app['config']['supervision.storage_path'], $app['config']['supervision.key']),
            )
            : $client);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        \App\Auth\Abilities::register();
        View::composer('layouts.main', LayoutComposer::class);
        \App\Services\StatsCache::register();
        \App\Services\PlayerStats::register();
        \App\Services\GameEvents::register();
        \App\Services\Notifier::register();
        \App\Realtime\Realtime::register();
        \App\Monitoring\SlowQueryRecorder::register();

        // /up (sonde du proxy / de Docker) : en échec si la base ne répond pas.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Events\DiagnosingHealth::class, function (): void {
            if (\App\Monitoring\HealthCheck::database()['status'] !== 'ok') {
                throw new \RuntimeException('Base de données injoignable.');
            }
        });
    }

    /**
     * Limiteurs utilisés par le middleware throttle (voir routes/web.php et routes/api.php).
     * La connexion par mot de passe garde en plus son propre blocage (login_attempts).
     */
    private function configureRateLimiting(): void
    {
        // Inscription, mot de passe oublié, renvoi de code : envoi d'emails, cible du spam.
        RateLimiter::for('auth-email', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Saisie d'un code ou d'un mot de passe : freine l'énumération.
        RateLimiter::for('auth-code', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Tickets de contact : par compte (ou IP si déconnecté).
        RateLimiter::for('contact', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));
    }
}
