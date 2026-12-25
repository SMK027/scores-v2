<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Création / modification d'un espace.
 */
class SpaceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'color'       => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de l\'espace est requis.',
            'name.max'      => 'Le nom de l\'espace ne peut pas dépasser 100 caractères.',
            'color.regex'   => 'La couleur doit être au format #RRGGBB.',
        ];
    }
}
