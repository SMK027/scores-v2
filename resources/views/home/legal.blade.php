@extends('layouts.main')

@section('content')
<div class="container" style="max-width: 860px; padding-top: 2rem; padding-bottom: 3rem;">

    <h1 style="margin-bottom: 0.25rem;">Conditions Générales d'Utilisation</h1>
    <p class="text-muted" style="margin-bottom: 2.5rem;">Dernière mise à jour : {!! date('d/m/Y') !!}</p>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">1. Présentation de l'application</h2>
        <p>
            <strong>Scores</strong> est une application web de gestion de parties de jeux de société permettant
            aux utilisateurs d'enregistrer leurs scores, de suivre leurs statistiques et de se comparer
            à d'autres joueurs au sein d'espaces partagés.
        </p>
        <p>
            L'accès et l'utilisation de l'application impliquent l'acceptation pleine et entière des
            présentes conditions générales d'utilisation (CGU).
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">2. Accès au service</h2>
        <p>
            L'utilisation de Scores est réservée aux personnes physiques ayant créé un compte utilisateur.
            La création d'un compte est gratuite et ouverte à toute personne disposant d'une adresse
            e-mail valide.
        </p>
        <p>
            L'utilisateur s'engage à fournir des informations exactes lors de l'inscription et à maintenir
            ses informations à jour. Un seul compte est autorisé par personne.
        </p>
        <p>
            L'application se réserve le droit de suspendre ou supprimer tout compte ne respectant pas ces
            conditions, sans préavis ni indemnisation.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">3. Responsabilités de l'utilisateur</h2>
        <p>L'utilisateur s'engage à :</p>
        <ul style="margin: 0.5rem 0 0.5rem 1.5rem; line-height: 2;">
            <li>Ne pas usurper l'identité d'un tiers ;</li>
            <li>Ne pas utiliser le service à des fins illégales ou frauduleuses ;</li>
            <li>Ne pas tenter de compromettre la sécurité de l'application ou des comptes d'autres utilisateurs ;</li>
            <li>Ne pas publier de contenu offensant, diffamatoire ou contraire à la loi ;</li>
            <li>Conserver la confidentialité de ses identifiants de connexion.</li>
        </ul>
        <p>
            En cas de perte ou de vol de ses identifiants, l'utilisateur doit immédiatement réinitialiser
            son mot de passe via la fonction « Mot de passe oublié ».
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">4. Données personnelles</h2>
        <p>
            Les données collectées lors de l'inscription (nom d'utilisateur, adresse e-mail) sont utilisées
            exclusivement pour le fonctionnement du service. Elles ne sont ni vendues ni transmises à des
            tiers sans consentement explicite de l'utilisateur.
        </p>
        <p>
            Les données d'activité (parties enregistrées, scores, statistiques) sont stockées afin de
            fournir les fonctionnalités de l'application. L'utilisateur peut demander la suppression de son
            compte et de l'ensemble de ses données à tout moment en contactant l'administrateur.
        </p>
        <p>
            Conformément au Règlement Général sur la Protection des Données (RGPD), l'utilisateur dispose
            d'un droit d'accès, de rectification et de suppression de ses données personnelles.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">5. Espaces et contenus</h2>
        <p>
            Les espaces sont des environnements partagés créés et administrés par des utilisateurs
            (propriétaires). Le propriétaire d'un espace est responsable du contenu qui y est publié
            et de la gestion de ses membres.
        </p>
        <p>
            L'application se réserve le droit de supprimer tout espace ou contenu jugé contraire aux
            présentes CGU ou à la législation en vigueur.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">6. Disponibilité du service</h2>
        <p>
            L'application est fournie « en l'état » et sans garantie de disponibilité continue. Des
            interruptions de service peuvent survenir pour des raisons de maintenance, de mise à jour
            ou de force majeure, sans que cela ne donne droit à une quelconque indemnisation.
        </p>
        <p>
            L'éditeur ne saurait être tenu responsable de toute perte de données résultant d'une
            interruption du service.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">7. Propriété intellectuelle</h2>
        <p>
            L'ensemble des éléments constituant l'application (code source, design, logo, textes) est la
            propriété exclusive de ses développeurs. Toute reproduction ou exploitation non autorisée est
            interdite.
        </p>
        <p>
            Les contenus créés par les utilisateurs (noms de parties, commentaires, etc.) restent la
            propriété de leurs auteurs. En les publiant sur la plateforme, l'utilisateur accorde à
            l'application le droit de les afficher et de les utiliser dans le cadre du service.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">8. Modification des CGU</h2>
        <p>
            Les présentes CGU peuvent être modifiées à tout moment. Les utilisateurs seront informés
            de toute modification substantielle. La poursuite de l'utilisation du service après notification
            vaut acceptation des nouvelles conditions.
        </p>
    </div>

    <div class="card" style="padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0;">9. Droit applicable</h2>
        <p>
            Les présentes CGU sont régies par le droit français. Tout litige relatif à leur interprétation
            ou leur exécution relève de la compétence exclusive des tribunaux français.
        </p>
    </div>

    <div style="text-align: center; margin-top: 2rem;">
        <a href="/" class="btn btn-outline">← Retour à l'accueil</a>
    </div>

</div>
@endsection
