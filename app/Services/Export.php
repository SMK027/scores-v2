<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichiers téléchargeables : CSV (tableur), PDF (dompdf, rendu côté serveur) et iCalendar (.ics).
 */
class Export
{
    /** Lignes au-delà desquelles un PDF renvoie vers le CSV (dompdf est lent sur de longs tableaux). */
    public const PDF_MAX_ROWS = 500;

    /**
     * CSV pour Excel et LibreOffice en français : UTF-8 avec BOM, séparateur « ; », fins de ligne CRLF.
     * Une cellule texte commençant par = + - @ (ou tabulation) est préfixée d'une apostrophe pour
     * qu'aucun nom saisi par un utilisateur ne s'exécute comme une formule à l'ouverture.
     *
     * @param list<string>                         $header
     * @param iterable<array<int, scalar|null>>    $rows
     */
    public static function csv(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(self::csvCell(...), $header), ';', '"', '', "\r\n");
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::csvCell(...), $row), ';', '"', '', "\r\n");
            }
            fclose($out);
        }, self::filename($filename, 'csv'), [
            'Content-Type'  => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function csvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value)) {
            return str_replace('.', ',', rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'));
        }
        if (is_int($value) || is_bool($value)) {
            return (string) (int) $value;
        }
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    /**
     * PDF A4 rendu depuis une vue Blade autonome (sans ressources distantes).
     *
     * @param array<string, mixed> $data
     */
    public static function pdf(string $view, array $data, string $filename, bool $landscape = false): Response
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(resource_path('views/exports'));
        $options->setTempDir(storage_path('framework/cache'));
        $options->setFontCache(storage_path('framework/cache'));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view($view, $data + ['generatedAt' => now()])->render(), 'UTF-8');
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        return response((string) $dompdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . self::filename($filename, 'pdf') . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /**
     * Calendrier iCalendar (RFC 5545).
     *
     * @param list<array{uid: string, start: string, end: string, summary: string, description?: string, url?: string, status?: string, location?: string}> $events
     *        start / end : date-heure dans le fuseau de l'application.
     */
    public static function ics(string $filename, string $calendarName, array $events): Response
    {
        $tz = (string) config('app.timezone', 'UTC');
        $stamp = now()->utc()->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Scores//Competitions//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::icsText($calendarName)];
        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event['uid'];
            $lines[] = 'DTSTAMP:' . $stamp;
            $lines[] = 'DTSTART:' . Carbon::parse($event['start'], $tz)->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . Carbon::parse($event['end'], $tz)->utc()->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:' . self::icsText($event['summary']);
            if (!empty($event['description'])) {
                $lines[] = 'DESCRIPTION:' . self::icsText($event['description']);
            }
            if (!empty($event['location'])) {
                $lines[] = 'LOCATION:' . self::icsText($event['location']);
            }
            if (!empty($event['url'])) {
                $lines[] = 'URL:' . $event['url'];
            }
            $lines[] = 'STATUS:' . ($event['status'] ?? 'CONFIRMED');
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", array_map(self::icsFold(...), $lines)) . "\r\n", 200, [
            'Content-Type'        => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . self::filename($filename, 'ics') . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    public static function icsText(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** Lignes de 75 octets au plus, suites précédées d'un espace, sans couper un caractère UTF-8. */
    public static function icsFold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            $limit = $out === '' ? 75 : 74;
            if (strlen($current) + strlen($char) > $limit) {
                $out .= ($out === '' ? '' : "\r\n ") . $current;
                $current = '';
            }
            $current .= $char;
        }

        return $out === '' ? $current : $out . "\r\n " . $current;
    }

    /** Nom de fichier ASCII sûr : « Coupe d'été 2026 » → coupe-d-ete-2026.csv */
    public static function filename(string $name, string $extension): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) \Illuminate\Support\Str::ascii($name))), '-');

        return ($slug !== '' ? substr($slug, 0, 80) : 'export') . '.' . $extension;
    }
}
