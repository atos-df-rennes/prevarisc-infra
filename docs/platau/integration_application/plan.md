# Plan — Rapatriement de la passerelle Plat'AU dans Prevarisc

> **État après intégration des commandes sur `develop` :** les commandes ont
> été reprises par tranches. Leur présence ne prouve ni la recette de parité
> complète ni une bascule chez les SDIS. La passerelle autonome reste
> supportée en 3.x ; son retrait est prévu en 4.x après retour d'expérience.
> Le healthcheck web utilise toujours le JSON et, si nécessaire, les constantes
> de la passerelle ; le healthcheck CLI utilise la configuration intégrée.
> Le service partagé et la détection automatique décrits ci-dessous restent
> des objectifs, pas des fonctionnalités livrées. Les numéros de version et
> étapes de livraison ci-dessous sont une planification, pas des versions
> publiées. Pour l'exploitation, consulter la documentation de la version
> applicative déployée.

## 1. Objectif et principes

Intégrer les commandes de `prevarisc-passerelle-platau` (`bin/platau --config=…`) dans
l'application (`bin/console --env=…`) sans changement fonctionnel pour les utilisateurs,
avec une bascule **volontaire, réversible et service par service** pour les DSI des SDIS.

Principes directeurs :

- **Parité de comportement** : mêmes flux, mêmes écritures en base et sur disque, mêmes
  statuts, mêmes messages de sortie (à l'exception documentée de l'en-tête du healthcheck
  et des codes retour sur exception non gérée, voir §8).
- **Configuration des commandes intégrées par environnement Symfony** (`prod`,
  `prevision`) : `DATABASE_URL`, `PREVARISC_REAL_DATA_PATH`, proxy et identifiants
  Plat'AU dans les fichiers `.env.<env>(.local)`. Les commandes intégrées ne
  lisent pas le JSON ; le healthcheck web en dépend encore.
- **Coexistence en 3.x** : le mode historique (passerelle + JSON) reste supporté jusqu'à 4.0.0.
- **Un seul moteur d'échange actif par service** à tout instant (jamais d'anciens et de
  nouveaux crons simultanés pour un même acteur Plat'AU).
- **Aucune migration de schéma** dans les lots de bascule : le rollback ne touche pas la base.
- `prod` et `prevision` sont **deux services de production distincts** (deux acteurs Plat'AU,
  deux bases, deux stockages) sur la même instance applicative. Aucun environnement Plat'AU
  de test n'est accessible aux SDIS : la recette fonctionnelle se fait **chez nous**, sur
  API simulée.

## 2. Décisions validées

| Sujet | Décision |
|---|---|
| Sélection du service | `--env=prod` / `--env=prevision` (fichiers `.env.<env>` existants, profils `config/packages/<env>`) |
| Option `--config` | **Non portée** dans `bin/console` (évite deux sources de vérité) |
| Nom des commandes | `platau:<nom>` + **alias exact** historique (`lecture-notifications`, `export-pec`, …) |
| Commandes dépréciées | `import` et `import-pieces` **portées à l'identique** (alias + `platau:import`, `platau:import-pieces`), marquées dépréciées |
| Client HTTP | **Symfony HttpClient** dès le premier lot (pas de Guzzle dans l'application) |
| Accès base | Connexion DBAL Doctrine de l'application, requêtes et transactions de la passerelle **conservées** (pas de conversion ORM dans la bascule) |
| Stockage | Dérivé de `PREVARISC_REAL_DATA_PATH` : `{REAL_DATA_PATH}/uploads/pieces-jointes/{id}{ext}` (même règle que `DossierPiecesJointesController::resolvePjFilePath`) |
| Nommage des variables | **Mêmes noms que les clés JSON** (copier-coller) |
| Healthcheck web | Objectif non livré : service partagé web + CLI avec détection automatique. Actuellement, le web utilise la configuration historique et le CLI la configuration intégrée. |
| Proxy | `PREVARISC_PROXY_*` si activé, sinon variables standard `HTTP(S)_PROXY` / `NO_PROXY` |
| Retrait du mode historique | **4.0.0**, annoncé en 3.2.0 et conditionné au retour d'expérience des bascules |

## 3. Découpage et versions

| Version | Lot | Contenu | Impact SDIS |
|---|---|---|---|
| **3.1.0** | Hors transition Plat'AU | Passerelle et configuration historiques conservées | Aucune action de bascule |
| **3.2.0** | Lot 1 — Commandes intégrées | Portage des 10 commandes, HttpClient, config `.env`, DBAL/stockage de l'application | Aucun tant que la bascule n'est pas faite ; nouveau mode disponible |
| **3.2.0** (prévu) | Lot 2 — Healthcheck partagé | Objectif non livré : service unique web + CLI, détection auto du mode, fin de la lecture des constantes en mode intégré | Aucun (mode historique inchangé) |
| **3.2.x** | Correctifs de parité | Écarts constatés lors du pilote (patchs uniquement, sans changement de comportement) | Aucun |
| **3.3.0 ou mineure ultérieure** (optionnel) | Lot 3 — Robustesse | Avertissement « mode historique déprécié » (logs / healthcheck CLI) ; verrou anti-exécution concurrente ; reprise des imports partiels (**changement de comportement à valider**, limite préexistante) | Faible, additif |
| **4.0.0** | Lot 4 — Retrait | Suppression du mode historique (lecture JSON, `PLATAU_CONFIG_FILE`, `PREVARISC_PLATAU_PATH`), archivage de la passerelle, nettoyage infra (Castor `platau:*`, montage compose) | **Rupture** : bascule obligatoire avant montée en 4.0 |
| 4.x+ | Lot 5 — Intégration profonde | Rapprochement flux par flux avec repositories/services/DataStore de l'application | Aucun si parité respectée |

La cible initiale était de livrer les lots 1 et 2 ensemble en 3.2.0, dans des
PR séparées. Les commandes du lot 1 sont désormais intégrées à `develop` ; le
lot 2 reste à réaliser. La recette de parité et le choix de la version de
livraison restent à confirmer.

> ⚠️ Périmètre : le lot 1 porte ~40 fichiers (11 commandes, 14 services, 10 DTO, 2 value
> objects). Pour garder des revues et validations maîtrisables, il est découpé en PR
> successives (§4.1).

## 4. Lots — actions et tests

### 4.1 Lot 1 — Commandes intégrées (3.2.0)

**Préalable (spécifications)** : mettre à jour `docs/specs/MOD-13-PLATAU.md` avant le code :
nouvelle section « Traitements planifiés » (commandes, déclencheurs, effets observés), mode
historique vs intégré, source de configuration (RG-PLT-030), proxy (RG-PLT-032), limites
connues (import partiel, rejeu par offset). Marquer comme « comportement observé » ce qui
vient de la passerelle.

PR successives :

1. **PR 1.1 — Socle** : namespace dédié (`App\Platau\…` ou équivalent), paramètres
   `config/platau.php` (variables §5), client HTTP Plat'AU (OAuth2 client credentials PISTE,
   en-tête `Id-Acteur-Appelant`, `base_uri`, timeout 30 s, retry 5 essais sur 429/500/503
   via `RetryableHttpClient`, messages de retry identiques, messages d'erreur non tronqués,
   redirections), client Syncplicity optionnel, proxy (§2), cache du jeton PISTE **isolé par
   environnement**. Port des DTO/ValueObjects/services sans logique métier modifiée.
2. **PR 1.2 — Commandes en lecture seule côté Prevarisc** : `platau:healthcheck`,
   `platau:details-consultation`, `platau:details-avis`, `platau:enroler-acteur`.
3. **PR 1.3 — Réception** : `platau:lecture-notifications` (`--offset`), `platau:import`,
   `platau:import-pieces` (`--force-non-pec`) — ces deux dernières dépréciées.
4. **PR 1.4 — Émission** : `platau:export-pec` (`--consultation-id`, `--delai-reponse`),
   `platau:export-avis` (`--consultation-id`), `platau:renvoi-erreurs` (appel interne des
   exports sans `--config`).

Points d'attention du portage :

- Arguments, options, textes de sortie (horodatage façon Monolog) et codes retour
  `SUCCESS` conservés.
- Aucune dépendance au répertoire de la passerelle ; aucun Guzzle, `uma/dic`,
  `kamermans/*`, `caseyamcl/*` ajouté. Ajouts éventuels limités au nécessaire (ex.
  `adbario/php-dot-notation` pour `--champ`, à remplacer si `PropertyAccess` suffit ;
  `league/flysystem` remplacé par `Filesystem` Symfony si la sémantique est identique).
- `estCompatible()` du healthcheck conservé (contrôle de schéma).
- Pas de Messenger, Scheduler ni processus permanent.

Tests (lot 1) :

- **Unitaires** : portage des 6 tests existants de la passerelle (`DateReponse`,
  `PlatauNotification`, `DateParser`, `CalculDateLimiteReponse`, `PlatauConsultation`,
  `Dossier` DTO), regroupés par classe avec data providers.
- **Client HTTP** (`MockHttpClient`) : obtention/réutilisation du jeton, en-têtes, retry
  429/500/503 (5 essais) puis échec, erreurs 4xx avec corps complet, téléchargement de pièce
  (`Content-Disposition` → extension), multipart Syncplicity, proxy appliqué.
- **Commandes** (`CommandTester` + services simulés) : noms et alias, options, validation
  `--offset`, codes retour, messages clés, `renvoi-erreurs` sans `--config`.
- **Validation** : `castor symfony:validate` (PHPStan niveau 10, CS, tests unitaires).
  Les tests fonctionnels PHPUnit existants ont des échecs connus sans lien : ne pas s'y fier
  pour ce lot.

### 4.2 Lot 2 — Healthcheck partagé (3.2.0)

Actions :

- Un service unique de diagnostic Plat'AU (jeton PISTE + `healthcheck` Plat'AU +
  interprétation : version, maintenance, classification erreur Prevarisc / Plat'AU), utilisé
  par `IndexController` (route `accueil_platau_healthcheck`) et `platau:healthcheck`.
- Résolution de la configuration : `PISTE_CLIENT_ID` défini → configuration intégrée
  (URL depuis `PLATAU_URL` / `PISTE_ACCESS_TOKEN_URL` ou défauts applicatifs) ; sinon →
  comportement historique actuel (JSON + constantes lues dans `PlatauAbstract.php`).
- Web : délai court (5 s) conservé ; CLI : comportement de la commande conservé.
- Messages web, toasts, règles RG-PLT-029 à 037 inchangés.

Tests (lot 2) :

- Mode intégré / mode historique / configuration absente ou invalide → mêmes résultats
  affichés qu'aujourd'hui (mise à jour de `tests/Service/PlatauHealthcheckServiceTest.php`).
- Isolation `prod` / `prevision` : jetons et identifiants distincts.
- Cypress (si scénario existant sur le toast healthcheck) : non-régression d'affichage.

### 4.3 Recette interne avant livraison 3.2.0 (bloquante)

Environnement Docker de développement, **API Plat'AU simulée** (serveur de bouchons rejouant
des réponses réelles anonymisées) :

1. **Parité ancien / nouveau** : sur deux copies identiques de la base et du stockage,
   exécuter le même scénario avec `bin/platau` puis `bin/console` ; comparer les tables
   `dossier`, `piecejointe`, `dossierpj`, `platauconsultation`, `piecejointestatut` et les
   fichiers de `uploads/pieces-jointes` (contenu, nom, extension).
2. Scénarios : consultation avec pièces initiales ; consultation déjà existante ; pièces
   complémentaire / modificative / initiale ; versement document succès (84) / échec (85)
   dont code 9 ; PEC complète / incomplète / `--delai-reponse` ; avis avec prescriptions et
   pièces ; `renvoi-erreurs` ; Syncplicity activé / désactivé ; retry 503 puis succès ;
   erreur 4xx ; `--offset`.
3. **Pannes** : coupure pendant le téléchargement d'une pièce initiale (limite préexistante :
   vérifier que le comportement est **identique**, pas pire) ; base indisponible ; stockage
   non inscriptible ; jeton refusé ; proxy mal configuré.
4. **Multi-environnement** : `--env=prod` et `--env=prevision` sur la même instance →
   chaque commande écrit dans **sa** base et **son** stockage, avec **son** acteur.
   Vérifier qu'une variable exportée dans le shell (ex. `DATABASE_URL`) prime bien sur le
   `.env` et documenter le risque.
5. **Cron réel** : exécution via `crontab` d'un utilisateur non interactif (sans
   `SetEnv` Apache) pour valider la résolution des variables.

## 5. Configuration

### 5.1 À ajouter (par environnement : `.env.prod.local`, `.env.prevision.local`)

| Variable | Origine JSON | Obligatoire | Remarque |
|---|---|---|---|
| `PISTE_CLIENT_ID` | `platau.options.PISTE_CLIENT_ID` | Oui pour les commandes intégrées | Identifiant du client PISTE |
| `PISTE_CLIENT_SECRET` | `platau.options.PISTE_CLIENT_SECRET` | Oui | Secret |
| `PLATAU_ID_ACTEUR_APPELANT` | `platau.options.PLATAU_ID_ACTEUR_APPELANT` | Oui | **Différent entre prod et prevision** |
| `PLATAU_URL` | `platau.options.PLATAU_URL` (rare) | Non | Défaut : URL Plat'AU v13 de l'application |
| `PISTE_ACCESS_TOKEN_URL` | idem | Non | Défaut applicatif |
| `SYNCPLICITY_PISTE_CLIENT_ID` / `SYNCPLICITY_PISTE_CLIENT_SECRET` | `syncplicity.options.*` | Non (active Syncplicity) | Nom exact à figer en PR 1.1 (clés JSON identiques à Plat'AU, préfixe nécessaire) |
| `PREVARISC_DB_PLATAU_USER_ID` | `prevarisc.options.PREVARISC_DB_PLATAU_USER_ID` | Oui | Utilisateur technique créateur des dossiers |

### 5.2 À vérifier / déplacer

| Élément | Action |
|---|---|
| `PREVARISC_REAL_DATA_PATH`, `PREVARISC_DATASTORE_ADAPTER` (souvent en `SetEnv` Apache) | Reporter dans `.env.<env>.local` (syntaxe `NOM="valeur"`) ; vérifier que `{REAL_DATA_PATH}/uploads/pieces-jointes` == ancien `PREVARISC_PIECES_JOINTES_PATH` |
| `DATABASE_URL` | Vérifier qu'elle désigne la même base que `PREVARISC_DB_*` du JSON |
| Proxy | `PREVARISC_PROXY_*` en `.env` si activé ; sinon reprendre les `HTTP(S)_PROXY` de l'environnement du cron |
| Droits fichiers | Utilisateur du cron en écriture sur le stockage, lecture sur `.env*.local` |

### 5.3 À modifier

| Élément | Avant | Après |
|---|---|---|
| Crons | `php /…/passerelle/bin/platau --config=/…/config.json lecture-notifications` | `php /…/prevarisc/bin/console --env=prod --no-debug platau:lecture-notifications` (idem `--env=prevision`) |
| Supervision des logs cron | Format passerelle | Inchangé, sauf en-tête du healthcheck (§8) |

### 5.4 À conserver pendant la coexistence en 3.x

Conserver l'installation de la passerelle, son `config.json`,
`PLATAU_CONFIG_FILE` et `PREVARISC_PLATAU_PATH`, notamment pour le healthcheck
web. Leur retrait relève de la 4.x et dépend de la transition effective des
installations et du healthcheck web.

## 6. Procédure de bascule (par service : `prod` puis `prevision`, jamais simultanément)

### 6.1 Pré-contrôles (sans effet métier)

1. Prevarisc en 3.2.x, `doctrine:migrations:status` à jour pour l'environnement.
2. Variables §5.1 / §5.2 renseignées **sous le compte du cron**.
3. `php bin/console --env=<env> debug:dotenv` (ou équivalent) : valeurs attendues, pas de
   variable exportée contradictoire.
4. `php bin/console --env=<env> platau:healthcheck` → Plat'AU OK, base OK, schéma OK,
   acteur attendu affiché.
5. Healthcheck du tableau de bord OK pour l'environnement, avec sa configuration
   historique distincte de celle du CLI.
6. Choisir un **créneau calme** ; noter l'heure et le dernier offset traité dans les logs
   de l'ancienne passerelle ; sauvegarde base + stockage du service.

### 6.2 Bascule

1. Désactiver **tous** les crons `bin/platau` du service ; attendre la fin des exécutions
   en cours (`ps`).
2. Garder **suspendus** `export-pec`, `export-avis`, `renvoi-erreurs` le temps du contrôle.
3. Lancer **une fois, à la main**, `platau:lecture-notifications` sans `--offset`, sortie
   conservée dans un fichier.
4. Contrôler : logs sans erreur ; pour chaque consultation reçue, dossier créé, PEC
   `awaiting`, pièces présentes et ouvrables depuis l'interface. Un lot vide ne valide rien :
   attendre une vraie notification.
5. Si OK : activer les crons intégrés de lecture puis d'export ; surveiller le premier
   `export-pec` / `export-avis` réel (statuts `taken_into_account` / `treated`, absence
   d'`in_error`).

### 6.3 Surveillance post-bascule

Premiers jours : relecture quotidienne des logs cron, bloc « pièces jointes non envoyées »
du tableau de bord, statuts `in_error` / `on_error`, réception effective côté service
instructeur si retour disponible.

## 7. Rollback et corrections

| Situation | Action |
|---|---|
| Pré-contrôle KO | Ne pas basculer ; mode historique intact (aucune modification effectuée) |
| Erreur à la première lecture, **aucune écriture** | Arrêter le nouveau cron, réactiver l'ancien ; éventuel rejeu surveillé `bin/platau … lecture-notifications --offset=<offset journalisé>` |
| Dossier créé mais PEC ou pièces initiales incomplètes (**limite préexistante**) | Pas de rejeu : le dossier existant fait ignorer la notification. Correction ciblée : `platau:import-pieces` (ou l'ancienne commande) pour les pièces, mise à jour du statut PEC si nécessaire |
| `--offset` | Point de départ, **pas un filtre** : retraite aussi les notifications suivantes (statuts de pièces, renvois). Rétention et borne côté Plat'AU non garanties. Jamais automatique |
| Export en erreur | `in_error` → relance via l'interface (RG-PLT-010/014/021) ou `platau:renvoi-erreurs` après correction |
| Retour complet au mode historique | Couper les crons intégrés et attendre leur fin ; réactiver les crons `bin/platau` **sur l'état courant**, sans restaurer la base ni rejouer aveuglément. Le healthcheck web utilise déjà le JSON historique. |
| Écart de parité confirmé | Retour au mode historique pour le service concerné ; correctif en 3.2.x |

## 8. Limites connues

- Pas d'environnement Plat'AU de test côté SDIS : la première lecture intégrée est un vrai
  traitement de production.
- Import partiel (dossier créé, pièces incomplètes) non reprenable par rejeu : limite
  **préexistante**, non régressive ; amélioration possible en 3.3.0 ou dans une mineure ultérieure (changement de
  comportement, validation métier requise).
- Erreurs de traitement d'une notification journalisées mais code retour `0` (comportement
  actuel conservé).
- Codes retour sur exception non gérée : la passerelle sortait en erreur fatale PHP (255),
  Symfony Console renvoie 1 — à documenter pour les supervisions basées sur le code.
- En-tête de `platau:healthcheck` : nom/version de Prevarisc au lieu de
  « Passerelle Prevarisc PlatAU - dev ».
- Pas de verrou contre deux exécutions concurrentes (existant) ; candidat pour une mineure ultérieure.
- Variables exportées dans l'environnement du processus prioritaires sur `.env` : `--env`
  ne neutralise pas une variable héritée.
- Montée de version de l'API Plat'AU (v13 → v14) : désormais livrée par une version de
  Prevarisc (politique à définir : mineure si rétrocompatible pour les SDIS).

## 9. Documentation à produire

- `docs/specs/MOD-13-PLATAU.md` (avant le code).
- `docs/documentation_installation.md` : section Plat'AU (variables, mode intégré, crons).
- Guide `MIGRATION_3.2.md` (ou section dédiée) : procédure §6, rollback §7, checklist.
- `.env.example` : variables commentées, sans secrets.
- `CHANGELOG-3.x.md` : nouveauté 3.2.0 + annonce du retrait en 4.0.0.
- Optionnel (effort minimal) : avertissement dans le README de la passerelle renvoyant
  vers l'application.

## 10. Lot 4 — retrait (4.0.0) — rappel

Confirmer le retrait seulement après un retour d'expérience suffisant sur les bascules en 3.x.

Supprimer la lecture JSON et les variables historiques, le service healthcheck historique,
les tâches Castor `platau:*` et le montage compose de la passerelle dans `prevarisc-infra`,
la synchronisation de branches avec ce dépôt ; archiver le dépôt de la passerelle. Guide
`MIGRATION_4.0.md` : bascule obligatoire préalable (procédure §6).
