# Guide de formation : Junior Nv1

Ce guide accompagne la lecture du code. Vous n'avez rien à écrire : ouvrez chaque fiche à côté des fichiers qu'elle cite et suivez les liens. Chaque fiche finit par quelques essais à faire soi-même.

## Ce que vous saurez expliquer à la fin

- La différence entre savoir qui est une personne et savoir ce qu'elle peut faire.
- Pourquoi un site ne connaît pas les mots de passe de ses membres.
- Ce qu'une limite de tentatives arrête, et ce qu'elle laisse passer.
- Ce que contiennent les deux cookies d'une connexion, et ce qui les rend inutiles.
- Quand un rôle ne suffit plus, et comment écrire un voter.
- Pourquoi un site redemande parfois un mot de passe à une personne déjà connectée.
- Comment voir le site à la place d'un membre sans lui demander son mot de passe.
- Pourquoi tester sur la même base que le site, et ce qu'un nombre de couverture veut dire.

## Ordre de lecture

Chaque fiche suit le même plan : ce que c'est, pourquoi ça existe, où le voir dans ce projet, comment lire ce code, à essayer, les commandes officielles utilisées, à retenir.

| Ordre | Fiche | Question à laquelle elle répond |
|---|---|---|
| 1 | [Authentification et autorisation](01-authentification-et-autorisation.md) | Qui êtes-vous, et qu'avez-vous le droit de faire ? |
| 2 | [Les mots de passe](02-mots-de-passe.md) | Comment vérifier un mot de passe sans le garder ? |
| 3 | [La connexion et ses attaques](03-connexion-et-attaques.md) | Comment défendre la porte du site ? |
| 4 | [Sessions et « se souvenir de moi »](04-sessions-et-se-souvenir-de-moi.md) | Comment le site reconnaît-il une personne d'une page à l'autre ? |
| 5 | [Rôles et voters](05-roles-et-voters.md) | Qui peut faire quoi, et sur qui ? |
| 6 | [Le mode sudo](06-mode-sudo.md) | Est-ce toujours la même personne devant l'écran ? |
| 7 | [L'emprunt d'identité](07-emprunt-d-identite.md) | Comment voir ce que voit un membre ? |
| 8 | [Les tests sur PostgreSQL](08-tests-sur-postgresql.md) | Comment tester sur la vraie base, sans la salir ? |
| 9 | [Analyse statique et couverture](09-analyse-statique-et-couverture.md) | Que disent les outils de la qualité du code et des tests ? |

Lisez les fiches 1 à 4 dans l'ordre : chacune s'appuie sur la précédente. La fiche 5 est la plus utile dans un vrai travail, car presque toute application a des règles de ce genre. Les fiches 8 et 9 peuvent se lire à part.

Puis trois documents de référence, à lire une fois et à rouvrir au besoin :

- [La base de données](../base-de-donnees.md) : la table des membres, et les commandes pour l'inspecter.
- [Docker](../docker.md) : les deux conteneurs, et pourquoi cette image ne va pas en ligne.
- [CI/CD](../ci-cd.md) : ce que GitHub vérifie à chaque changement.

Deux autres servent de carte : [l'arborescence](../arborescence.md) et [les versions](../versions.md).

## Déjà vu aux niveaux précédents

Ces sujets ne sont pas réexpliqués ici. Rouvrez la fiche correspondante si un point vous échappe.

| Sujet | Fiche | Ce qui sert dans ce niveau |
|---|---|---|
| HTTP et la requête | [Nv1 : 01-http-et-requete.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/01-http-et-requete.md) | Les méthodes `GET` et `POST`, les statuts 302, 303, 403 et 405 |
| Composer et Flex | [Nv1 : 02-composer-et-flex.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md) | Les recettes et `composer.lock` |
| Le routage | [Nv1 : 03-routage.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/03-routage.md) | `#[Route]`, et l'exigence sur `{id}` |
| Les contrôleurs | [Nv1 : 04-controleurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/04-controleurs.md) | `AbstractController`, `render()`, les redirections |
| Twig | [Nv1 : 05-twig.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/05-twig.md) | L'héritage, les blocs et l'échappement |
| Configuration et environnements | [Nv1 : 06-configuration-et-environnements.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/06-configuration-et-environnements.md) | Les blocs `when@test`, les fichiers `.env` et `APP_SECRET` |
| Les tests fonctionnels | [Nv1 : 07-tests.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/07-tests.md) | `WebTestCase`, les fournisseurs de données |
| Git | [Nv1 : 08-git.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/08-git.md) | Les commits, les branches et leur nommage |
| Les services et l'injection | [Nv2 : 02-injection-de-dependances.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/02-injection-de-dependances.md) | Les services reçus par les contrôleurs et le voter |
| Exceptions et erreurs | [Nv2 : 06-exceptions-et-erreurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/06-exceptions-et-erreurs.md) | Choisir le bon statut |
| L'ORM et les entités | [Nv3 : 01-orm-et-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/01-orm-et-entites.md) | Les attributs `#[ORM\...]` de `Member` |
| La connexion à la base | [Nv3 : 02-connexion-et-postgresql.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/02-connexion-et-postgresql.md) | `DATABASE_URL`, et pourquoi utiliser `symfony console` |
| Les migrations | [Nv3 : 03-migrations.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/03-migrations.md) | La création de la table `member` |
| L'EntityManager et le dépôt | [Nv3 : 04-entity-manager-et-repository.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/04-entity-manager-et-repository.md) | `persist()`, `flush()` et le QueryBuilder |
| Redirection et messages flash | [Nv3 : 05-crud-genere.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/05-crud-genere.md) | Le 303, et `Profil modifié.` |
| Validation, CSRF et échappement | [Nv3 : 06-validation-et-csrf.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/06-validation-et-csrf.md) | Le 422, et le jeton sans état |
| Les tests avec une base | [Nv3 : 07-tests-avec-base-de-donnees.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/07-tests-avec-base-de-donnees.md) | Repartir d'une base vide, remplacé ici par une transaction |
| Objet de saisie et entité | [Nv4 : 03-objet-de-saisie-et-entite.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/03-objet-de-saisie-et-entite.md) | `EmailData` et `Member`, les _property hooks_ |
| La validation | [Nv4 : 04-validation.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/04-validation.md) | `Sequentially`, `GroupSequence` et `UniqueEntity` |
| Transformateurs | [Nv4 : 05-transformateurs-et-types-sur-mesure.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/05-transformateurs-et-types-sur-mesure.md) | `PlainTextExtension`, et les types de champ maison |
| La concurrence | [Nv4 : 07-concurrence-et-donnees-personnelles.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/07-concurrence-et-donnees-personnelles.md) | L'adresse prise au dernier moment, et `single-submit.js` |
| Les fixtures | [Nv5 : 02-fixtures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/02-fixtures.md) | Les comptes de démonstration, et la base vidée |
| La pagination | [Nv5 : 04-pagination.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/04-pagination.md) | La liste des membres, en plus simple |
| Les pages d'erreur | [Nv5 : 07-pages-derreur.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/07-pages-derreur.md) | Les pages 404 et 403 |

## Parcours du code conseillé

Suivez une connexion, puis une page sensible, fichier par fichier.

### `POST /connexion` : Camille se connecte

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 1 | [templates/security/login.html.twig](../../templates/security/login.html.twig) | Les champs `_username` et `_password`, et le jeton CSRF caché |
| 2 | [public/index.php](../../public/index.php) | Le point d'entrée unique |
| 3 | [config/packages/security.yaml](../../config/packages/security.yaml) | Le pare-feu `main` reconnaît `check_path: app_login` en `POST`. **Le contrôleur ne sera pas appelé** |
| 4 | [config/packages/security.yaml](../../config/packages/security.yaml) | `login_throttling` vérifie qu'il reste des essais, puis `enable_csrf` fait vérifier le jeton |
| 5 | [src/Repository/MemberRepository.php](../../src/Repository/MemberRepository.php) | `loadUserByIdentifier()` cherche le compte |
| 6 | [src/Entity/Member.php](../../src/Entity/Member.php) | `normalizeEmail()` nettoie l'adresse, `getPassword()` donne l'empreinte à comparer |
| 7 | [src/Security/AccountChecker.php](../../src/Security/AccountChecker.php) | Le mot de passe est bon : `checkPostAuth()` vérifie que le compte est actif |
| 8 | [src/Security/PasswordConfirmation.php](../../src/Security/PasswordConfirmation.php) | `onLogin()`, que Symfony appelle après chaque connexion réussie, s'arrête tôt : Camille n'était pas connectée avant |
| 9 | [config/packages/security.yaml](../../config/packages/security.yaml) | `default_target_path: app_profile` : réponse 302 vers `/profil`, avec un nouveau cookie `PHPSESSID` |

Avec un mauvais mot de passe, le parcours s'arrête à l'étape 6. Symfony redirige vers `GET /connexion`, et c'est [SecurityController](../../src/Controller/SecurityController.php) qui affiche l'erreur.

### `GET /profil/mot-de-passe` : une page sensible

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 1 | [config/packages/security.yaml](../../config/packages/security.yaml) | Le pare-feu lit la session et recharge Camille depuis la base |
| 2 | [src/Security/AccountChecker.php](../../src/Security/AccountChecker.php) | Appelé de nouveau, grâce à `user_checker_on_refresh` |
| 3 | [src/Controller/ProfileController.php](../../src/Controller/ProfileController.php) | Sur la classe, `#[IsGranted('ROLE_USER')]`. Sur `password()`, deux autres attributs, lus dans l'ordre |
| 4 | [src/Security/SensitiveAction.php](../../src/Security/SensitiveAction.php) | Premier attribut : pas pendant un emprunt d'identité |

La suite dépend du temps écoulé depuis la saisie du mot de passe.

**Moins de cinq minutes.** L'action s'exécute :

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 5 | [src/Form/NewPasswordType.php](../../src/Form/NewPasswordType.php) et [src/Form/ChosenPasswordType.php](../../src/Form/ChosenPasswordType.php) | Le formulaire, avec le mot de passe saisi deux fois |
| 6 | [templates/profile/password.html.twig](../../templates/profile/password.html.twig) | La page, réponse 200 |

**Plus de cinq minutes.** `IS_AUTHENTICATED_VERY_RECENTLY` refuse :

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 5 | [src/Controller/SecurityController.php](../../src/Controller/SecurityController.php) | Après une redirection 302, `login()` demande à `PasswordConfirmation` quelle page montrer |
| 6 | [src/Security/PasswordConfirmation.php](../../src/Security/PasswordConfirmation.php) | `isAsked()` répond oui, pour ce seul affichage |
| 7 | [templates/security/login.html.twig](../../templates/security/login.html.twig) | « Confirmez votre mot de passe », avec l'adresse en lecture seule |
| 8 | [src/Security/PasswordConfirmation.php](../../src/Security/PasswordConfirmation.php) | Après le bon mot de passe, Symfony appelle de nouveau `onLogin()`, qui change cette fois le numéro de session. Retour à `/profil/mot-de-passe` |
| 9 | [tests/Controller/SudoTest.php](../../tests/Controller/SudoTest.php) | `testSensitivePageAsksForThePasswordAfterFiveMinutes()` rejoue ce parcours |

## Pour essayer

Rien de tout cela n'est obligatoire, mais voir le site tourner aide à lire le code. Démarrez-le comme l'explique [le README](../../README.md#démarrage-avec-docker), puis suivez la partie « À essayer » de chaque fiche.

Si la connexion répond « Trop de tentatives… » pendant vos essais, videz les compteurs :

```bash
docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
```

Après un essai qui modifie un fichier du projet, `git status` et `git diff` montrent ce qu'il reste à remettre en place.

Quand vous avez fini, arrêtez tout. `down -v` supprime aussi la base, donc vos comptes :

```bash
docker compose down -v
```
