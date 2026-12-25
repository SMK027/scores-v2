<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Protection CSRF Laravel ; accepte aussi le champ historique `csrf_token`
 * utilisé par les formulaires et le JavaScript de l'application.
 */
class VerifyCsrfToken extends PreventRequestForgery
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
