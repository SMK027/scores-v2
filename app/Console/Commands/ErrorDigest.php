<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Mailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Récapitulatif horaire des nouvelles erreurs serveur par email aux superadmins,
 * puis purge des erreurs résolues et des requêtes lentes trop anciennes.
 */
class ErrorDigest extends Command
{
    protected $signature = 'scores:error-digest';

    protected $description = 'Envoie aux superadmins les erreurs serveur apparues depuis le dernier envoi et purge les anciennes';

    private const LAST_RUN_KEY = 'monitoring:digest_last_run';

    public function handle(Mailer $mailer): int
    {
        $retention = now()->subDays((int) config('scores.monitoring.retention_days', 30))->format('Y-m-d H:i:s');
        DB::table('error_reports')->whereNotNull('resolved_at')->where('resolved_at', '<', $retention)->delete();
        DB::table('slow_queries')->where('last_seen_at', '<', $retention)->delete();

        $since = (string) Cache::get(self::LAST_RUN_KEY, now()->subHour()->format('Y-m-d H:i:s'));
        $now = now()->format('Y-m-d H:i:s');
        Cache::forever(self::LAST_RUN_KEY, $now);

        $errors = DB::table('error_reports')->whereNull('resolved_at')->where('last_seen_at', '>', $since)
            ->orderByDesc('occurrences')->limit(20)->get();
        if ($errors->isEmpty() || !config('scores.monitoring.digest')) {
            $this->info('Aucune nouvelle erreur.');

            return self::SUCCESS;
        }

        $emails = DB::table('users')->where('global_role', 'superadmin')->where('account_status', 'active')
            ->whereNotNull('email')->pluck('email')->all();
        if ($emails === []) {
            return self::SUCCESS;
        }

        $url = rtrim((string) config('app.url'), '/') . '/admin/monitoring';
        $rows = '';
        foreach ($errors as $error) {
            $rows .= '<tr><td style="padding:4px 8px;border-bottom:1px solid #eee">' . (int) $error->occurrences . '</td>'
                . '<td style="padding:4px 8px;border-bottom:1px solid #eee"><strong>' . e(class_basename($error->exception_class)) . '</strong><br>'
                . e(mb_substr($error->message, 0, 200)) . '<br><small>' . e($error->file) . ':' . (int) $error->line . '</small></td></tr>';
        }
        $html = '<p>' . $errors->count() . ' erreur(s) serveur depuis le ' . e($since) . ' :</p>'
            . '<table style="border-collapse:collapse;font-family:sans-serif;font-size:14px">'
            . '<tr><th align="left" style="padding:4px 8px">Occurrences</th><th align="left" style="padding:4px 8px">Erreur</th></tr>'
            . $rows . '</table><p><a href="' . e($url) . '">Voir la supervision</a></p>';

        try {
            $mailer->sendBcc($emails, '[Scores] ' . $errors->count() . ' erreur(s) serveur', $html);
        } catch (\RuntimeException $e) {
            $this->error('Envoi impossible : ' . $e->getMessage());

            return self::FAILURE;
        }
        $this->info($errors->count() . ' erreur(s) envoyée(s) à ' . count($emails) . ' superadmin(s).');

        return self::SUCCESS;
    }
}
