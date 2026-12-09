# Infrastructure Prevarisc

Ce dépôt contient l'infrastructure Docker et Castor partagée. Le code applicatif se trouve dans des dépôts distincts, notamment `prevarisc-migration/` et `prevarisc-passerelle-platau/` ; `prevarisc/` est la référence Zend figée, en lecture seule.

## Périmètre et sécurité

- Modifier l'infrastructure dans ce dépôt. Pour les corrections et évolutions applicatives, travailler dans le dépôt Git de l'application concernée.
- Ne jamais modifier `prevarisc/`.
- Ne jamais changer de branche ni en extraire une autre sans l'autorisation explicite de l'utilisateur.
- Ne pas ajouter Symfony Messenger, un ordonnanceur ou une autre fonctionnalité nécessitant un processus worker de longue durée ; les changements d'infrastructure côté client sont trop coûteux à déployer.
- Créer un commit pour les changements terminés en respectant le format Conventional Commits défini dans `GIT_FLOW.md` (`type(scope): description`). Rédiger les messages de commit en français.

## Vérifications

- Exécuter les commandes Castor depuis la racine de ce dépôt, sauf indication contraire dans leur documentation. Voir `CASTOR.md` pour les tâches d'orchestration et de vérification.
- Choisir les vérifications adaptées à l'infrastructure modifiée. Le skill `run-linters` décrit les vérifications applicatives ; `castor symfony:validate` vérifie `prevarisc-migration/`, pas les changements d'infrastructure.
- Le dépôt applicatif contient le skill `analyse-legacy` pour comparer le comportement actuel à la référence figée.
