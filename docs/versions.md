# Versions

Les versions de ce niveau. [tests/Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) compare ce document à [composer.lock](../composer.lock), [composer.json](../composer.json), au [Dockerfile](../Dockerfile) et à [compose.yaml](../compose.yaml) : le test échoue si une version ne correspond plus.

Pour lire une contrainte comme `8.2.*` ou `^3.8`, voir [la fiche sur Composer](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md).

## Socle

| Élément | Version | Rôle |
|---|---|---|
| PHP | 8.5.14 | Le langage. Version de l'image Docker. `composer.json` exige 8.5.12 au minimum |
| Symfony | `8.2.*` | Le framework. Tous les paquets Symfony sont limités à cette branche |
| FrankenPHP | 1.14.3 | Le serveur web et PHP, voir [docker.md](docker.md) |
| PostgreSQL | 16 | La base de données, image `postgres:16-alpine` lancée par [compose.yaml](../compose.yaml) |

La CI demande PHP `8.5` : elle reçoit la dernière version disponible de cette branche, qui doit rester au moins égale à 8.5.12.

Pour PostgreSQL, seul le numéro majeur est fixé : l'image `16-alpine` contenait la version 16.13 lors de l'écriture de ce document. Ce numéro apparaît à cinq endroits, qui doivent rester d'accord :

| Endroit | Valeur |
|---|---|
| [compose.yaml](../compose.yaml), service `database` | `postgres:${POSTGRES_VERSION:-16}-alpine` |
| [compose.yaml](../compose.yaml), service `app` | `serverVersion=${POSTGRES_VERSION:-16}` |
| [.env](../.env) | `serverVersion=16` |
| [ci.yml](../.github/workflows/ci.yml), service `postgres` | `postgres:16-alpine` |
| [ci.yml](../.github/workflows/ci.yml), variable `DATABASE_URL` | `serverVersion=16` |

[tests/Config/DatabaseConfigTest.php](../tests/Config/DatabaseConfigTest.php) compare `.env` à l'image de `compose.yaml`. Rien ne vérifie les deux lignes de la CI : en changeant de version, pensez-y.

Les paquets Symfony n'ont pas tous le même numéro de correctif. C'est normal : un composant sans changement ne reçoit pas de nouvelle version.

**Un paquet du système n'a pas de version figée : `linux-libc-dev`.** Il vient de l'image de base et contient des fichiers du noyau Linux, utiles à la compilation. Des failles y ont été corrigées après la construction de cette image. Le `Dockerfile` installe donc la version la plus récente, celle du jour de la construction. La ligne est à retirer quand une image de base plus récente contient la correction.

**Des failles connues restent dans l'image de PostgreSQL.** Relevé du 2 janvier 2027, avec Trivy : des failles graves y sont signalées, alors que c'est la version la plus récente de cette image. Pour PostgreSQL, presque toutes viennent de `gosu`, un petit outil qui ne sert qu'au démarrage. Il faut attendre que leurs auteurs publient une image corrigée, puis la mettre à jour ici.

## Paquets de production (`require`)

| Paquet | Version | Rôle |
|---|---|---|
| `doctrine/doctrine-bundle` | 3.4.2 | L'intégration de Doctrine dans Symfony |
| `doctrine/doctrine-migrations-bundle` | 4.0.1 | Les migrations |
| `doctrine/orm` | 3.8.0 | L'ORM : l'entité `Member`, son dépôt et l'`EntityManager` |
| `symfony/asset` | v8.2.3 | La fonction `asset()`, qui donne l'URL de la feuille de style et du script |
| `symfony/clock` | v8.2.3 | L'horloge, que les tests peuvent avancer, et le type `DatePoint` |
| `symfony/console` | v8.2.3 | Les commandes, dont `app:member:role` |
| `symfony/dotenv` | v8.2.3 | La lecture des fichiers `.env` |
| `symfony/expression-language` | v8.2.3 | Les petites expressions de `#[IsGranted]`, comme « pas pendant un emprunt » |
| `symfony/flex` | v2.12.0 | Le plugin Composer qui applique les recettes |
| `symfony/form` | v8.2.3 | Les formulaires |
| `symfony/framework-bundle` | v8.2.3 | Le cœur de Symfony |
| `symfony/rate-limiter` | v8.2.3 | Le compteur de la limite de tentatives |
| `symfony/runtime` | v8.2.1 | Le démarrage de l'application depuis `public/index.php` |
| `symfony/security-bundle` | v8.2.3 | La connexion, les sessions, les droits et l'emprunt d'identité |
| `symfony/translation` | v8.2.3 | Les messages de Symfony en français |
| `symfony/twig-bundle` | v8.2.3 | L'intégration de Twig |
| `symfony/validator` | v8.2.3 | Les contraintes des objets de saisie |
| `symfony/yaml` | v8.2.3 | La lecture des fichiers YAML |

## Paquets de développement (`require-dev`)

| Paquet | Version | Rôle |
|---|---|---|
| `dama/doctrine-test-bundle` | v8.8.0 | L'annulation des écritures en base après chaque test |
| `doctrine/doctrine-fixtures-bundle` | 4.3.1 | La commande `doctrine:fixtures:load`, qui **vide la base** avant de la remplir |
| `friendsofphp/php-cs-fixer` | v3.96.2 | La mise en forme du code |
| `phpstan/extension-installer` | 1.4.4 | Le chargement automatique des extensions de PHPStan |
| `phpstan/phpstan` | 2.4.1 | L'analyse du code sans l'exécuter |
| `phpstan/phpstan-doctrine` | 2.1.10 | Ce que PHPStan doit savoir de Doctrine |
| `phpstan/phpstan-symfony` | 2.1.3 | Ce que PHPStan doit savoir de Symfony |
| `phpunit/phpunit` | 13.5.7 | Le lancement des tests |
| `symfony/browser-kit` | v8.2.3 | Le navigateur simulé des tests |
| `symfony/css-selector` | v8.2.3 | Les sélecteurs CSS dans les assertions |
| `symfony/maker-bundle` | 1.68.0 | Les commandes `make:*` |
| `symfony/stopwatch` | v8.2.0 | Les durées affichées par le Profiler |
| `symfony/web-profiler-bundle` | v8.2.3 | La barre de debug et le Profiler |

`pcov`, qui mesure la couverture, n'est pas un paquet Composer : c'est une extension de PHP, installée dans l'image par le [Dockerfile](../Dockerfile) et dans la CI par `setup-php`.

## Comment le projet a été créé

```bash
symfony new Junior-Nv1 --version=8.2
cd Junior-Nv1
git branch -M main
composer config extra.symfony.docker true
composer config allow-plugins.phpstan/extension-installer true
composer require symfony/orm-pack symfony/security-bundle symfony/rate-limiter symfony/twig-bundle symfony/asset symfony/form symfony/validator symfony/translation symfony/expression-language symfony/clock
composer require --dev symfony/test-pack symfony/maker-bundle symfony/profiler-pack orm-fixtures dama/doctrine-test-bundle phpstan/phpstan phpstan/extension-installer phpstan/phpstan-symfony phpstan/phpstan-doctrine friendsofphp/php-cs-fixer
```

`git branch -M main` nomme la branche `main`, quel que soit le réglage de Git sur votre machine. `allow-plugins` autorise un paquet à exécuter du code pendant une installation : Composer le refuse par défaut, et l'extension de PHPStan en a besoin.

`symfony/orm-pack`, `symfony/test-pack` et `symfony/profiler-pack` sont des **packs** : Flex les remplace dans `composer.json` par les paquets qu'ils contiennent. `orm-fixtures` est un nom court pour `doctrine/doctrine-fixtures-bundle`.

```bash
composer show --direct
composer audit
```

La première commande liste les paquets directs et leur version. La seconde cherche des failles connues dans tous les paquets installés.

## Durée de vie

`php bin/console about` indique la fin de maintenance de Symfony 8.2, en juillet 2027 : ce n'est pas une version à support long. PostgreSQL 16 est maintenu [jusqu'en novembre 2028](https://www.postgresql.org/support/versioning/).
