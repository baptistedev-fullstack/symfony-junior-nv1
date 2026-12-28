# Arborescence du projet

Chaque dossier et fichier du projet, avec son rôle et son origine. La colonne « Origine » indique qui l'a créé : **écrit** veut dire écrit pour ce projet, **recette** veut dire créé par une [recette Flex](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md), **généré** veut dire créé par un outil. Un nom de commande, comme `make:user`, dit laquelle.

```text
Junior-Nv1/
├── .github/workflows/    Intégration continue
├── bin/                  Exécutables du projet
├── config/               Configuration de Symfony
├── docs/                 Documentation de formation
├── public/               Seul dossier exposé au web
├── src/                  Code PHP de l'application
├── templates/            Templates Twig
├── tests/                Tests automatisés
├── var/                  Cache, limite de tentatives et couverture (non versionné)
└── vendor/               Dépendances (non versionné)
```

## Racine

| Fichier | Rôle | Origine |
|---|---|---|
| [README.md](../README.md) | Présentation du niveau et démarrage | Écrit |
| [AGENTS.md](../AGENTS.md) | Consignes pour les assistants de code | Recette |
| [LICENSE](../LICENSE) | Licence MIT | Écrit |
| [composer.json](../composer.json) | Les dépendances demandées | Généré, puis complété |
| [composer.lock](../composer.lock) | Les versions exactes installées | Généré par Composer |
| [symfony.lock](../symfony.lock) | Les recettes appliquées | Généré par Flex |
| [Dockerfile](../Dockerfile) | L'image de développement, voir [docker.md](docker.md) | Écrit |
| [compose.yaml](../compose.yaml) | Le lancement des services `app` et `database` | Recette pour `database`, écrit pour `app` |
| [compose.override.yaml](../compose.override.yaml) | Le port de la base, publié sur votre machine seulement | Recette, puis modifié |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans l'image | Écrit |
| [.env](../.env) | Les variables par défaut, dont `DATABASE_URL`, au port volontairement inutilisé | Recette, puis complété |
| [.env.dev](../.env.dev) | Les variables de `dev`, dont un `APP_SECRET` public | Recette |
| [.env.test](../.env.test) | Les variables de `test` | Recette |
| [.gitignore](../.gitignore) | Ce que Git ne suit pas | Recette, puis complété |
| [.editorconfig](../.editorconfig) | Le format des fichiers pour les éditeurs | Recette |
| [.symfony.local.yaml](../.symfony.local.yaml) | Les réglages du serveur local de la Symfony CLI | Recette |
| [phpunit.dist.xml](../phpunit.dist.xml) | La configuration de PHPUnit, dont l'extension qui annule les écritures | Recette, puis complété |
| [phpstan.dist.neon](../phpstan.dist.neon) | La configuration de PHPStan, au niveau 8 | Écrit |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Les règles de mise en forme | Recette |

Les fichiers `.env.local`, `.env.local.php` et `.env.*.local` sont personnels : Git les ignore, et le projet n'en a pas besoin.

## `.github/workflows/`

| Fichier | Rôle |
|---|---|
| [ci.yml](../.github/workflows/ci.yml) | La CI GitHub Actions, voir [ci-cd.md](ci-cd.md) |

## `bin/`

| Fichier | Rôle | Origine |
|---|---|---|
| [console](../bin/console) | Point d'entrée des commandes Symfony | Recette |
| [phpunit](../bin/phpunit) | Lanceur des tests | Recette |

## `config/`

| Fichier | Rôle | Origine |
|---|---|---|
| [bundles.php](../config/bundles.php) | Les bundles actifs par environnement | Flex, puis complété |
| [routes.yaml](../config/routes.yaml) | Le chargement des routes par attributs | Recette |
| [routes/framework.yaml](../config/routes/framework.yaml) | La route d'aperçu des erreurs, en `dev` | Recette |
| [routes/security.yaml](../config/routes/security.yaml) | Le chargeur des routes de sécurité, sans effet ici : nos contrôleurs déclarent les leurs | Recette |
| [routes/web_profiler.yaml](../config/routes/web_profiler.yaml) | Les routes du Profiler, en `dev` | Recette |
| [services.yaml](../config/services.yaml) | La déclaration des classes de `src/` comme services | Recette |
| [preload.php](../config/preload.php) | Une optimisation de `prod`, inutilisée ici | Recette |
| [reference.php](../config/reference.php) et [schema.json](../config/schema.json) | La description de toutes les options, à ne pas modifier | Généré |
| [packages/security.yaml](../config/packages/security.yaml) | **Le fichier central de ce niveau** : connexion, limite de tentatives, rôles, emprunt d'identité | Recette, complété par `make:user` et `make:security:form-login`, puis à la main |
| [packages/csrf_protection.yaml](../config/packages/csrf_protection.yaml) | Les jetons CSRF sans état, dont `member_status`, ajouté ici | Recette, puis complété |
| [packages/framework.yaml](../config/packages/framework.yaml) | Le secret, la langue française, la session et le mode test | Recette, puis complété |
| [packages/translation.yaml](../config/packages/translation.yaml) | Le dossier des traductions. Il n'existe pas : seuls les messages de Symfony sont traduits | Recette |
| [packages/doctrine.yaml](../config/packages/doctrine.yaml) | La connexion, les entités et le suffixe `_test` | Recette |
| [packages/doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Le dossier des migrations | Recette |
| [packages/form.yaml](../config/packages/form.yaml) | Le jeton CSRF des formulaires | Recette |
| [packages/twig.yaml](../config/packages/twig.yaml) | Les réglages de Twig, dont le thème de formulaire | Recette, puis complété |
| [packages/cache.yaml](../config/packages/cache.yaml), [packages/routing.yaml](../config/packages/routing.yaml), [packages/validator.yaml](../config/packages/validator.yaml), [packages/web_profiler.yaml](../config/packages/web_profiler.yaml) | Les réglages du cache, du routeur, de la validation et du Profiler | Recette |

## `docs/`

| Fichier | Rôle |
|---|---|
| [arborescence.md](arborescence.md) | Ce document |
| [versions.md](versions.md) | Les versions et les paquets |
| [base-de-donnees.md](base-de-donnees.md) | La table des membres et les commandes pour l'inspecter |
| [docker.md](docker.md) | Docker, et les limites de l'image |
| [ci-cd.md](ci-cd.md) | La CI expliquée étape par étape |
| [formations/index.md](formations/index.md) | L'ordre de lecture et le parcours du code |
| [formations/01-authentification-et-autorisation.md](formations/01-authentification-et-autorisation.md) | Le pare-feu, le jeton et la session |
| [formations/02-mots-de-passe.md](formations/02-mots-de-passe.md) | Le hachage |
| [formations/03-connexion-et-attaques.md](formations/03-connexion-et-attaques.md) | La limite de tentatives et les attaques de la connexion |
| [formations/04-sessions-et-se-souvenir-de-moi.md](formations/04-sessions-et-se-souvenir-de-moi.md) | Les cookies et la fin des sessions |
| [formations/05-roles-et-voters.md](formations/05-roles-et-voters.md) | Les droits |
| [formations/06-mode-sudo.md](formations/06-mode-sudo.md) | La confirmation du mot de passe |
| [formations/07-emprunt-d-identite.md](formations/07-emprunt-d-identite.md) | L'emprunt d'identité |
| [formations/08-tests-sur-postgresql.md](formations/08-tests-sur-postgresql.md) | Les tests sur la vraie base |
| [formations/09-analyse-statique-et-couverture.md](formations/09-analyse-statique-et-couverture.md) | PHPStan, PHP-CS-Fixer et la couverture |

## `public/`

| Fichier | Rôle | Origine |
|---|---|---|
| [index.php](../public/index.php) | Le contrôleur frontal | Recette |
| [css/app.css](../public/css/app.css) | La feuille de style du site | Repris de Debutant-Nv5, puis complété |
| [js/single-submit.js](../public/js/single-submit.js) | Bloque le second envoi d'un formulaire | Repris de Debutant-Nv5 |

## `src/`

| Fichier | Rôle | Origine |
|---|---|---|
| [Kernel.php](../src/Kernel.php) | Le cœur de l'application. Fixe le fuseau de PHP à UTC | Recette, puis complété |
| [Entity/Member.php](../src/Entity/Member.php) | Le membre, qui est aussi le compte de connexion | `make:user`, puis réécrit |
| [Repository/MemberRepository.php](../src/Repository/MemberRepository.php) | La recherche d'un compte à la connexion, la liste page par page | `make:user`, puis complété |
| [Migrations/Version20261216175136.php](../src/Migrations/Version20261216175136.php) | La création de la table | `make:migration`, puis complété |
| [DataFixtures/AppFixtures.php](../src/DataFixtures/AppFixtures.php) | Les comptes de démonstration | Recette, puis réécrit |
| [Command/ChangeRoleCommand.php](../src/Command/ChangeRoleCommand.php) | La commande `app:member:role` | `make:command`, puis réécrit |

### `src/Security/` : les décisions

| Fichier | Rôle | Origine |
|---|---|---|
| [Role.php](../src/Security/Role.php) | Les trois rôles et leur nom français | Écrit |
| [Voter/MemberVoter.php](../src/Security/Voter/MemberVoter.php) | Qui peut faire quoi sur quel membre | `make:voter`, puis réécrit |
| [AccountChecker.php](../src/Security/AccountChecker.php) | Le refus des comptes désactivés | Écrit |
| [SensitiveAction.php](../src/Security/SensitiveAction.php) | La règle et le message du refus pendant un emprunt | Écrit |
| [PasswordConfirmation.php](../src/Security/PasswordConfirmation.php) | Le moment où la page de connexion devient une confirmation | Écrit |
| [SingleImpersonation.php](../src/Security/SingleImpersonation.php) | L'interdiction d'enchaîner deux emprunts | Écrit |

### `src/Controller/` : les pages

| Fichier | Rôle | Origine |
|---|---|---|
| [HomeController.php](../src/Controller/HomeController.php) | L'accueil | `make:controller`, puis réécrit |
| [RegistrationController.php](../src/Controller/RegistrationController.php) | L'inscription | `make:registration-form`, puis réécrit |
| [SecurityController.php](../src/Controller/SecurityController.php) | La connexion et la déconnexion | `make:security:form-login`, puis réécrit |
| [ProfileController.php](../src/Controller/ProfileController.php) | Le profil et ses trois formulaires | `make:controller`, puis réécrit |
| [Admin/MemberController.php](../src/Controller/Admin/MemberController.php) | L'administration des membres | Écrit |
| [.gitignore](../src/Controller/.gitignore) | Un fichier vide, qui faisait exister le dossier dans Git | Recette |

### `src/Account/`, `src/Form/` et `src/Validator/` : les saisies

| Fichier | Rôle | Origine |
|---|---|---|
| [Account/EmailData.php](../src/Account/EmailData.php) | La saisie d'une adresse et ses règles | Écrit |
| [Account/RegistrationData.php](../src/Account/RegistrationData.php) | La saisie de l'inscription, qui hérite de la précédente | Écrit |
| [Account/ProfileData.php](../src/Account/ProfileData.php) et [Account/PasswordData.php](../src/Account/PasswordData.php) | La saisie d'un nom, et d'un nouveau mot de passe | Écrit |
| [Account/MemberSaver.php](../src/Account/MemberSaver.php) | L'enregistrement, même si l'adresse est prise au dernier moment | Écrit |
| [Form/RegistrationType.php](../src/Form/RegistrationType.php) | Le formulaire d'inscription | `make:registration-form`, puis réécrit |
| [Form/ProfileType.php](../src/Form/ProfileType.php), [Form/EmailChangeType.php](../src/Form/EmailChangeType.php), [Form/NewPasswordType.php](../src/Form/NewPasswordType.php), [Form/RoleType.php](../src/Form/RoleType.php) | Les quatre autres formulaires | `make:form`, puis réécrits |
| [Form/MemberEmailType.php](../src/Form/MemberEmailType.php) et [Form/ChosenPasswordType.php](../src/Form/ChosenPasswordType.php) | Les champs « adresse » et « mot de passe choisi », partagés | Écrit |
| [Form/PlainTextTransformer.php](../src/Form/PlainTextTransformer.php) et [Form/Extension/PlainTextExtension.php](../src/Form/Extension/PlainTextExtension.php) | Le refus des caractères de contrôle, sauf dans un mot de passe | Repris de Debutant-Nv5, puis adapté |
| [Validator/StrongPassword.php](../src/Validator/StrongPassword.php) et [Validator/MemberName.php](../src/Validator/MemberName.php) | Les règles du mot de passe et du nom, partagées | Écrit |

## `templates/`

| Fichier | Rôle | Origine |
|---|---|---|
| [base.html.twig](../templates/base.html.twig) | Le squelette, le menu, les messages et le bandeau d'emprunt | Recette, puis réécrit |
| [home/index.html.twig](../templates/home/index.html.twig) | L'accueil | `make:controller`, puis réécrit |
| [registration/register.html.twig](../templates/registration/register.html.twig) | L'inscription | `make:registration-form`, puis réécrit |
| [security/login.html.twig](../templates/security/login.html.twig) | La connexion et la confirmation | `make:security:form-login`, puis réécrit |
| [profile/show.html.twig](../templates/profile/show.html.twig) | Le profil | `make:controller`, puis réécrit |
| [profile/edit.html.twig](../templates/profile/edit.html.twig), [profile/email.html.twig](../templates/profile/email.html.twig), [profile/password.html.twig](../templates/profile/password.html.twig) | Les trois formulaires du profil | Écrit |
| [admin/members.html.twig](../templates/admin/members.html.twig), [admin/member.html.twig](../templates/admin/member.html.twig), [admin/role.html.twig](../templates/admin/role.html.twig) | La liste, la fiche et le changement de rôle | Écrit |
| [form/theme.html.twig](../templates/form/theme.html.twig) | Le thème des formulaires | Repris de Debutant-Nv5 |
| [bundles/TwigBundle/Exception/error404.html.twig](../templates/bundles/TwigBundle/Exception/error404.html.twig) | La page 404 | Écrit |
| [bundles/TwigBundle/Exception/error.html.twig](../templates/bundles/TwigBundle/Exception/error.html.twig) | Les autres erreurs, dont la 403 | Écrit |

## `tests/`

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Le démarrage des tests (recette) |
| [TrustedHostsTest.php](../tests/TrustedHostsTest.php) | Un hôte inconnu est refusé, les deux noms locaux sont acceptés |
| [object-manager.php](../tests/object-manager.php) | Ce que PHPStan lance pour connaître les types de Doctrine |
| [MemberTrait.php](../tests/MemberTrait.php) | La création de membres et la connexion par le vrai formulaire |
| [InvisibleSpaces.php](../tests/InvisibleSpaces.php) | La liste calculée des espaces Unicode |
| [verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Les contrôles du site en marche. PHPUnit ne le lance pas |
| [verifier-couverture.php](../tests/verifier-couverture.php) | Le seuil de couverture. PHPUnit ne le lance pas |
| [KernelTest.php](../tests/KernelTest.php) | Les dates relues en UTC |
| [Config/DatabaseConfigTest.php](../tests/Config/DatabaseConfigTest.php) | Le garde-fou : PostgreSQL, et la base `app_test` |
| [Entity/MemberTest.php](../tests/Entity/MemberTest.php) | L'adresse normalisée, et ce que la session garde du membre |
| [Repository/MemberRepositoryTest.php](../tests/Repository/MemberRepositoryTest.php) | La recherche d'un compte et la liste |
| [Command/ChangeRoleCommandTest.php](../tests/Command/ChangeRoleCommandTest.php) | La commande `app:member:role` |
| [DataFixtures/AppFixturesTest.php](../tests/DataFixtures/AppFixturesTest.php) | Les comptes de démonstration |
| [Form/PlainTextTransformerTest.php](../tests/Form/PlainTextTransformerTest.php) et [Form/ThemeTest.php](../tests/Form/ThemeTest.php) | Les caractères refusés, et l'affichage des erreurs |
| [Security/RoleTest.php](../tests/Security/RoleTest.php) et [Security/MemberVoterTest.php](../tests/Security/MemberVoterTest.php) | La hiérarchie des rôles, et les raisons de refus du voter |
| [Controller/HomeTest.php](../tests/Controller/HomeTest.php) | L'accueil |
| [Controller/RegistrationTest.php](../tests/Controller/RegistrationTest.php) | L'inscription |
| [Controller/LoginTest.php](../tests/Controller/LoginTest.php) | La connexion, la limite de tentatives et la déconnexion |
| [Controller/SessionTest.php](../tests/Controller/SessionTest.php) | Ce qui garde ou ferme une session |
| [Controller/ProfileTest.php](../tests/Controller/ProfileTest.php) | Les changements de nom, d'adresse et de mot de passe |
| [Controller/SudoTest.php](../tests/Controller/SudoTest.php) | La confirmation du mot de passe après cinq minutes |
| [Controller/ErrorPageTest.php](../tests/Controller/ErrorPageTest.php) | Les pages d'erreur |
| [Controller/PageProtectionTest.php](../tests/Controller/PageProtectionTest.php) | Aucune page oubliée sans protection |
| [Controller/Admin/AccessMatrixTest.php](../tests/Controller/Admin/AccessMatrixTest.php) | Le tableau des droits, case par case |
| [Controller/Admin/MemberAdminTest.php](../tests/Controller/Admin/MemberAdminTest.php) | La liste, la fiche, le statut et le rôle |
| [Controller/Admin/ImpersonationTest.php](../tests/Controller/Admin/ImpersonationTest.php) | L'emprunt d'identité |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | La cohérence de cette documentation avec le code |

## Dossiers générés

Ces dossiers n'existent pas sur GitHub : ils sont recréés sur chaque machine et ignorés par Git.

| Dossier ou fichier | Contenu | Recréé par |
|---|---|---|
| `vendor/` | Le code des dépendances | `composer install` |
| `var/cache/` | La configuration compilée, par environnement | Symfony |
| `var/share/` | Les compteurs de la limite de tentatives | Symfony, à la première tentative de connexion |
| `var/coverage/` | Le rapport de couverture | `bin/phpunit --coverage-clover` |
| `.phpunit.cache/` et `.php-cs-fixer.cache` | Les caches de ces deux outils | Les outils |

Les données de PostgreSQL vivent dans le volume Docker `database_data`, voir [docker.md](docker.md).
