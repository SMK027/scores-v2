<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Protection CSRF Laravel ; accepte aussi le champ historique `csrf_token`
 * utilisé par les formulaires et le JavaScript de l'application.
 */
class VerifyCsrfToken extends ValidateCsrfToken
{
    protected function getTokenFromRequest($request)
    {
        $token = $request->input('csrf_token');
        if (is_string($token) && $token !== '') {
            return $token;
        }

        return parent::getTokenFromRequest($request);
    }
}
