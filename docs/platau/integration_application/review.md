> **Archive de revue initiale.** Cette analyse concerne la première proposition
> sur `feature/integration-passerelle`, pas l'état actuel de `develop`. Les
> commandes ont depuis été intégrées par tranches ; les constats et
> recommandations ci-dessous ne constituent pas une liste de défauts actuels.
> Voir le [plan actualisé](plan.md) et la recette de l'application.

Je ne recommande pas de fusionner la PR 1.1 en l’état. Le risque immédiat pour les SDIS est limité : je n’ai trouvé ni commande intégrée ni appel depuis le parcours existant vers `App\Platau`. Le tableau de bord conserve son healthcheck historique. En revanche, la coexistence ne démontre pas la parité : plusieurs comportements changeront dès le premier branchement. Le problème n’est pas tant le nombre de fichiers que le fait de devoir approuver ensemble l’authentification, les échanges métier et les écritures en base et sur disque.

J’ai relu les 37 fichiers du répertoire de travail de feature/integration-passerelle — l’index Git est vide — en prenant comme référence la passerelle locale au commit `66980d6`. C’est une relecture statique, pas une recette sur une installation SDIS.

## Écarts à traiter avant de brancher les commandes

### Bloquant pour l’enrôlement

`src/Platau/PlatauApiClient.php:17-19` interdit de construire le client sans identifiant acteur. Or `PlatauActeur.php:15-36` sert précisément à obtenir cet identifiant. La passerelle omettait l’en-tête quand l’acteur n’était pas encore connu (`PlatauAbstract.php:93-97`). Un nouveau SDIS ne pourra donc pas s’enrôler par ce chemin.

**Action proposée :** autoriser le client sans acteur pour l’enrôlement ; exiger l’identifiant sur les opérations qui en ont besoin. Vérifier la requête d’enrôlement sans en-tête acteur.

### Important — jeton refusé

`src/Platau/PlatauApiClient.php:32-40` et `PisteTokenProvider.php:31-55` réutilisent le jeton en cache sans l’invalider sur un 401. Le middleware de la passerelle renouvelait le jeton et retentait une fois ; le healthcheck actuel de l’application sait également l’invalider (`src/Service/Platau/PlatauHealthcheckService.php:35-36`). Un jeton révoqué avant son expiration peut donc faire échouer plusieurs exécutions successives.

**Action proposée :** rétablir un seul renouvellement sur 401, distinct des reprises sur 429/500/503. Couvrir 401 → nouveau jeton → succès et le second 401 définitif.

### Important — diagnostic HTTP perdu

`src/Platau/Service/PlatauNomenclature.php:17-28` utilise `getContent(false)` puis traite le corps comme une liste de nomenclatures. Un 403 avec `{"message":"…"}` devient ainsi une erreur PHP dans le filtre typé, au lieu de signaler le refus de Plat’AU. La passerelle levait l’erreur HTTP avant ce traitement.

**Action proposée :** utiliser `toArray()` sur le chemin nominal ; ne lire le corps brut que pour enrichir le diagnostic d’erreur.

### Important — disponibilité de la base

`src/Platau/Service/Prevarisc.php:118-124` renvoie le booléen de `Connection::connect()`. Avec la version de DBAL du projet, il vaut `false` si la connexion est déjà ouverte. L’appel est copié, mais la connexion est maintenant celle de Symfony, potentiellement déjà utilisée. Un contrôle peut annoncer une panne sur une base saine.

**Action proposée :** tester la disponibilité par une requête légère ; vérifier que deux contrôles consécutifs réussissent.

### Important avant migration des pièces

`src/Platau/Service/Prevarisc.php:441-445,475-483` utilise désormais `app.files_path/uploads/pieces-jointes`, alors que la passerelle acceptait une racine indépendante. Aligner le chemin sur celui de l’interface est cohérent, mais rien ne prouve que les deux chemins désignent le même volume chez chaque SDIS. Une ligne déjà présente en base peut en outre faire ignorer la pièce au rejeu (`:369-379`).

**Action proposée :** faire de la lecture d’une pièce historique connue, depuis l’environnement cible, un prérequis de bascule. Ce n’est pas une perte de fichiers constatée, ni quelque chose qu’un test unitaire peut garantir.

## Ce que je simplifierais avec Symfony

La simplification la plus rentable est dans la construction des clients, pas dans les DTO. `PlatauClientFactory.php:19-55` crée trois transports à la main, construit le client optionnel, puis active Syncplicity par setter. En parallèle, `config/services.php:226-234` redécrit une partie de cet assemblage. Je déclarerais des clients HTTP nommés, injectés par constructeur, en gardant explicites le proxy, les reprises et la séparation des identifiants. Le téléchargement de pièces et l’upload vers l’URL du ticket doivent rester distincts du client authentifié Plat’AU. C’est à la fois moins de code d’assemblage et un câblage qu’on peut réellement exercer en test.

Deux autres simplifications peuvent attendre leur tranche : injecter le dénormaliseur plutôt que recréer un Serializer à chaque recherche (`PlatauConsultation.php:36-41`), et ne porter de `Prevarisc.php` que les méthodes nécessaires à la commande introduite. Je ne remplacerais pas les 669 lignes par une réécriture Doctrine en bloc : cela rendrait encore plus difficile de distinguer modernisation et changement métier.

## Le découpage que je livrerais

1. **PR 1.1 : une seule commande explicite, en lecture seule.** Je choisirais `platau:details-consultation` : configuration d’environnement, jeton PISTE, client HTTP et lecture d’une consultation par identifiant. Pas de cron, de Syncplicity, d’écriture locale ni de modification du tableau de bord. Le critère de recette est compréhensible : pour une même réponse Plat’AU, les deux commandes donnent le même détail ; sur un refus, l’opérateur obtient un diagnostic exploitable.
2. **Ensuite, réception d’une consultation, puis de ses pièces.** Introduire à ce moment les seules écritures nécessaires. Comparer les lignes et les fichiers produits à partir de cas anonymisés : import initial, pièce déjà reçue, échec après création du dossier, puis rejeu.
3. **Enfin, les transmissions sortantes, une commande à la fois : PEC, puis avis.** Comparer les requêtes générées et les transitions de statut sur des réponses enregistrées, sans envoyer deux fois au service réel. Garder la bascule du cron comme décision d’exploitation distincte.

Les tests présents donnent déjà de bons points d’appui sur les dates de PEC, les en-têtes et certains statuts de reprise. Ce qu’ils ne prouvent pas, c’est qu’une commande obtenue du conteneur Symfony produit le même résultat observable que la passerelle. C’est cette preuve que je demanderais pour chaque tranche, plutôt que de demander aux SDIS de valider 37 fichiers. Je marquerais aussi les commandes et alias de `docs/specs/MOD-13-PLATAU.md:69-77` comme prévus tant qu’ils ne sont pas livrés.

Je te recommande de faire un commit de sauvegarde des 37 fichiers sur ta branche actuelle, mais de ne pas le fusionner. Ensuite, on prépare la PR 1.1 sur une branche distincte, créée depuis la branche cible avant le portage. On y reprend uniquement ce qui sert à `platau:details-consultation`. Ton travail reste disponible dans Git pour les tranches suivantes.

Les ajustements se font donc à partir du code déjà produit, mais dans la tranche qui en a besoin. Par exemple, le renouvellement du jeton sur 401 et l’injection du client HTTP concernent la première commande. Le chemin des pièces jointes, Syncplicity et les écritures en base restent dans la sauvegarde jusqu’à la PR correspondante. Pas besoin de les corriger maintenant, ni de les réécrire plus tard.

Je déconseille de faire « gros commit, puis petits correctifs » dans la même PR : même avec des commits propres, le diff à approuver resterait de 37 fichiers. Le commit de sauvegarde sert à ne rien perdre ; la branche de livraison séparée sert à ne faire relire que ce qu’on livre.

Je n’ai rien commité ni changé de branche.
