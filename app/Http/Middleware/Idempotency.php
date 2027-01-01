<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Jwt;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotence des écritures de l'API mobile.
 *
 * Une requête POST/PUT/PATCH/DELETE portant l'en-tête « Idempotency-Key » n'est appliquée qu'une fois
 * par portée (utilisateur ou session d'arbitrage, lue dans le JWT) : un nouvel envoi de la même clé
 * renvoie la réponse mémorisée (en-tête « Idempotent-Replay: true »). Seules les réponses 2xx sont
 * mémorisées : une erreur libère la clé pour qu'un nouvel essai soit réellement exécuté.
 */
class Idempotency
{
    public const HEADER = 'Idempotency-Key';

    /** Délai après lequel une clé restée « en cours » (processus interrompu) est libérée. */
    private const STALE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header(self::HEADER, '');
        if ($key === '' || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key)) {
            return $this->error('Clé d\'idempotence invalide.', 400, 'idempotency_invalid');
        }

        $scope = self::scopeFor($request);
        if ($scope === null) {
            // Sans jeton valide, le contrôleur répondra 401 : rien à mémoriser.
            return $next($request);
        }

        $path = '/' . ltrim($request->path(), '/');
        $existing = DB::table('idempotency_keys')->where('scope', $scope)->where('idem_key', $key)->first();

        if ($existing) {
            if ($existing->method !== $request->method() || $existing->path !== $path) {
                return $this->error('Cette clé d\'idempotence a déjà servi pour une autre requête.', 422, 'idempotency_mismatch');
            }
            if ($existing->completed_at !== null) {
                $replay = new Response((string) $existing->response_body, (int) $existing->status_code, ['Content-Type' => 'application/json']);
                $replay->headers->set('Idempotent-Replay', 'true');

                return $replay;
            }
            if (strtotime((string) $existing->created_at) > time() - self::STALE_SECONDS) {
                return $this->error('Cette action est déjà en cours de traitement.', 409, 'idempotency_in_progress');
            }
            DB::table('idempotency_keys')->where('id', $existing->id)->delete();
        }

        try {
            $id = DB::table('idempotency_keys')->insertGetId([
                'scope'      => $scope,
                'idem_key'   => $key,
                'method'     => $request->method(),
                'path'       => mb_substr($path, 0, 255),
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            // Même clé reçue en parallèle.
            return $this->error('Cette action est déjà en cours de traitement.', 409, 'idempotency_in_progress');
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            DB::table('idempotency_keys')->where('id', $id)->delete();
            throw $e;
        }

        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            DB::table('idempotency_keys')->where('id', $id)->update([
                'status_code'   => $status,
                'response_body' => (string) $response->getContent(),
                'completed_at'  => now(),
            ]);
        } else {
            DB::table('idempotency_keys')->where('id', $id)->delete();
        }

        return $response;
    }

    /**
     * Portée de la clé d'après le JWT : « user:{id} » ou « referee:{session_id} », null sans jeton valide.
     */
    public static function scopeFor(Request $request): ?string
    {
        $token = $request->bearerToken();
        if (! $token) {
            return null;
        }
        $payload = Jwt::decode($token);
        if (! $payload) {
            return null;
        }
        if (($payload['type'] ?? null) === 'referee' && ! empty($payload['session_id'])) {
            return 'referee:' . (int) $payload['session_id'];
        }
        if (! empty($payload['user_id'])) {
            return 'user:' . (int) $payload['user_id'];
        }

        return null;
    }

    private function error(string $message, int $status, string $code): JsonResponse
    {
        return new JsonResponse(['success' => false, 'code' => $code, 'message' => $message], $status, [], JSON_UNESCAPED_UNICODE);
    }
}
