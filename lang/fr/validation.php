<?php

declare(strict_types=1);

/*
 * Messages de validation en français (règles utilisées par l'application).
 */
return [
    'accepted'       => 'Le champ :attribute doit être accepté.',
    'after'          => 'Le champ :attribute doit être une date postérieure à :date.',
    'after_or_equal' => 'Le champ :attribute doit être une date postérieure ou égale à :date.',
    'array'          => 'Le champ :attribute doit être une liste.',
    'before'         => 'Le champ :attribute doit être une date antérieure à :date.',
    'boolean'        => 'Le champ :attribute doit être vrai ou faux.',
    'confirmed'      => 'La confirmation du champ :attribute ne correspond pas.',
    'date'           => 'Le champ :attribute n\'est pas une date valide.',
    'different'      => 'Les champs :attribute et :other doivent être différents.',
    'distinct'       => 'Le champ :attribute contient une valeur en double.',
    'email'          => 'Le champ :attribute doit être une adresse email valide.',
    'exists'         => 'La valeur sélectionnée pour :attribute est invalide.',
    'gte'            => [
        'numeric' => 'Le champ :attribute doit être supérieur ou égal à :value.',
    ],
    'hex_color'      => 'Le champ :attribute doit être une couleur hexadécimale valide.',
    'image'          => 'Le champ :attribute doit être une image.',
    'in'             => 'La valeur sélectionnée pour :attribute est invalide.',
    'integer'        => 'Le champ :attribute doit être un nombre entier.',
    'max'            => [
        'array'   => 'Le champ :attribute ne peut pas contenir plus de :max éléments.',
        'file'    => 'Le fichier :attribute ne peut pas dépasser :max kilo-octets.',
        'numeric' => 'Le champ :attribute ne peut pas être supérieur à :max.',
        'string'  => 'Le champ :attribute ne peut pas dépasser :max caractères.',
    ],
    'min'            => [
        'array'   => 'Le champ :attribute doit contenir au moins :min élément(s).',
        'file'    => 'Le fichier :attribute doit faire au moins :min kilo-octets.',
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string'  => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'numeric'        => 'Le champ :attribute doit être un nombre.',
    'regex'          => 'Le format du champ :attribute est invalide.',
    'required'       => 'Le champ :attribute est requis.',
    'required_with'  => 'Le champ :attribute est requis quand :values est renseigné.',
    'same'           => 'Les champs :attribute et :other doivent être identiques.',
    'string'         => 'Le champ :attribute doit être une chaîne de caractères.',
    'unique'         => 'La valeur du champ :attribute est déjà utilisée.',

    'attributes' => [
        'name'                     => 'nom',
        'description'              => 'description',
        'color'                    => 'couleur',
        'win_condition'            => 'condition de victoire',
        'min_players'              => 'nombre minimum de joueurs',
        'max_players'              => 'nombre maximum de joueurs',
        'user_id'                  => 'compte',
        'starts_at'                => 'date de début',
        'ends_at'                  => 'date de fin',
        'allowed_game_type_ids'    => 'types de jeu autorisés',
        'allowed_game_type_ids.*'  => 'type de jeu autorisé',
        'category'                 => 'catégorie',
        'subject'                  => 'sujet',
        'body'                     => 'message',
        'email'                    => 'adresse email',
        'username'                 => 'nom d\'utilisateur',
        'password'                 => 'mot de passe',
    ],
];
