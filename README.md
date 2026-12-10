# Infrastructure Prevarisc

Dépôt de l'infrastructure Docker pour Prevarisc. Il orchestre les dépôts applicatifs et leurs dépendances :

| Dépôt | Rôle |
|---|---|
| `prevarisc/` | Référence historique Zend 1.12 (lecture seule, non livrée aux clients) |
| `prevarisc-migration/` | Application Symfony 7.4 en production ; les corrections et évolutions se font dans ce dépôt |
| `prevarisc-passerelle-platau/` | Passerelle Plat'AU autonome, conservée pendant la coexistence en 3.x avec les commandes intégrées à Prevarisc |
| [`odtphp`](https://github.com/atos-df-rennes/odtphp) | Fork maintenu pour compatibilité avec la stack PHP actuelle, utilisé comme dépendance Composer de l'application |

---

Les commandes Plat'AU intégrées sont présentes sur `develop` de l'application.
Leur présence ne bascule pas les crons et ne supprime pas la passerelle
autonome. Le healthcheck web utilise encore sa configuration historique.
Consulter le [plan d'intégration](docs/platau/integration_application/plan.md)
et la documentation de la version applicative déployée avant toute bascule.

## Installation de développement

### Pré-requis

- [WSL en version 2](https://learn.microsoft.com/en-us/windows/wsl/install) | Cela nécessite d'activer les options de virtualisation dans le BIOS
- [Castor](https://castor.jolicode.com/installation/#as-a-static-binary) — task runner utilisé pour piloter l'environnement
- (Recommandé) [Activer l'autocomplétion Castor](https://castor.jolicode.com/going-further/interacting-with-castor/autocomplete/#installation)

### Démarrage rapide

```bash
# 1. Cloner ce dépôt
git clone https://github.com/atos-df-rennes/prevarisc-infra.git
cd prevarisc-infra

# 2. Installation complète (clone des repos, Docker, .env, Composer, migrations)
castor prevarisc:setup

# 3. L'application est prête — l'URL est affichée en fin de setup
```

Pour les sessions suivantes :

```bash
castor docker:start   # démarrer
castor docker:stop    # arrêter
```

### Référence des commandes

Toutes les commandes disponibles sont documentées dans **[CASTOR.md](CASTOR.md)**, avec les cas d'usage de chacune.

Pour la liste brute : `castor list`

---

## Comparaison ponctuelle avec le legacy

Le fichier optionnel `compose.legacy.yaml` expose Zend sous PHP 7.1.33 sur
<http://localhost:7070>, uniquement sur l'interface locale. Il utilise une base
MariaDB distincte, sans port publié. Le code historique est monté en lecture
seule ; les pièces jointes sont copiées dans le dossier indépendant `legacy-data/`
(accessible sur le filesystem, ex. pour comparer les fichiers générés). Le cache,
les fichiers temporaires ODT et le cookie de session sont séparés. Les modifications
de droits et de pièces jointes dans cette copie ne sont pas répercutées dans Symfony.

Préparer les assets Bootstrap 2 supprimés du checkout historique, sans le modifier :

```bash
mkdir -p php/legacy/assets
git -C prevarisc archive 8f7ef8a0^ public/css public/js public/min public/images public/img \
  | tar -x --strip-components=1 -C php/legacy/assets
```

Au premier démarrage, créer la base et y importer une copie de la base courante.
**Relancer l'import remplace les données de la copie legacy.**

```bash
docker compose -f compose.dev.yaml -f compose.legacy.yaml up -d --no-deps --wait legacy-db
set -o pipefail
docker compose -f compose.dev.yaml exec -T db sh -c \
  'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mariadb-dump -uroot --single-transaction --skip-lock-tables --hex-blob "$MYSQL_DATABASE"' \
  | docker compose -f compose.dev.yaml -f compose.legacy.yaml exec -T legacy-db sh -c \
    'export MYSQL_PWD="$MYSQL_PASSWORD"; exec mariadb -u"$MYSQL_USER" "$MYSQL_DATABASE"'
```

**Si le legacy utilisait déjà le volume `legacy_files_data`**, transférer ses
données avant de le réutiliser avec le montage `legacy-data/`. Changer le montage
ne transfère pas les fichiers : Docker crée sinon un dossier vide appartenant à
`root`, sans modèles de rapports et non accessible en écriture par Apache.

La commande suivante conserve le volume et ne remplace aucun fichier déjà présent
dans `legacy-data/` (adapter le préfixe `prevarisc-infra` si le projet Compose a
été renommé) :

```bash
mkdir -p legacy-data
docker compose -f compose.dev.yaml -f compose.legacy.yaml run --rm --no-deps --user root \
  -v prevarisc-infra_legacy_files_data:/tmp/legacy-source:ro \
  --entrypoint sh legacy -ec '
    target=/var/www/html/prevarisc-migration/public/data
    test -d /tmp/legacy-source/uploads/documents/0
    cp -an /tmp/legacy-source/. "$target/"
    chown -R www-data:www-data "$target"
    chmod -R u+rwX "$target"
  '
docker compose -f compose.dev.yaml -f compose.legacy.yaml up -d --no-deps legacy
```

**Pour une nouvelle installation uniquement**, copier les fichiers Symfony une
seule fois dans `legacy-data/`, avant de démarrer le legacy. La commande refuse
d'écraser un dossier déjà peuplé et ne modifie pas les fichiers de Symfony :

```bash
mkdir -p legacy-data
docker compose -f compose.dev.yaml -f compose.legacy.yaml run --rm --no-deps --user root \
  -v "$PWD/prevarisc-migration/public/data:/tmp/legacy-source:ro" \
  --entrypoint sh legacy -ec '
    target=/var/www/html/prevarisc-migration/public/data
    test -z "$(ls -A "$target")" || { echo "Dossier legacy-data non vide : copie annulée." >&2; exit 1; }
    cp -a /tmp/legacy-source/. "$target/"
    chown -R www-data:www-data "$target"
    chmod -R u+rwX "$target"
  '
docker compose -f compose.dev.yaml -f compose.legacy.yaml up -d --no-deps --build legacy
```

Pour les démarrages suivants, sans réimporter la base :

```bash
docker compose -f compose.dev.yaml -f compose.legacy.yaml up -d legacy
```

Pour arrêter uniquement cet environnement, en conservant sa base et ses fichiers :

```bash
docker compose -f compose.dev.yaml -f compose.legacy.yaml stop legacy legacy-db
```

PHP 7.1 est obsolète : ne pas exposer ce service sur le réseau. L'authentification
CAS/LDAP/NTLM et les courriels y sont désactivés. Zend ne reconnaît que les anciens
mots de passe MD5 salés, pas ceux réencodés par Symfony. Les ajouts, modifications
et suppressions de pièces jointes ne concernent que la copie legacy.

---

## Installation de production

À venir.
