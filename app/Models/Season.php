<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saison d'un espace (jours entiers, bornes incluses, sans chevauchement entre saisons).
 */
class Season extends Model
{
    protected $table = 'seasons';

    public $timestamps = false;

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /** @return list<array<string, mixed>> Saisons de l'espace, la plus récente d'abord, avec leur état. */
    public function findBySpace(int $spaceId): array
    {
        $today = now()->toDateString();

        return array_map(static function (array $s) use ($today): array {
            $s['state'] = $s['ends_on'] < $today ? 'past' : ($s['starts_on'] > $today ? 'upcoming' : 'current');

            return $s;
        }, static::rows($this->q()->where('space_id', $spaceId)->orderByDesc('starts_on')));
    }

    public function findInSpace(int $spaceId, int $seasonId): ?array
    {
        return static::row($this->q()->where('space_id', $spaceId)->whereKey($seasonId));
    }

    public function current(int $spaceId): ?array
    {
        $today = now()->toDateString();

        return static::row($this->q()->where('space_id', $spaceId)->where('starts_on', '<=', $today)->where('ends_on', '>=', $today));
    }

    /** Une autre saison de l'espace recouvre-t-elle [startsOn, endsOn] ? */
    public function overlaps(int $spaceId, string $startsOn, string $endsOn, ?int $exceptId = null): ?array
    {
        return static::row($this->q()
            ->where('space_id', $spaceId)
            ->where('starts_on', '<=', $endsOn)
            ->where('ends_on', '>=', $startsOn)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId)));
    }

    /**
     * Contrôle d'une saison saisie (web et API) : message d'erreur, ou null si elle est valide.
     */
    public function validationError(int $spaceId, string $name, string $startsOn, string $endsOn, ?int $exceptId = null): ?string
    {
        $valid = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

        $error = match (true) {
            $name === '' || mb_strlen($name) > 100 => 'Le nom est obligatoire (100 caractères au plus).',
            !$valid($startsOn) || !$valid($endsOn) => 'Les dates de début et de fin sont obligatoires.',
            $endsOn < $startsOn                     => 'La fin doit être le même jour que le début ou après.',
            default                                 => null,
        };
        if ($error === null && ($overlap = $this->overlaps($spaceId, $startsOn, $endsOn, $exceptId)) !== null) {
            $error = 'Ces dates recouvrent la saison « ' . $overlap['name'] . ' ».';
        }

        return $error;
    }

    /**
     * Saison demandée (?season=) ou aucune (tout l'historique) ; bornes en jours et en instants.
     *
     * @return array{season: ?array<string, mixed>, from_day: ?string, to_day: ?string, from: ?string, to: ?string}
     */
    public static function resolve(int $spaceId, mixed $seasonId): array
    {
        $season = is_numeric($seasonId) ? (new self())->findInSpace($spaceId, (int) $seasonId) : null;
        if ($season === null) {
            return ['season' => null, 'from_day' => null, 'to_day' => null, 'from' => null, 'to' => null];
        }

        return [
            'season'   => $season,
            'from_day' => (string) $season['starts_on'],
            'to_day'   => (string) $season['ends_on'],
            'from'     => $season['starts_on'] . ' 00:00:00',
            'to'       => $season['ends_on'] . ' 23:59:59',
        ];
    }
}
