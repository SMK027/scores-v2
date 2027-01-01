<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Middleware\Idempotency;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

/**
 * Synchronisation groupée de la file hors connexion de l'application mobile.
 *
 * POST /api/sync
 * Body : {
 *   actions: [{ key, method, path, body?, produces?: { ref, field } }],   // 50 au plus, dans l'ordre
 *   refs?:   { "L123": 456 }                                              // références déjà connues
 * }
 *
 * Chaque action est rejouée comme une requête interne avec le même jeton et son Idempotency-Key :
 * mêmes contrôles et mêmes réponses qu'un appel direct, sans double application.
 * Les marqueurs « {{L123}} » du chemin et du corps sont remplacés par les identifiants réels,
 * y compris ceux produits par une action précédente du même envoi (produces.field, ex. « game.id »).
 *
 * Réponse : { success, results: [{ key, status, body, replayed }], refs, stopped }
 * Le traitement s'arrête à la première erreur passagère (jeton expiré, session en pause, serveur) :
 * les actions suivantes ne sont pas tentées et restent en file côté mobile.
 */
class SyncApiController extends ApiController
{
    private const MAX_ACTIONS = 50;

    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function sync(): never
    {
        $outer = $this->request();
        if (Idempotency::scopeFor($outer) === null) {
            $this->error('Token invalide ou expiré.', 401);
        }

        $body = $this->getJsonBody();
        $actions = $body['actions'] ?? null;
        if (! is_array($actions) || $actions === [] || ! array_is_list($actions)) {
            $this->error('Aucune action à synchroniser.', 422);
        }
        if (count($actions) > self::MAX_ACTIONS) {
            $this->error('Trop d\'actions en un envoi (' . self::MAX_ACTIONS . ' au plus).', 422);
        }

        $refs = [];
        foreach ((array) ($body['refs'] ?? []) as $ref => $id) {
            if (is_string($ref) && preg_match('/^L\d{1,18}$/', $ref) && is_numeric($id) && (int) $id > 0) {
                $refs[$ref] = (int) $id;
            }
        }

        $results = [];
        $stopped = false;
        foreach ($actions as $action) {
            $result = $this->runAction(is_array($action) ? $action : [], $refs, $outer);
            $results[] = $result;
            if (self::isTransient($result['status'], $result['body'])) {
                $stopped = true;
                break;
            }
        }

        $this->json(['success' => true, 'results' => $results, 'refs' => (object) $refs, 'stopped' => $stopped]);
    }

    /**
     * Erreur passagère : l'action pourra réussir plus tard sans être modifiée.
     *
     * @param  array<string, mixed>|null  $body
     */
    public static function isTransient(int $status, ?array $body): bool
    {
        if (in_array($status, [401, 408, 409, 423, 425, 429], true) || $status >= 500) {
            return $status !== 409 || ($body['code'] ?? null) === 'idempotency_in_progress';
        }

        return $status === 403 && (! empty($body['paused']) || ! empty($body['competition_paused']));
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<string, int>  $refs
     * @return array{key: string, status: int, body: array<string, mixed>|null, replayed: bool}
     */
    private function runAction(array $action, array &$refs, Request $outer): array
    {
        $key = is_string($action['key'] ?? null) ? $action['key'] : '';
        $method = strtoupper(is_string($action['method'] ?? null) ? $action['method'] : '');
        $path = is_string($action['path'] ?? null) ? $action['path'] : '';
        $fail = fn (int $status, string $message) => ['key' => $key, 'status' => $status, 'body' => ['success' => false, 'message' => $message], 'replayed' => false];

        if ($key === '' || ! in_array($method, self::WRITE_METHODS, true)) {
            return $fail(422, 'Action invalide.');
        }
        if (! preg_match('#^/api/[A-Za-z0-9/_{}\-]+$#', $path) || str_starts_with($path, '/api/sync')) {
            return $fail(422, 'Chemin d\'action invalide.');
        }

        $encoded = json_encode($action['body'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE) ?: '{}';
        $missing = false;
        $replace = function (array $m) use (&$refs, &$missing): string {
            if (! isset($refs[$m[1]])) {
                $missing = true;

                return $m[0];
            }

            return (string) $refs[$m[1]];
        };
        $path = (string) preg_replace_callback('/\{\{(L\d{1,18})\}\}/', $replace, $path);
        // Dans le corps, « "{{L1}}" » devient un nombre ; un marqueur dans une chaîne est remplacé sur place.
        $encoded = (string) preg_replace_callback('/"\{\{(L\d{1,18})\}\}"/', $replace, $encoded);
        $encoded = (string) preg_replace_callback('/\{\{(L\d{1,18})\}\}/', $replace, $encoded);
        if ($missing) {
            return $fail(424, 'Cette action dépend d\'une action qui n\'a pas abouti.');
        }

        $server = [
            'HTTP_AUTHORIZATION' => (string) $outer->header('Authorization'),
            'HTTP_ACCEPT'        => 'application/json',
            'CONTENT_TYPE'       => 'application/json',
            'REMOTE_ADDR'        => (string) $outer->server('REMOTE_ADDR', '127.0.0.1'),
            'HTTP_USER_AGENT'    => (string) $outer->userAgent(),
            'HTTP_' . strtoupper(str_replace('-', '_', Idempotency::HEADER)) => $key,
        ];
        $sub = Request::create($path, $method, [], [], [], $server, $encoded);

        $app = app();
        try {
            $response = $app->make(Kernel::class)->handle($sub);
        } finally {
            // La requête interne a remplacé la requête courante du conteneur : on la restaure.
            $app->instance('request', $outer);
            Facade::clearResolvedInstance('request');
        }

        $status = $response->getStatusCode();
        $decoded = json_decode((string) $response->getContent(), true);
        $decoded = is_array($decoded) ? $decoded : null;

        $produces = $action['produces'] ?? null;
        if ($status >= 200 && $status < 300 && is_array($produces)) {
            $ref = $produces['ref'] ?? null;
            $id = data_get($decoded, (string) ($produces['field'] ?? ''));
            if (is_string($ref) && preg_match('/^L\d{1,18}$/', $ref) && is_numeric($id) && (int) $id > 0) {
                $refs[$ref] = (int) $id;
            }
        }

        return [
            'key'      => $key,
            'status'   => $status,
            'body'     => $decoded,
            'replayed' => $response->headers->get('Idempotent-Replay') === 'true',
        ];
    }
}
