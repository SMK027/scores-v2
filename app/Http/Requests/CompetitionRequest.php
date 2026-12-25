<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Création / modification d'une compétition.
 * Les arbitres (création) restent contrôlés par le contrôleur : ils dépendent des membres de l'espace.
 */
class CompetitionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name'                    => ['required', 'string', 'max:255'],
            'description'             => ['nullable', 'string', 'max:1000'],
            'starts_at'               => ['required', 'date'],
            'ends_at'                 => ['required', 'date', 'after_or_equal:starts_at'],
            'allowed_game_type_ids'   => ['required', 'array', 'min:1'],
            'allowed_game_type_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'                  => 'Le nom de la compétition est requis.',
            'starts_at.required'             => 'La date de début est requise.',
            'ends_at.required'               => 'La date de fin est requise.',
            'ends_at.after_or_equal'         => 'La date de fin doit être postérieure ou égale à la date de début.',
            'allowed_game_type_ids.required' => 'Vous devez sélectionner au moins un type de jeu autorisé.',
            'allowed_game_type_ids.min'      => 'Vous devez sélectionner au moins un type de jeu autorisé.',
        ];
    }

    /**
     * Identifiants uniques des types de jeu autorisés.
     *
     * @return list<int>
     */
    public function allowedGameTypeIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('allowed_game_type_ids'))));
    }
}
