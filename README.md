\
# Carte interactive des entreprises — M'Road Experiences

Application interne de **carte interactive** et d’**annuaire** d’entreprises pour M'Road Experiences.  
Le projet historique en PHP procédural a été entièrement **refactoré en POO**, sur une **architecture MVC légère**, avec un focus fort sur la **sécurité** (CSP, protection XSS, CSRF, throttling, tokens, vérification d’email, logs…).

---

## 1. Contexte & objectifs

- Projet professionnel à présenter au jury (formation dev Bac +2).
- Outil interne pour l’équipe M’Road :
  - consulter une carte d’entreprises (Leaflet + MarkerCluster) ;
  - filtrer par typologie, département, ville, recherche texte ;
  - accéder à des fiches détaillées (coordonnées, contacts, site web) ;
  - gérer les comptes utilisateurs (authentification, profil, mot de passe) ;
  - administrer les typologies, les entreprises et les rôles utilisateurs.

La base est maintenant **orientée objets** : contrôleurs, services, dépôt de données, sécurité, etc. sont isolés dans des classes testables et réutilisables.

---

## 2. Fonctionnalités

### 2.1. Authentification & gestion de compte

- Connexion sécurisée (`AuthController::login()`).
- Déconnexion propre avec révocation de cookies persistants (`AuthController::logout()`).
- Inscription avec :
  - validation des champs (nom/prénom, email, mot de passe fort) ;
  - rôle par défaut `viewer` ;
  - email de vérification obligatoire (token `email_verify`).

- Mot de passe oublié / reset :
  - demande de réinitialisation (`/forgot`) ;
  - envoi d’un lien signé (`password_reset`) ;
  - page de saisie du nouveau mot de passe (`/reset?token=...`) ;
  - invalidation du token après usage + révocation de sessions.

- Profil utilisateur (`/profile`) :
  - mise à jour prénom / nom ;
  - changement d’email avec adresse en attente (`u_new_email`) ;
  - resending du mail de confirmation (`/resend-email-change`) ;
  - changement de mot de passe avec politique forte.

### 2.2. Carte interactive

- Page d’accueil (`Home`) :
  - carte Leaflet centrée sur la France, avec **Leaflet MarkerCluster** ;
  - patch visuel pour supprimer les coutures entre tuiles ;
  - popup par entreprise : coordonnées, site, contacts… ;
  - lien direct vers l’itinéraire Google Maps ;
  - filtres synchronisés (typologie, département, ville, recherche texte).

- Données front :
  - injection sécurisée de `window.HOME_DATA` (JSON encodé, avec tous les flags de sécurité) ;
  - JS en modules (`public/js/modules/home.js`) appelé depuis `main.js`.

### 2.3. Annuaire

- Page `Directory` :
  - liste paginée des entreprises ;
  - mêmes filtres que la carte :
    - typologie ;
    - département (préfixe du code postal / DOM-TOM gérés) ;
    - ville ;
    - recherche texte ;
  - actions :
    - lien vers la carte avec focus sur l’entreprise ;
    - lien vers la fiche entreprise.

### 2.4. Fiche entreprise

- Page `Company` :
  - affiche les coordonnées complètes :
    - adresse, CP, ville ;
    - téléphone / email ;
    - site web (URL normalisée, ajout de `https://` si besoin) ;
  - contacts associés (nom, téléphone, email) ;
  - lien “Itinéraire” vers Google Maps ;
  - carte Leaflet locale sur la fiche si les coordonnées sont connues ;
  - si `lat`/`lng` manquants, géocodage ponctuel via `GeoClient` / `NominatimClient` sans persistance.

### 2.5. Espace admin

Accessible uniquement aux utilisateurs `admin` (`Auth::requireAdmin()` via `AdminBaseController`).

- **Gestion des entreprises** (`Admin\Companies`) :
  - création d’entreprise avec géocodage automatique ;
  - création optionnelle d’un contact principal lors de la saisie ;
  - filtrage et pagination ;
  - actions groupées :
    - réassignation de typologie ;
    - suppression multiple ;  
  - export CSV des entreprises filtrées.

- **Gestion des typologies** (`Admin\Typologies`) :
  - ajout de typologies ;
  - suppression avec gestion des cas :
    - si aucune entreprise liée → suppression directe ;
    - si des entreprises sont liées → proposition de :
      - réassigner toutes les entreprises vers une autre typologie ;
      - ou supprimer les entreprises liées + la typologie ;
  - journalisation des réassignations / suppressions.

- **Gestion des utilisateurs** (`Admin\Users`) :
  - liste des comptes ;
  - changement de rôle (avec logs) ;
  - suppression d’utilisateur (sauf soi-même et utilisateur root) ;
  - confirmation JS avant suppression (`users.js`).

- **Journal d’actions admin** (`Admin\ActivityRole` + vue `Admin/ActivityRole.php`) :
  - suivi des changements de rôle / actions sensibles ;
  - filtrage par date, pagination ;
  - export CSV journalier.

- **Journal des sessions / sécurité** (optionnel) :
  - via `auth_activity` + autres tables/logs.

---

## 3. Stack & architecture

### 3.1. Stack technique

- **Langage** : PHP 8.1+
- **SGBD** : MySQL / MariaDB
- **Autoload** : Composer (PSR-4, namespace `App\`)
- **Front** :
  - HTML5 / CSS3 (CSS maison, responsive & accessible)
  - JavaScript “vanilla” en modules (ES6) ;
  - [Leaflet](https://leafletjs.com/) + MarkerCluster (assets locaux dans `vendor/leaflet*`).
  - Bootstrap est présent en vendor, mais l’UI principale est assurée par le CSS custom du projet.

### 3.2. Structure du projet (simplifiée)

```text
.
├── composer.json
├── config/
│   ├── app_helpers.php       # helpers globaux (fonctions utilitaires)
│   ├── db.php                # bootstrap DB historique (utilisé par Database/POO)
│   ├── geo.php               # configuration géocodage
│   ├── logs.php              # configuration des logs
│   ├── mailer.php            # fonctions d’envoi d’emails (PHPMailer)
│   └── security_headers.php  # configuration des en-têtes de sécurité
├── includes/
│   ├── header.php            # barre de navigation / layout global
│   └── footer.php
├── public/
│   ├── index.php             # Front controller (routeur + bootstrap sécurité)
│   ├── css/                  # styles par page + assets
│   ├── js/
│   │   ├── main.js           # point d’entrée JS
│   │   └── modules/
│   │       ├── home.js       # carte Leaflet + filtres client-side
│   │       ├── company.js    # carte Leaflet sur fiche entreprise
│   │       └── users.js      # confirmations actions admin
│   └── vendor/
│       └── bootstrap/        # Bootstrap compilé (optionnel)
├── src/
│   ├── App/
│   │   ├── Controllers/
│   │   │   ├── AuthController.php   # login / logout
│   │   │   ├── Home.php             # carte + dernières entreprises
│   │   │   ├── Directory.php        # annuaire
│   │   │   ├── Company.php          # fiche entreprise
│   │   │   ├── Register.php         # inscription
│   │   │   ├── Forgot.php           # demande reset pwd
│   │   │   ├── Reset.php            # nouveau mot de passe
│   │   │   ├── Verify.php           # vérification email / changement email
│   │   │   ├── Profile.php          # profil utilisateur
│   │   │   ├── EmailChange.php      # renvoi email de validation
│   │   │   ├── LegalNotice.php      # mentions légales
│   │   │   ├── PrivacyPolicy.php    # politique de confidentialité
│   │   │   └── Admin/
│   │   │       ├── AdminBaseController.php
│   │   │       ├── Companies.php
│   │   │       ├── Typologies.php
│   │   │       └── Users.php
│   │   ├── Core/
│   │   │   ├── BaseController.php   # helpers communs aux contrôleurs (render, pdo, baseUrl, …)
│   │   │   ├── Database.php         # connexion PDO centralisée (DSN via .env)
│   │   │   ├── Env.php              # lecture .env (fallback à phpdotenv si besoin)
│   │   │   └── Router.php           # petit routeur maison (GET/POST/match)
│   │   ├── Repository/
│   │   │   └── CompanyRepository.php # requêtes SQL liées aux entreprises
│   │   ├── Security/
│   │   │   ├── Auth.php             # sessions, CSRF, logs auth, timeouts
│   │   │   └── SecurityHeaders.php  # IP allowlist + CSP + headers
│   │   ├── Service/
│   │   │   ├── HomeService.php      # construit les données métier pour la home
│   │   │   ├── GeoService.php       # départements / villes distinctes
│   │   │   ├── NominatimClient.php  # client HTTP Nominatim (géocodage)
│   │   │   └── LogService.php       # journalisation des actions admin
│   │   └── Support/
│   │       ├── GeoClient.php        # façade autour de NominatimClient
│   │       ├── Departments.php      # mapping codes départements → libellés
│   │       └── Flash.php            # messages flash en session
│   └── Views/
│       ├── Admin/
│       │   ├── ActivityRole.php
│       │   ├── Companies.php
│       │   ├── Typologies.php
│       │   └── Users.php
│       ├── Company.php
│       ├── Directory.php
│       ├── Forgot.php
│       ├── Home.php
│       ├── LegalNotice.php
│       ├── Login.php
│       ├── PrivacyPolicy.php
│       ├── Profile.php
│       ├── Register.php
│       ├── Reset.php
│       └── Verify.php
└── vendor/
    ├── autoload.php        # autoload Composer
    ├── leaflet/            # Leaflet en local
    ├── leaflet-markercluster/
    └── phpmailer/          # PHPMailer pour les emails
```

> Note : Certaines classes / fichiers peuvent légèrement varier selon l’évolution du projet,  
> mais l’organisation générale est fidèle à l’architecture POO en place.

### 3.3. Routage

- Tout passe par `public/index.php` avec un paramètre `route` :
  - `/index.php?route=/home`
  - `/index.php?route=/directory`
  - `/index.php?route=/company&id=...`
  - `/index.php?route=/login`, `/register`, `/forgot`, `/reset`, `/verify`, `/profile`, etc.
  - `/index.php?route=/admin/companies`, `/admin/typologies`, `/admin/users`, `/admin/activity-role`, …

- Le routeur `App\Core\Router` :
  - enregistre les routes via `get()`, `post()` ou `match()` ;
  - résout `/home` → `App\Controllers\Home::index()` ;
  - supporte les handlers `[$className, 'method']` instanciés à la volée.

---

## 4. Installation & configuration

### 4.1. Prérequis

- PHP **8.1+** avec extensions :
  - `pdo_mysql`
  - `mbstring`
  - `intl`
  - `openssl`
  - `curl`
- Serveur web (Apache / Nginx) avec **DocumentRoot** pointant sur `public/`.
- Base de données **MySQL / MariaDB**.
- Composer pour l’autoload et les libs PHP.

### 4.2. Installation

1. Cloner le dépôt.
2. Installer les dépendances PHP :

   ```bash
   composer install
   ```

3. (Facultatif) Installer les dépendances front si besoin de recompiler :

   ```bash
   npm install
   ```

   Les assets front (Leaflet, Bootstrap + MarkerCluster) sont copiés automatiquement vers `public/vendor` par le script Composer `copy-frontend-assets`.  
   En cas d’ajout/mise à jour manuelle, relancer `composer run copy-frontend-assets`.

### 4.3. Base de données

1. Créer la base (par défaut) :

   ```sql
   CREATE DATABASE carte_entreprise
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_unicode_ci;
   ```

2. Importer le dump SQL fourni (structure + données de test éventuelles).  
3. Tables importantes (non exhaustif) :
   - `users` (comptes) ;
   - `roles` ;
   - `companies` ;
   - `typologies` ;
   - `contacts` ;
   - `tokens` (email_verify, email_change, password_reset, …) ;
   - `auth_activity` (journal des événements d’authentification) ;
   - `logs` (actions admin — changements de rôle, suppressions, …).

### 4.4. Fichier `.env`

Créer un fichier `.env` à la racine du projet à partir du modèle suivant :

```ini
# --- Environnement applicatif ---
APP_ENV=local

# --- Base de données ---
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=carte_entreprise
DB_USER=mon_user
DB_PASS=mon_mot_de_passe

# (Optionnel) socket Unix
# DB_SOCKET="/var/run/mysqld/mysqld.sock"
# (Optionnel) DSN complet
# DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=carte_entreprise;charset=utf8mb4"

# --- SMTP / emails ---
GMAIL_USERNAME=noreply.carte.interactive@gmail.com
GMAIL_PASSWORD=mot_de_passe_ou_app_password
MAIL_FROM_NAME="Carte Interactive"
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_FORCE_IPV4=false

# --- Génération d’URL publiques pour les emails ---
# Laisser vide si le DocumentRoot pointe déjà sur /public.
# Sinon : préfixe jusqu’à /public (ex: "/site_carte_interactive_refacto/public")
BASE_PUBLIC_PATH=""

# --- Nominatim / géocodage ---
NOMINATIM_EMAIL="noreply.carte.interactive@gmail.com"

# --- Sécurité IP (SecurityHeaders) ---
ALLOWED_CIDRS="127.0.0.1;::1;10.0.0.0/8;172.16.0.0/12;192.168.0.0/16"
TRUSTED_PROXIES="127.0.0.1;::1;10.0.0.0/8;172.16.0.0/12;172.17.0.0/16;192.168.0.0/16;100.64.0.0/10"
DEBUG_IP_BLOCK=true
```

⚠️ Pense à **ajouter `.env` au `.gitignore`** pour ne pas committer les secrets.

---

## 5. Sécurité

La sécurité est prise en charge par plusieurs couches : headers, sessions, auth, tokens, throttling.

### 5.1. Headers & IP allowlist

`App\Security\SecurityHeaders::boot()` (appelé très tôt dans `public/index.php`) :

- IP **effective** calculée en tenant compte de `X-Forwarded-For` uniquement pour les proxys de confiance (`TRUSTED_PROXIES`) ;
- allowlist IP via `ALLOWED_CIDRS` :
  - IP non autorisée → HTTP **403** ;
  - mode debug activable avec `DEBUG_IP_BLOCK`.

Headers HTTP principaux :

- `Content-Security-Policy` avec **nonce** pour le JS inline (ex. injection de `HOME_DATA`) ;
- `X-Content-Type-Options: nosniff` ;
- `X-Frame-Options: DENY` ;
- `Referrer-Policy: no-referrer` ;
- `Cross-Origin-Opener-Policy: same-origin` ;
- `Permissions-Policy: geolocation=(), microphone=(), camera=(), browsing-topics=()` ;
- `Strict-Transport-Security` (HSTS) si HTTPS.

### 5.2. Sessions & Auth

`App\Security\Auth` centralise :

- configuration des sessions :
  - `session.use_strict_mode = 1` ;
  - cookies `HttpOnly`, `Secure` (si HTTPS), `SameSite=Strict` ;
  - nom de session dédié (`mroad_sess`) ;
  - rotation du `session_id` toutes les X secondes ;
- timeout d’inactivité (15 min) :
  - si `LAST_ACTIVITY` trop ancien → session vidée, logs en base, redirection vers `/login?expired=1` ;
- helpers :
  - `Auth::loginSet()` / `Auth::loginUnset()` ;
  - `Auth::currentUser()` ;
  - `Auth::requireLogin()` ;
  - `Auth::requireAdmin()` ;
- logs d’authentification :
  - `logLoginSuccess()` / `logLoginFailure()` / `logLogout()` ;
  - écriture dans `auth_activity` via `Auth::logAuthActivity()`.

### 5.3. CSRF

Protection CSRF dans `Auth` :

- génération du token :

  ```php
  $csrf = Auth::csrfToken();
  ```

- dans la vue :

  ```html
  <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
  ```

- vérification côté contrôleur :

  ```php
  if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
      http_response_code(400);
      exit('Requête invalide (CSRF).');
  }
  ```

### 5.4. Tokens & emails

Table `tokens` pour tous les liens sensibles :

- `email_verify` : validation de compte ;
- `email_change` : changement d’adresse ;
- `password_reset` : réinitialisation de mot de passe.

Caractéristiques :

- token **brut** uniquement dans l’URL envoyée par email ;
- en base : `token_hash` = `hash('sha256', $plain)` ;
- `issued_at`, `expires_at`, `consumed_at` ;
- validation dans le contrôleur `Verify` :
  - vérification du type ;
  - expiration ;
  - unicité de l’email cible ;
  - blocage en cas de token déjà consommé.

L’envoi d’emails est centralisé dans `config/mailer.php` :

- `send_verification_email()` ;
- `send_password_reset_email()` ;
- `send_email_change_verification()`.

### 5.5. Throttling

Plusieurs niveaux de limitation :

- **Login** (`AuthController::login()`) :
  - comptage des échecs récents dans `auth_activity` ;
  - blocage après N essais sur fenêtre glissante (15 min) ;
  - réponses 429 avec message explicite.

- **Inscription** (`Register`) :
  - fenêtre glissante (15 min) stockée en session ;
  - après N tentatives → blocage temporaire.

- **Changement d’email : renvoi de lien** (`EmailChange::resend()`) :
  - 1/min (timestamp en session) ;
  - max 3 tentatives sur 15 min (fenêtre en session).

L’objectif est de limiter bruteforce et spam mais sans rendre l’appli inutilisable.

---

## 6. Parcours utilisateur

### 6.1. Inscription

1. L’utilisateur va sur `/index.php?route=/register`.
2. Il saisit prénom, nom, email, mot de passe fort (12+ car., maj/min/chiffre/spécial).
3. Le compte est créé (`role = viewer`, email non vérifié).
4. Un email contenant un lien `email_verify` est envoyé.
5. Clic sur le lien → contrôleur `Verify` :
   - vérifie le token ;
   - marque l’email comme vérifié (`email_verified_at`, `is_verified = 1`) ;
   - consomme le token (`consumed_at`).

### 6.2. Connexion / déconnexion

- Connexion via `/login` :
  - normalisation de l’email ;
  - vérification du hash de mot de passe ;
  - vérification de l’état du compte (email vérifié) ;
  - set de la session utilisateur + logs.

- Déconnexion via `/logout` :
  - log “logout” ;
  - révocation des sessions “remember” éventuelles (`Auth::revokeUserSessions`) ;
  - purge de la session PHP ;
  - redirection vers `/login?logout=1`.

### 6.3. Mot de passe oublié

- Page `/forgot` :
  - si email connu et vérifié → création d’un token `password_reset` ;
  - envoi d’un mail avec lien sécurisé.

- Page `/reset?token=...` :
  - vérifie le token (valide / non consommé / non expiré) ;
  - impose la politique de mot de passe fort ;
  - met à jour le hash en base ;
  - invalide le token ;
  - révoque les sessions ;
  - redirection vers `/login?reset=ok`.

### 6.4. Profil & changement d’email

- Page `/profile` :
  - formulaire “Informations de compte” → update prénom/nom/email ;
  - en cas de changement d’email :
    - écrit `u_new_email` ;
    - crée un token `email_change` ;
    - envoie un mail à la **nouvelle** adresse ;
    - affiche un bandeau “vérification en attente” (+ bouton “Renvoyer”).

- Clic sur le lien d’email change → `Verify` :
  - contrôle token / expiration / unicité ;
  - bascule `u_email` sur la nouvelle valeur, purge `u_new_email` ;
  - met `is_verified = 1`, `email_verified_at = now()` ;
  - met à jour la session si l’utilisateur est connecté.

---

## 7. Carte & annuaire

### 7.1. Accueil / carte (`Home`)

- Vue `Home.php` :
  - formulaire de filtres (typologie / département / ville / recherche) ;
  - carte Leaflet dans `#map` ;
  - section “Dernières entreprises ajoutées”.

- Service `HomeService` :
  - prépare :
    - la liste des entreprises pour la carte ;
    - la liste des dernières entreprises pour le bloc “Dernières entreprises” ;
    - les compteurs (total, total géocodées).

- JS `home.js` :
  - reçoit `window.HOME_DATA` ;
  - instancie la carte Leaflet + MarkerCluster ;
  - applique les filtres côté client (texte, ville, typologie, département) ;
  - ajuste la carte sur les marqueurs visibles ;
  - gère le focus sur une entreprise (`c_id` + `#map-section`).

### 7.2. Annuaire (`Directory`)

- Vue `Directory.php` :
  - mêmes filtres (typologie, département, ville, recherche) ;
  - liste paginée ;
  - boutons “Voir sur la carte” et “Fiche”.

- Contrôleur `Directory` :
  - construit dynamiquement le `WHERE` SQL selon les filtres ;
  - calcule le nombre total de lignes / de pages ;
  - fournit un callback `$mk()` pour générer les URLs de pagination.

### 7.3. Fiche entreprise (`Company`)

- Contrôleur `Company` :
  - charge l’entreprise et sa typologie ;
  - charge les contacts liés ;
  - normalise l’URL du site ;
  - re-géocode si les coordonnées manquent (appel ponctuel Nominatim) ;
  - construit le lien d’itinéraire Google Maps.

- Vue `Company.php` :
  - affiche toutes les infos ;
  - embarque Leaflet localement si `lat`/`lng` connus ;
  - propose un lien d’itinéraire même sans géocode (adresse complète).

---

## 8. Notes de développement

- Le code est entièrement **typé** (`declare(strict_types=1)` partout, retours typés, signatures explicites).
- Les responsabilités sont **bien séparées** :
  - Controllers → orchestration HTTP ;
  - Services → logique métier ;
  - Repository → accès aux données ;
  - Security → sessions, CSRF, auth ;
  - Support → utilitaires transverses ;
  - Views → rendu (HTML, CSS, JS léger).

- Le front est volontairement **sans framework JS** lourd : tout est en JS natif, ce qui reste lisible pour un jury et évite la complexité d’un bundler.
- Les commentaires dans le code sont pensés pour aider un lecteur technique (dev / jury) sans surcharger chaque ligne.

---

## 9. Auteur & licence

- Auteur : Paul CAPOBIANCO 
- Licence : projet pédagogique, non destiné à une mise en production publique sans audit de sécurité complémentaire.

---

## 10. Importer le fichier Excel client

Un script CLI (`bin/import_excel.php`) alimente les tables `typologies`, `companies` et `contacts` à partir d'un classeur `.xls/.xlsx` exporté par le client. Il s'appuie sur la configuration PDO standard du projet et applique toutes les normalisations métier (codes postaux à 5 chiffres, booléens, création automatique des typologies, etc.).

### Utilisation

```bash
# Analyse sans écriture
php bin/import_excel.php --file=/chemin/Import_a_remplir.xls --dry-run

# Import complet (réinitialise les tables métier)
php bin/import_excel.php --file=/chemin/Import_a_remplir.xls --truncate
```

Options disponibles :
- `--file` (obligatoire) : chemin du classeur.
- `--truncate` : vide `companies`, `contacts` et `typologies` avant l'import.
- `--dry-run` : parse le fichier et affiche les stats sans toucher à la BDD.
- `--limit=N` : limite le nombre de lignes traitées (pratique pour tester).

Chaque ligne est identifiée par le triplet `Nom + Ville + Code postal`. Si un enregistrement existe déjà, il est mis à jour, sinon il est créé. Les contacts sont recréés lorsqu'ils sont fournis et les typologies (`TYPE` dans Excel) sont générées à la volée si besoin.

### Correspondance des colonnes principales

| Excel | Base de données | Remarques |
| --- | --- | --- |
| `TYPE` | `typologies.typo_name` → `companies.fk_typologie_id` | auto-création de la typologie |
| `ACTIVITE` | `companies.c_activity` | texte libre |
| `NOM` | `companies.c_name` | requis |
| `MAISON_MERE` | `companies.c_parent_name` | valeurs `NULL` → `NULL` SQL |
| `ADRESSE` | `companies.c_adress` | texte brut (géocodage ultérieur) |
| `CODE_POSTAL` | `companies.c_postal_code` | normalisé (5 chiffres si possible) |
| `VILLE` | `companies.c_city` | |
| `PHONE` / `EMAIL` | `companies.c_phone` / `c_email` | tronqués aux longueurs max |
| `COMMERCIAUX` | `companies.c_commercials` | |
| `TAUX_REVERSEMENT` | `companies.c_reverse_rate` | décimal 5,2 |
| `CENTRE_EN_GESTION` | `companies.c_is_managed` | booléen 0/1 |
| `NB_EMPLACEMENTS` | `companies.c_nb_spots` | entier ≥ 0 |
| `SITE_INTERNET` | `companies.c_website` | normalisé côté front |
| `NOTES` | `companies.c_notes` | texte libre |
| `LATITUDE` / `LONGITUDE` | `companies.c_latitude` / `c_longitude` | optionnel |
| `CONTACT_*` | `contacts` | 1 contact principal par ligne |

Le script journalise le nombre d'insertions, de mises à jour, de contacts créés et de typologies ajoutées pour valider l'opération auprès du client/jury.
