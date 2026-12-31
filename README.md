# Scores — Application de gestion de parties de jeux

Application web PHP complète pour enregistrer et suivre vos parties de jeux de société, jeux de cartes et autres jeux entre amis.

## Fonctionnalités

- **Espaces collaboratifs** : créez des espaces de jeu, invitez des membres avec des rôles (admin, gestionnaire, membre, invité)
- **Types de jeu** : configurez vos jeux avec différentes conditions de victoire (score le plus élevé/bas, victoire/défaite, classement)
- **Joueurs** : gérez les joueurs de votre groupe, liez-les optionnellement à des comptes utilisateurs
- **Parties** : créez et suivez des parties avec statuts (en attente, en cours, en pause, terminée)
- **Manches & Scores** : enregistrez les scores manche par manche avec calcul automatique des totaux et du classement
- **Commentaires** : commentez les parties en temps réel
- **Statistiques** : tableaux de bord avec top joueurs, taux de victoire, activité mensuelle, stats par type de jeu
- **Recherche** : recherchez joueurs, types de jeu, parties et commentaires dans un espace
- **Administration** : panneau d'admin global pour la gestion des utilisateurs et espaces
- **Profils** : page de profil avec avatar, bio et changement de mot de passe
- **Responsive** : interface adaptée mobile, tablette et desktop
- **Compétitions** : sessions d'arbitrage, écran géant public (lien secret révocable, temps réel) et tableau à élimination directe (têtes de série selon le classement de l'espace, exemptions, petite finale, qualification automatique)
- **Saisons, records et badges** : classements et statistiques par période, records d'espace, badges de profil
- **Exports** : CSV et PDF d'une partie, du classement d'un espace ou d'une saison et du leaderboard ; agenda `.ics` des compétitions
- **Notifications** : dans l'appli, push mobile et email, réglables par type d'événement (`/profile/notifications`)
- **Double authentification** : application TOTP, codes de secours et clés de sécurité WebAuthn ; obligatoire pour les rôles admin et superadmin

## Prérequis

- Docker & Docker Compose
- ou PHP 8.4+, MariaDB 10.11+, Apache/Nginx, Composer

## Installation avec Docker (développement)

```bash
cp .env.example .env
# Générer APP_KEY (ou : docker compose -f docker-compose.dev.yml run --rm app php artisan key:generate)
php artisan key:generate

docker compose -f docker-compose.dev.yml up -d --build
```

Au démarrage, le conteneur `app` installe les dépendances Composer si besoin, applique les migrations
(`php artisan migrate`) puis lance Apache et le planificateur Laravel (cron).

| Service | URL (ports réglables dans `.env`) |
|---------|-----------------------------------|
| Application | http://localhost:8082 (`APP_HOST_PORT`) |
| phpMyAdmin | http://localhost:8081 (`PMA_HOST_PORT`) |
| Mailpit (emails capturés) | http://localhost:8025 (`MAILPIT_UI_PORT`) |
| MariaDB | `localhost:3307` (`DB_HOST_PORT`) |

Le fichier `docker-compose.yml` est celui du **VPS** (Traefik, réseau `proxy` externe).

### Image de production

Le `Dockerfile` a deux cibles. `dev` (docker-compose.dev.yml) : code monté depuis l'hôte, php.ini de
développement. `prod` (docker-compose.yml) : code, dépendances Composer sans paquets de dev
(autoloader optimisé) et assets Vite compilés dans l'image ; php.ini de production, OPcache sans
revalidation des fichiers. Seuls `data/uploads` et `storage/` sont montés ; la configuration vient de
`env_file: .env`.

Déploiement sur le VPS :

```bash
git pull
docker compose up -d --build   # reconstruit l'image : chaque déploiement repart d'une image neuve
```

Une erreur Composer ou Vite fait désormais échouer la construction (plus de `|| true`).

### Assets front (Vite)

Les styles (`resources/css/`, découpés par composant et importés par `resources/css/app.css`) et le
JavaScript (`resources/js/`) sont compilés par Vite dans `public/build/` (non versionné) :

```bash
npm install
npm run build   # compilation unique, à relancer après chaque modification (l'image de prod le fait seule)
npm run dev     # ou : serveur de dev avec rechargement à chaud sur http://localhost:5173
```

Sans `public/build/manifest.json` (ni serveur de dev), les pages s'affichent sans mise en forme.

Composants à connaître pour les vues :

- **Auto-complétion** : préférer `<select data-combobox>` (ou `multiple`) à une liste fixe dès
  que la liste vient des données (joueurs, types de jeu, espaces, membres). Le `<select>` reste
  envoyé et validé normalement ; `data-hint` / `data-badge` sur une option ajoutent un texte
  secondaire ou une étiquette, `disabled` la rend non sélectionnable, `data-autosubmit` envoie le
  formulaire au choix et `data-combobox-url` complète les options par une recherche serveur.
  Un champ texte libre peut recevoir des suggestions avec `data-suggest-url` (réponse JSON
  `[{value, label, hint}]`, ex. `/admin/users/search`). Les petites listes fixes (statut, rôle,
  unité) restent des `<select>` classiques.
- **Recherche globale** (`Ctrl+K` / `Cmd+K`, ou bouton de la barre) : palette
  `resources/js/modules/command-palette.js`. Pages et actions listées selon les droits dans
  `partials/command_palette.blade.php` ; données de tous les espaces de l'utilisateur (espaces,
  joueurs, types de jeu, compétitions, parties par numéro, type, notes ou participant) et comptes
  utilisateurs pour le personnel via `GET /search/global?q=`.
- **Tableaux** : tout `.table-responsive > table.table` d'au moins 10 lignes reçoit un filtre
  rapide (raccourci `/`) et la bascule de densité ; `data-table-toolbar="on|off"` force ou retire
  la barre (`data-table-filter-placeholder` / `data-table-filter-label` pour le texte du champ). Les colonnes numériques sont détectées et alignées à droite (classe `num`).

### Temps réel (Laravel Reverb)

Le service `reverb` (port hôte `REVERB_HOST_PORT`, 8083 par défaut) diffuse des signaux sur des canaux
privés : notifications d'un compte (`user.{id}`), salons (`lobby.{id}`) et parties en ligne
(`play.{id}`). Un signal ne contient pas l'état : la page relit l'endpoint JSON habituel. Sans Reverb
(`BROADCAST_CONNECTION=null`) ou si la connexion tombe, les pages reviennent au polling ; une fois
connectées, le polling ralentit et ne sert plus que de filet de sécurité.

Variables : `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` ; `REVERB_HOST/PORT/SCHEME` pour
l'application PHP (réseau Docker : `reverb`, `8080`, `http`) ; `REVERB_CLIENT_HOST/PORT/SCHEME` pour le
navigateur ; `REVERB_ALLOWED_ORIGINS` (noms d'hôte). L'origine WebSocket est ajoutée à la CSP. En
production, Traefik route `/app/` du domaine principal vers le conteneur `reverb`.
Après modification de ces variables : `docker compose up -d --force-recreate app reverb`
(`env_file` n'est relu qu'à la création des conteneurs).

### Variables d'environnement

| Variable | Rôle |
|----------|------|
| `APP_KEY` | Clé Laravel (sessions, cookies chiffrés) — `php artisan key:generate` |
| `APP_URL`, `APP_DEBUG`, `APP_ENV` | URL publique (liens des emails), mode debug, `local`/`production` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Connexion MariaDB |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_*` | SMTP |
| `JWT_SECRET` | Secret de signature des jetons de l'API mobile et des cartes de membre |
| `SESSION_SECURE_COOKIE` | Cookies de session/CSRF/« se souvenir de moi » en HTTPS uniquement ; `true` par défaut quand `APP_ENV=production` |
| `TRUSTED_PROXIES` | Optionnel, proxies (IP/CIDR séparés par des virgules) autorisés à transmettre l'IP client via `X-Forwarded-For` ; défaut : localhost + réseaux privés |
| `EXPO_ACCESS_TOKEN` | Optionnel, authentifie les appels à l'API Expo Push |

Les anciens noms (`DB_NAME`, `DB_USER`, `DB_PASS`, `SMTP_*`) restent acceptés en repli.

### Migration d'une installation existante (avant Laravel)

1. Dans `.env` : **renommer** `APP_KEY` en `JWT_SECRET` (même valeur : les jetons mobiles et signatures
   de cartes déjà émis restent valides), puis générer un nouveau `APP_KEY` avec `php artisan key:generate`.
2. Passer `APP_ENV=production` et `APP_DEBUG=false`.
3. Redéployer : `php artisan migrate` détecte les migrations SQL historiques déjà appliquées
   (table `migrations`) et n'applique que celles qui manquent. Laravel suit ses propres migrations
   dans `laravel_migrations`.
4. Les tâches cron `bin/*.php` sont remplacées par le planificateur (voir plus bas).
5. Les mots de passe des sessions d'arbitrage sont hachés par la migration : ils restent valides mais ne
   sont plus consultables. Un nouveau mot de passe s'affiche une seule fois à la création ou après 🔑.
   Les exports d'espace ne contiennent plus ces mots de passe (à réinitialiser après un import).
6. Lancer `bin/audit-uploads.sh data/uploads` pour repérer d'éventuels fichiers déposés via l'ancien
   formulaire d'avatar (le script ne supprime rien).

Les sessions en cours sont perdues (nouveau gestionnaire de sessions) ; les cookies « Se souvenir de moi »
restent valides.

#### Notifications push mobiles

- Définir `EXPO_PROJECT_ID` côté application Expo pour permettre la génération du token push
- Définir `EXPO_ACCESS_TOKEN` côté backend pour authentifier les appels vers l'API Expo Push
- Événements notifiés : invitations (espace, salon), fin de partie, matchs de tableau, activité des salons, réponses aux invitations, tickets (staff)
- Chaque compte choisit ses canaux par type d'événement ; par défaut tout arrive dans l'appli, push et email seulement pour les invitations
- Les push et emails partent après la réponse HTTP ; les jetons Expo désinscrits sont supprimés

#### Builds de l'application mobile

- `mobile/eas.json` : profils `development` (APK debug, API `http://10.0.2.2:8082`), `preview` (APK interne) et `production` (AAB, numéro de version incrémenté) ; `eas build --profile preview --platform android`
- Les variantes `development` et `preview` s'installent à côté de la version de production (identifiant `com.smk.scoresmobile.dev` / `.preview`)
- APK sans EAS : `mobile/scripts/build-android-local.sh [preview|development|production]` (Java et SDK de l'hôte, sinon l'image `Dockerfile.android` avec le SDK de l'hôte monté) ; résultat dans `mobile/dist-android/`

## Installation manuelle

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
# Renseigner DB_* puis :
php artisan migrate
php artisan serve --port=8080
# Planificateur : * * * * * cd /chemin/du/projet && php artisan schedule:run
```

## Compte administrateur par défaut

| Champ | Valeur |
|-------|--------|
| Email | `admin@scores.local` |
| Mot de passe | `password` |

> ⚠️ Changez ce mot de passe immédiatement après la première connexion.

## Architecture

Application **Laravel 13** (PHP 8.4).

```
scores/
├── app/
│   ├── Console/Commands/      # Commandes planifiées (purge, archivage, suppressions de comptes)
│   ├── Http/
│   │   ├── Controllers/       # Contrôleurs web
│   │   ├── Controllers/Api/   # API REST mobile (JWT)
│   │   └── Middleware/        # Remember-me, bannissements, CSRF
│   ├── Models/                # Modèles Eloquent (+ requêtes SQL métier)
│   ├── Services/              # Mailer, notifications Expo, JWT, IA des jeux
│   ├── Support/               # Contrôle d'accès aux espaces, migration SQL historique
│   └── helpers.php            # Fonctions d'affichage (labels, dates, durées)
├── bootstrap/app.php          # Routage, middlewares, gestion des exceptions
├── config/scores.php          # Configuration propre à l'application
├── database/
│   ├── legacy/                # Migrations SQL historiques (schéma de départ)
│   └── migrations/            # Migrations Laravel
├── resources/views/           # Vues Blade
├── routes/                    # web.php, api.php, console.php (planificateur)
├── public/                    # Front controller, CSS, JS, uploads
└── tests/                     # Tests PHPUnit (Unit, Feature)
```

## Stack technique

| Composant | Technologie |
|-----------|-------------|
| Backend | PHP 8.4, Laravel 13 |
| Base de données | MariaDB 10.11 (requêtes préparées) |
| Frontend | Blade, CSS3, JavaScript vanilla |
| Serveur | Apache avec mod_rewrite |
| Conteneurisation | Docker / Docker Compose |
| Tests | PHPUnit 12 |

## Tâches planifiées

Le conteneur exécute `php artisan schedule:run` chaque minute (`routes/console.php`) :

| Commande | Fréquence |
|----------|-----------|
| `scores:purge-spaces` | chaque minute — supprime les espaces dont la suppression programmée est échue |
| `scores:archive-logs` | chaque jour à minuit — archive les logs d'activité (> 3 mois) |
| `scores:process-account-deletions` | chaque jour à 00:10 — anonymise les comptes arrivés à échéance |
| `scores:error-digest` | chaque heure — email aux superadmins des nouvelles erreurs serveur, purge des erreurs résolues et requêtes lentes de plus de 30 jours |
| `scores:rebuild-player-stats` | chaque jour à 03:30 — reconstruit les agrégats du classement (`player_day_stats`) ; à lancer aussi après une migration ou un import SQL direct |

## Supervision

- `/up` : sonde simple (200 si l'application et la base répondent), pour Docker ou le proxy.
- `/api/health` : état détaillé en JSON (base, Reverb, planificateur, disque) ; 503 si un service est en panne.
- `/admin/monitoring` : santé des services, erreurs serveur regroupées (rouvertes si elles se reproduisent)
  et requêtes SQL lentes (`SLOW_QUERY_MS`, 1000 ms par défaut). Aucun service externe.

## Validation superviseur

Les opérations sensibles exigent l'accord d'un superviseur habilité
([leofranz/supervision-client](https://git.leofranz.fr/lfranz26/supervision), dépôt Git privé) :
maintenance et fonctionnalités, bannissements, rôles, restrictions, prise de contrôle et
réinitialisation de mot de passe, suppression programmée et import d'espace, restauration de joueurs,
politique de mots de passe, fail2ban, critères du classement et types de jeux globaux. Pendant une
prise de contrôle de compte, toute modification faite au nom de l'utilisateur est aussi supervisée.
La liste est dans `config/supervision.php` (middleware `supervise:<permission>`).

- `.env` : `SUPERVISION_KEY` (clé de l'application sur le serveur de supervision). Sans clé, les
  opérations supervisées sont refusées.
- Après avoir renseigné la clé : `php artisan supervision:sync` (envoie les permissions, récupère les
  superviseurs) ; la synchronisation est ensuite planifiée automatiquement.
- Construction de l'image de production : l'agent SSH de l'hôte doit détenir une clé ayant accès au
  dépôt (`docker compose build --ssh default`, déjà configuré dans `docker-compose.yml`).
- CI : secret GitHub `SUPERVISION_DEPLOY_KEY` (clé de déploiement en lecture seule).
- Tests : désactivée par `SUPERVISION_ENABLED=false` (phpunit.xml) ; `tests/Feature/SupervisionTest.php`
  la réactive avec `Supervision::fake()`.

## Sécurité

- **Injection SQL** : requêtes préparées partout
- **XSS** : échappement automatique Blade (`{{ }}`)
- **CSRF** : middleware Laravel sur toutes les routes web (champ `csrf_token`/`_token` ou en-tête `X-CSRF-TOKEN`)
- **Mots de passe** : `password_hash()` (bcrypt), politique configurable, verrouillage après échecs
- **Sessions** : gestionnaire Laravel, régénération d'ID à la connexion
- **API** : JWT HS256, bannissements IP/compte vérifiés à chaque requête
- **Double authentification** : TOTP (RFC 6238, secret chiffré, anti-rejeu), codes de secours hachés, clés WebAuthn ; obligatoire pour admin et superadmin (`TWO_FACTOR_REQUIRED`), étape comptée par fail2ban, également exigée à la connexion de l'API mobile (`POST /api/login/two-factor`)

## Rôles

### Rôles globaux
| Rôle | Permissions |
|------|-------------|
| superadmin | Tous les droits, gestion des rôles |
| admin | Accès au panneau d'administration |
| moderator | Accès au panneau d'administration |
| user | Utilisateur standard |

### Rôles d'espace
| Rôle | Permissions |
|------|-------------|
| admin | Tous les droits sur l'espace |
| manager (gestionnaire) | Gestion des membres, parties, joueurs |
| member (membre) | Créer et participer aux parties |
| guest (invité) | Lecture seule |

## Tests

Intégration continue : `.github/workflows/ci.yml` lance à chaque push (`main`, `feat/**`) et pull request les tests
sur MariaDB 10.11, Larastan, le build Vite, ainsi que `tsc` et `expo-doctor` pour l'application mobile.

Les tests utilisent une base MariaDB dédiée `scores_test` (créée automatiquement au premier démarrage
de MariaDB par `docker/mariadb/init`, sinon : `CREATE DATABASE scores_test;` + droits pour `scores_user`).
Un garde-fou interrompt les tests si la base configurée n'est pas `scores_test`.

```bash
docker compose -f docker-compose.dev.yml exec app php artisan test
```

### Données de volume (base de développement)

`scores:seed-volume` simule plusieurs années d'usage pour observer le site sur le long terme :
environ 7,4 millions de lignes (5 000 comptes, 400 espaces dont un « Espace volumineux » de 25 000 parties
partagé avec `admin`, 165 000 parties, 2,7 millions de scores, 1,2 million de logs archivés par la
procédure réelle, notifications, tickets, bannissements…). Les tables de configuration ne sont pas touchées.
La commande refuse de s'exécuter hors environnement `local` ou sur une base dont le nom contient `test`.

```bash
# Sauvegarde préalable conseillée
docker exec scores_db sh -c 'mariadb-dump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" --single-transaction scores_db' > sauvegarde.sql
docker compose -f docker-compose.dev.yml exec app php -d memory_limit=2G artisan scores:seed-volume --force
# Essai rapide : --scale=0.02 ; jeu reproductible : --seed=<entier>
```

Les comptes générés ont le mot de passe `Password123!` ; les sessions d'arbitrage, `Arbitre123!`.

## Licence

Ce projet est un projet personnel à usage privé.
