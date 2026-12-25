<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Création / modification d'un joueur.
 */
class PlayerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name'    => ['required', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du joueur est requis.',
        ];
    }
}
