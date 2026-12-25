<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Space;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Contrôleur de base des pages web.
 *
 * redirect() et json() interrompent la requête (HttpResponseException) : ils peuvent
 * être appelés depuis les gardes (requireAuth, contrôles d'accès...) comme depuis les actions.
 */
abstract class Controller
{
    /** Champs jamais renvoyés au formulaire après une erreur. */
    public const SENSITIVE_INPUT = [
        'password', 'password_confirmation', 'current_password', 'new_password', 'new_password_confirmation',
        'confirm_password', 'code', 'token', 'csrf_token', '_token',
    ];

    protected function request(): Request
    {
        return request();
    }

    /**
     * Rend une vue Blade (le layout est déclaré dans la vue via @extends).
     */
    protected function render(string $view, array $data = []): View
    {
        return view(str_replace('/', '.', $view), $data);
    }

    /**
     * Redirige vers une URL (interrompt la requête).
     */
    protected function redirect(string $url): never
    {
        throw new HttpResponseException(new RedirectResponse($url));
    }

    /**
     * Interrompt la requête avec une réponse ou une vue déjà construite.
     */
    protected function halt(mixed $response): never
    {
        throw new HttpResponseException(\Illuminate\Support\Facades\Response::make($response));
    }

    /**
     * Retour à la page précédente (Referer), sinon vers $fallback.
     */
    protected function redirectBack(string $fallback = '/'): never
    {
        $this->redirect((string) ($this->request()->headers->get('referer') ?: $fallback));
    }

    /**
     * Message flash affiché par le layout à la prochaine page rendue.
     */
    protected function setFlash(string $type, string $message): void
    {
        session()->put('flash', ['type' => $type, 'message' => $message]);

        // Erreur sur un envoi de formulaire : conserver la saisie pour old().
        if ($type === 'danger' && !$this->request()->isMethodSafe()) {
            $this->request()->flashExcept(self::SENSITIVE_INPUT);
        }
    }

    /**
     * Valide la requête avec un FormRequest et le renvoie (validated(), helpers).
     * À appeler après les contrôles d'accès, pour qu'un visiteur non autorisé
     * soit redirigé avant toute validation.
     *
     * @template T of \App\Http\Requests\FormRequest
     * @param  class-string<T>  $formRequest
     */
    protected function form(string $formRequest): \App\Http\Requests\FormRequest
    {
        return app($formRequest);
    }

    /**
     * Réponse JSON (interrompt la requête).
     */
    protected function json(array $data, int $statusCode = 200): never
    {
        throw new HttpResponseException(new JsonResponse($data, $statusCode, [], JSON_UNESCAPED_UNICODE));
    }

    protected function jsonResponse(array $data, int $statusCode = 200): never
    {
        $this->json($data, $statusCode);
    }

    protected function isAjax(): bool
    {
        return $this->request()->ajax();
    }

    /**
     * Exige un utilisateur connecté et actif, sinon redirige vers /login.
     */
    protected function requireAuth(): void
    {
        if (! Auth::check()) {
            if ($this->isAjax()) {
                $this->jsonResponse(['success' => false, 'message' => 'Vous devez être connecté.'], 401);
            }
            $this->setFlash('warning', 'Vous devez être connecté pour accéder à cette page.');
            $this->redirect('/login');
        }

        /** @var User $user */
        $user = Auth::user();
        $status = (string) ($user->account_status ?? User::ACCOUNT_STATUS_ACTIVE);
        $isImpersonating = session('impersonator_id') !== null;
        if (($status !== User::ACCOUNT_STATUS_ACTIVE || ! empty($user->is_anonymized)) && ! $isImpersonating) {
            $this->logoutSession();
            $this->setFlash('warning', 'Votre compte est désactivé ou suspendu.');
            $this->redirect('/login');
        }
    }

    /**
     * Exige un rôle global parmi $roles.
     *
     * @param  list<string>  $roles
     */
    protected function requireGlobalRole(array $roles): void
    {
        $this->requireAuth();
        if (! in_array(current_global_role(), $roles, true)) {
            $this->setFlash('danger', 'Vous n\'avez pas les permissions nécessaires.');
            $this->redirect('/');
        }
    }

    /**
     * Champs POST nettoyés (trim, chaîne vide si absent).
     *
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    protected function getPostData(array $fields): array
    {
        $data = [];
        foreach ($fields as $field) {
            $value = $this->request()->post($field);
            $data[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $data;
    }

    /**
     * Fichiers envoyés, au format $_FILES (name, type, tmp_name, error, size).
     *
     * @return array<string, array{name: string, type: string, tmp_name: string, error: int, size: int}>
     */
    protected function uploadedFiles(): array
    {
        $files = [];
        foreach ($this->request()->allFiles() as $key => $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $files[$key] = [
                    'name' => $file->getClientOriginalName(),
                    'type' => (string) $file->getClientMimeType(),
                    'tmp_name' => $file->getPathname(),
                    'error' => $file->getError(),
                    'size' => (int) $file->getSize(),
                ];
            }
        }

        return $files;
    }

    protected function getCurrentUserId(): ?int
    {
        return current_user_id();
    }

    /**
     * Déconnecte l'utilisateur et invalide la session.
     */
    protected function logoutSession(): void
    {
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
    }

    /**
     * Redirige si une fonctionnalité est restreinte pour l'espace.
     */
    protected function checkSpaceRestriction(int $spaceId, string $key): void
    {
        if ((new Space())->isRestricted($spaceId, $key)) {
            $this->setFlash('danger', 'Cette fonctionnalité est temporairement restreinte par l\'administration du site.');
            $this->redirect('/spaces/'.$spaceId);
        }
    }

    /**
     * Redirige si une action est restreinte pour l'utilisateur.
     */
    protected function checkUserRestriction(string $key, ?int $userId = null, ?string $redirectUrl = null): void
    {
        $targetUserId = $userId ?? $this->getCurrentUserId();
        if (! $targetUserId) {
            return;
        }

        $userModel = new User();
        if ($userModel->isRestricted($targetUserId, $key)) {
            $user = $userModel->findRow($targetUserId);
            $reason = trim((string) ($user['restriction_reason'] ?? ''));
            $message = 'Cette action est temporairement restreinte sur votre compte.';
            if ($reason !== '') {
                $message .= ' Motif: '.$reason;
            }

            if ($this->isAjax()) {
                $this->jsonResponse(['success' => false, 'message' => $message], 403);
            }

            $this->setFlash('danger', $message);
            $this->redirect($redirectUrl ?? '/');
        }
    }
}
