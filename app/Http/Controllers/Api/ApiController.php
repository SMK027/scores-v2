<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\IpBan;
use App\Models\Space;
use App\Models\User;
use App\Models\UserBan;
use App\Services\Jwt;
use App\Support\SpaceAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Contrôleur de base de l'API REST mobile : authentification JWT et réponses JSON.
 * json() et error() interrompent la requête (HttpResponseException).
 */
abstract class ApiController
{
    protected ?int $userId = null;

    protected ?array $userPayload = null;

    private bool $apiRequestLogged = false;

    protected function request(): Request
    {
        return request();
    }

    /**
     * Réponse JSON journalisée (interrompt la requête).
     */
    protected function json(array $data, int $status = 200): never
    {
        $this->logApiRequest($status, $data);

        throw new HttpResponseException(new JsonResponse($data, $status, [], JSON_UNESCAPED_UNICODE));
    }

    protected function error(string $message, int $status = 400): never
    {
        $this->json(['success' => false, 'message' => $message], $status);
    }

    protected function getBearerToken(): ?string
    {
        return $this->request()->bearerToken();
    }

    /**
     * Exige un JWT valide ; l'utilisateur devient l'utilisateur authentifié de la requête.
     */
    protected function requireAuth(): void
    {
        $token = $this->getBearerToken();
        if (! $token) {
            $this->error('Token d\'authentification requis.', 401);
        }

        $payload = Jwt::decode($token);
        if (! $payload || empty($payload['user_id'])) {
            $this->error('Token invalide ou expiré.', 401);
        }

        if ((new IpBan())->findActiveBan(get_client_ip())) {
            $this->error('Votre adresse IP est bannie.', 403);
        }

        if ((new UserBan())->findActiveBan((int) $payload['user_id'])) {
            $this->error('Votre compte est banni.', 403);
        }

        $this->userId = (int) $payload['user_id'];
        $this->userPayload = $payload;

        // Relire l'utilisateur pour refléter immédiatement un changement de rôle ou de statut.
        $user = User::find($this->userId);
        if (! $user) {
            $this->error('Utilisateur introuvable.', 401);
        }

        $status = (string) ($user->account_status ?? User::ACCOUNT_STATUS_ACTIVE);
        if ($status !== User::ACCOUNT_STATUS_ACTIVE || ! empty($user->is_anonymized)) {
            $this->error('Ce compte est suspendu.', 403);
        }

        $this->userPayload['global_role'] = $user->global_role;
        Auth::setUser($user);
    }

    /**
     * Vérifie l'accès à un espace et retourne l'espace et le membre.
     *
     * @return array{space: array, member: array}
     */
    protected function checkSpaceAccess(int $spaceId, array $roles = ['admin', 'manager', 'member', 'guest']): array
    {
        $space = (new Space())->findRow($spaceId);
        if (! $space) {
            $this->error('Espace introuvable.', 404);
        }

        $member = SpaceAccess::checkSpaceAccess($spaceId, (int) $this->userId, $roles);
        if (! $member) {
            $this->error('Accès non autorisé à cet espace.', 403);
        }

        return ['space' => $space, 'member' => $member];
    }

    /**
     * Corps JSON de la requête (tableau vide si absent ou invalide).
     */
    protected function getJsonBody(): array
    {
        $raw = $this->request()->getContent();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    protected function checkSpaceRestriction(int $spaceId, string $key): void
    {
        if ((new Space())->isRestricted($spaceId, $key)) {
            $this->error('Cette fonctionnalité est temporairement restreinte.', 403);
        }
    }

    protected function checkUserRestriction(string $key, ?int $userId = null): void
    {
        $targetUserId = $userId ?? $this->userId;
        if (! $targetUserId) {
            return;
        }

        $userModel = new User();
        if ($userModel->isRestricted((int) $targetUserId, $key)) {
            $user = $userModel->findRow((int) $targetUserId);
            $reason = trim((string) ($user['restriction_reason'] ?? ''));
            $message = 'Cette action est temporairement restreinte sur votre compte.';
            if ($reason !== '') {
                $message .= ' Motif: '.$reason;
            }
            $this->error($message, 403);
        }
    }

    /**
     * Journalise automatiquement les actions API (succès et échecs).
     */
    private function logApiRequest(int $status, array $responseData): void
    {
        if ($this->apiRequestLogged) {
            return;
        }
        $this->apiRequestLogged = true;

        try {
            $request = $this->request();
            $method = strtoupper($request->getMethod());
            $path = '/'.ltrim($request->path(), '/');
            $normalizedPath = preg_replace('#/\d+#', '/:id', $path) ?? $path;
            $normalizedPath = str_replace('/', '.', trim($normalizedPath, '/'));
            $normalizedPath = $normalizedPath !== '' ? $normalizedPath : 'root';
            $action = substr('api.'.strtolower($method).'.'.$normalizedPath, 0, 100);
            $success = array_key_exists('success', $responseData)
                ? (bool) $responseData['success']
                : ($status < 400);

            $details = [
                'path' => $path,
                'method' => $method,
                'status' => $status,
                'success' => $success,
                'message' => isset($responseData['message']) ? (string) $responseData['message'] : null,
                'user_agent' => $request->userAgent(),
            ];

            if (preg_match('#^/api/spaces/(\d+)#', $path, $matches)) {
                ActivityLog::logSpace((int) $matches[1], $action, $this->userId, 'api', null, $details);

                return;
            }

            if (preg_match('#^/api/competitions/(\d+)#', $path, $matches)) {
                ActivityLog::logCompetition((int) $matches[1], $action, $this->userId, 'api', null, null, $details);

                return;
            }

            ActivityLog::logAuth($action, $this->userId, $details);
        } catch (\Throwable) {
            // Ne jamais casser une réponse API à cause du logging.
        }
    }
}
