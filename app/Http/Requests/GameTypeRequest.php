<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\GameType;
use Illuminate\Validation\Rule;

/**
 * Création / modification d'un type de jeu (espace ou global).
 */
class GameTypeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name'          => ['required', 'string', 'max:100'],
            'description'   => ['nullable', 'string', 'max:5000'],
            'win_condition' => ['nullable', Rule::in(GameType::WIN_CONDITIONS)],
            'min_players'   => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_players'   => ['nullable', 'integer', 'max:100', 'gte:' . max(1, (int) ($this->input('min_players') ?: 2))],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'   => 'Le nom du type de jeu est requis.',
            'max_players.gte' => 'Le nombre maximum de joueurs doit être supérieur ou égal au minimum.',
        ];
    }

    /**
     * Valeurs à enregistrer, avec les défauts historiques.
     */
    public function values(): array
    {
        $data = $this->validated();

        return [
            'name'          => $data['name'],
            'description'   => $data['description'] ?? null,
            'win_condition' => $data['win_condition'] ?? 'highest_score',
            'min_players'   => (int) ($data['min_players'] ?? 2),
            'max_players'   => isset($data['max_players']) ? (int) $data['max_players'] : null,
        ];
    }
}
