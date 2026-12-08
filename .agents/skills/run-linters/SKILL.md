---
name: run-linters
description: Choisir les commandes Castor de lint et de test pour l'application Prevarisc, en distinguant vérification et modification des fichiers.
---

# Commandes de lint et de test — application Prevarisc

Exécuter les commandes depuis la racine de `prevarisc-infra/`. Elles ciblent l'application `prevarisc-migration/`, pas les fichiers d'infrastructure. Pour les détails et les autres tâches, voir `CASTOR.md`.

## Commandes nominales

| Commande | Outil(s) | Comportement |
|----------|----------|--------------|
| `castor symfony:analyse` | PHPStan (niveau 10) | Analyse statique uniquement, aucune modification de fichier |
| `castor symfony:cs` | PHP-CS-Fixer + Twig-CS-Fixer | **Applique** les corrections de style directement sur les fichiers |
| `castor symfony:refactor` | Rector | Applique les refactorings Rector |
| `castor symfony:test` | PHPUnit | Lance les tests ; exclut le groupe `functional` par défaut |
| `castor symfony:test --all` | PHPUnit | Inclut également le groupe `functional` |
| `castor symfony:validate` | Swiss Knife, PHPStan, Rector, PHP-CS-Fixer, Twig-CS-Fixer, PHPUnit | Détecte les conflits, puis exécute les vérifications et les tests hors groupe `functional` ; Rector et les fixers ne corrigent pas les fichiers |

## Points importants

- `castor symfony:cs` modifie les fichiers. Utiliser `castor symfony:validate` pour vérifier le style sans écriture.
- `castor symfony:validate` vérifie les marqueurs de conflits, puis lance PHPStan, Rector, les deux fixers et PHPUnit en mode séquentiel ; il s'arrête au premier échec.
- `castor symfony:test` (sans `--all`) est la commande nominale pour valider les changements applicatifs. Les tests end-to-end navigateur sont dans `prevarisc-migration/cypress/`; `tests/Functional/` contient des tests PHPUnit HTTP de plus bas niveau.

## Cas d'usage typiques

- **Avant un commit applicatif** : `castor symfony:validate` (vérifie tout sans rien modifier).
- **Corriger le style après une modification** : `castor symfony:cs` (applique les correctifs), puis relancer `castor symfony:analyse` et `castor symfony:test` pour confirmer.
- **Corriger des erreurs PHPStan** : voir le skill `phpstan-fix` du dépôt `prevarisc-migration/`.
