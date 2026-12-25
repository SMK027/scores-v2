<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest as BaseFormRequest;

/**
 * Base des formulaires validés.
 *
 * L'autorisation reste dans les contrôleurs (accès à l'espace, rôle) : la requête
 * est résolue via Controller::form() une fois ces contrôles passés. En cas
 * d'erreur, Laravel redirige vers le formulaire avec les erreurs et la saisie
 * (hors mots de passe) ; le premier message est aussi affiché en bandeau.
 * Les chaînes sont nettoyées (trim, chaîne vide → null) avant validation.
 */
abstract class FormRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * TrimStrings et ConvertEmptyStringsToNull sont désactivés globalement :
     * les formulaires validés font ce nettoyage ici (hors mots de passe).
     */
    protected function prepareForValidation(): void
    {
        $clean = function (mixed $value) use (&$clean): mixed {
            if (is_array($value)) {
                return array_map($clean, $value);
            }
            if (!is_string($value)) {
                return $value;
            }
            $value = trim($value);

            return $value === '' ? null : $value;
        };

        $input = $this->all();
        foreach ($input as $key => $value) {
            if (!in_array($key, \App\Http\Controllers\Controller::SENSITIVE_INPUT, true)) {
                $input[$key] = $clean($value);
            }
        }
        $this->replace($input);
    }

    protected function failedValidation(Validator $validator): void
    {
        if (!$this->expectsJson()) {
            session()->put('flash', ['type' => 'danger', 'message' => $validator->errors()->first()]);
        }

        parent::failedValidation($validator);
    }
}
