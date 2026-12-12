<?php

return [
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'confirmed' => 'Les deux mots de passe ne sont pas identiques.',
    'email' => 'Saisissez une adresse e-mail valide.',
    'in' => 'La valeur choisie pour le champ :attribute n’est pas valide.',
    'max' => [
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'min' => [
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'password' => [
        'letters' => 'Le mot de passe doit contenir au moins une lettre.',
        'numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
    ],
    'regex' => 'Le format du champ :attribute n’est pas valide.',
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'unique' => 'Un compte existe déjà avec cette valeur pour le champ :attribute.',

    'custom' => [
        'apogee' => [
            'regex' => 'Le numéro Apogée ne contient que des chiffres (5 à 12).',
            'unique' => 'Un compte existe déjà avec ce numéro Apogée.',
        ],
        'email' => [
            'regex' => 'Utilisez votre adresse étudiante, sous la forme prenom.nom-etu@etu.univh2c.ma.',
            'unique' => 'Un compte existe déjà avec cette adresse e-mail.',
        ],
        'tel' => [
            'regex' => 'Saisissez un numéro de téléphone valide, par exemple 06 12 34 56 78.',
        ],
    ],

    'attributes' => [
        'apogee' => 'numéro Apogée',
        'email' => 'adresse e-mail',
        'niveau' => 'niveau',
        'nom' => 'nom',
        'password' => 'mot de passe',
        'prenom' => 'prénom',
        'tel' => 'téléphone',
    ],
];
