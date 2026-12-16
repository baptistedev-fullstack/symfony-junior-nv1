# CI/CD

## L'essentiel

L'**intégration continue**, ou CI, vérifie automatiquement chaque changement sur une machine propre. Elle attrape ce qui marche « seulement chez moi ». Le **déploiement continu**, ou CD, publie ensuite le résultat : ce niveau n'en a pas.

**GitHub Actions** exécute un **workflow** décrit dans [.github/workflows/ci.yml](../.github/workflows/ci.yml). Il contient deux **jobs**, des groupes d'étapes qui tournent en parallèle, chacun sur sa machine : `quality` et `docker`.

Le déclenchement, les droits du jeton, l'épinglage des actions par leur empreinte et `persist-credentials: false` n'ont pas changé. Ils sont expliqués dans [le document du niveau précédent](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/ci-cd.md).

## Ce qui a changé depuis Debutant-Nv5

| Job | Changement | Pourquoi |
|---|---|---|
| `quality` | Un service PostgreSQL | Les tests tournent sur la même base que le site |
| `quality` | PHP-CS-Fixer et PHPStan | Deux contrôles du code sans l'exécuter |
| `quality` | `doctrine:schema:validate` sans `--skip-sync` | La base existe : on peut comparer l'entité à la vraie table |
| `quality` | Les tests mesurent la couverture, avec un seuil | Voir si une partie du code n'est jamais exécutée |
| `docker` | La base `app_test` est créée dans le conteneur | Les tests en ont besoin |
| `docker` | Le script de contrôle suit une connexion | C'est le sujet de ce niveau |

## Le job `quality`

Il vérifie le code directement sur un runner, la machine temporaire prêtée par GitHub.

### Le service PostgreSQL

```yaml
    services:
      postgres:
        image: postgres:16-alpine
        env:
          POSTGRES_DB: app
          POSTGRES_USER: app
          POSTGRES_PASSWORD: '!ChangeMe!'
        ports:
          - 5432:5432
```

Un **service** est un conteneur que GitHub démarre avant la première étape et supprime à la fin. Les options qui suivent dans le fichier lancent `pg_isready` toutes les cinq secondes : les étapes ne commencent que lorsque la base répond.

```yaml
      DATABASE_URL: 'postgresql://app:!ChangeMe!@127.0.0.1:5432/app?serverVersion=16&charset=utf8'
```

Le port est `5432`, celui que [.env](../.env) évite. Ici, il n'y a pas de danger : la machine est neuve, et aucune autre base n'y tourne. Cette vraie variable d'environnement passe avant les fichiers `.env`.

### Les étapes

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Installer PHP | PHP 8.5, `intl`, `pdo_pgsql`, Composer et `pcov` | Version ou extension indisponible |
| Repérer, puis restaurer le cache Composer | Réutilise les paquets déjà téléchargés | Composer n'est pas utilisable |
| Valider composer.json | `composer validate --strict` | Fichier invalide, ou `composer.lock` pas à jour |
| Installer les dépendances | `composer install` | Paquet introuvable |
| Linter la configuration YAML | `lint:yaml config` | Erreur de syntaxe dans `config/` |
| Linter les templates Twig | `lint:twig templates` | Erreur de syntaxe dans un template |
| Linter le conteneur | `lint:container` | Une valeur injectée n'a pas le bon type |
| Vérifier le style du code | PHP-CS-Fixer, sans rien modifier | Un fichier est mal mis en forme |
| Chauffer le cache | `cache:warmup` | La configuration est invalide |
| Analyser le code avec PHPStan | PHPStan au niveau 8 | Une erreur de type, sans lancer le code |
| Créer la base de test | `doctrine:database:create --env=test` | PostgreSQL ne répond pas |
| Appliquer les migrations | `doctrine:migrations:migrate --env=test` | SQL refusé par PostgreSQL |
| Valider le schéma contre PostgreSQL | `doctrine:schema:validate --env=test` | L'entité a changé sans migration |
| Lancer les tests avec la couverture | PHPUnit, avec `pcov` | Un test échoue |
| Vérifier le seuil de couverture | [tests/verifier-couverture.php](../tests/verifier-couverture.php) | Moins de 90 % des lignes de `src/` sont exécutées |
| Auditer les dépendances | `composer audit` | Une faille connue touche un paquet |

Deux ordres comptent. « Chauffer le cache » vient avant PHPStan, qui lit le conteneur compilé. Et les contrôles rapides viennent avant les tests : une virgule oubliée se voit en quelques secondes.

### Le seuil de couverture

PHPUnit 13 sait mesurer la couverture, mais pas échouer quand elle est trop basse. Il écrit donc un rapport en XML, et un petit script le lit :

```bash
php bin/phpunit --coverage-clover var/coverage/clover.xml
php tests/verifier-couverture.php var/coverage/clover.xml 90
```

```text
OK : 346 lignes couvertes sur 356, soit 97.19 % (seuil : 90 %)
```

Le total peut varier d'une ligne, selon que le cache de test existe déjà ou non.

Le script échoue sous le seuil, mais aussi quand le rapport manque, est illisible ou ne contient aucune ligne de `src/`. Une mesure vide ne doit pas passer pour une bonne mesure. Ce que ce nombre prouve est expliqué dans [la fiche 9](formations/09-analyse-statique-et-couverture.md#la-couverture).

## Le job `docker`

Il vérifie que le site marche dans les conteneurs décrits par [Dockerfile](../Dockerfile) et [compose.yaml](../compose.yaml).

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Démarrer les conteneurs | Construit l'image, attend que les deux services soient prêts | Erreur dans le `Dockerfile`, ou base qui ne démarre pas |
| Appliquer les migrations | Crée la table dans la base `app` | SQL refusé |
| Vérifier le schéma contre PostgreSQL | `doctrine:schema:validate`, puis `doctrine:migrations:up-to-date` | Une migration manque |
| Charger les fixtures dans PostgreSQL | **Vide la base**, puis crée les comptes de démonstration | Une donnée refusée |
| Vérifier le site contre PostgreSQL | [tests/verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Un contrôle du site ne donne pas la réponse attendue |
| Préparer la base de test dans le conteneur | Crée `app_test` et sa table | La base ne répond pas |
| Lancer les tests dans le conteneur | Les mêmes tests, dans l'image | Différence entre l'image et le runner |
| Vérifier que les tests n'ont pas touché la base de l'application | Compte 25 membres dans `app` | Les tests ont écrit au mauvais endroit |
| Afficher les journaux en cas d'échec | Seulement si une étape a échoué | Sans effet sur le code |
| Arrêter les conteneurs | Toujours, avec les volumes | Sans effet sur le code |

### Le contrôle du site

```bash
bash tests/verifier-postgresql.sh http://localhost:8080
```

Ce script parle au site avec `curl`, comme un vrai client. Il suit l'histoire d'une connexion :

| Partie | Ce qui est exigé |
|---|---|
| Visiteur | L'accueil répond. `/profil` et `/admin/membres` renvoient vers `/connexion`. Une page inconnue donne 404 |
| Connexion d'un membre | Redirection vers `/profil`, et un cookie de session `HttpOnly` et `SameSite=Lax` |
| Droits | `/admin/membres` donne 403 à un membre, et s'ouvre pour un administrateur |
| Refus | Un mauvais mot de passe affiche « Identifiants invalides. ». Un identifiant illisible ne donne pas une erreur 500 |

Il s'arrête au premier écart, avec la valeur attendue et la valeur reçue. Il ne modifie aucune donnée. Mais chaque passage compte **deux échecs de connexion** : après une douzaine de passages en quinze minutes, la limite par adresse IP refuse aussi les bons mots de passe. Le message d'erreur le rappelle.

**Ce qu'il ne prouve pas** : que tous les droits sont justes. Il en vérifie trois. Le tableau complet est vérifié par [AccessMatrixTest](../tests/Controller/Admin/AccessMatrixTest.php), voir [la fiche 5](formations/05-roles-et-voters.md#le-test-qui-garde-le-tableau).

## Lire un échec

1. Sur GitHub, ouvrez l'onglet **Actions**, ou le lien **Details** de la pull request.
2. Ouvrez le job en rouge, puis l'étape en rouge : c'est la première qui a échoué.
3. Lisez la fin de son journal, puis remontez jusqu'à la première erreur.
4. Reproduisez la commande sur votre machine.

| Étape en échec | Commande à relancer en local |
|---|---|
| Valider composer.json | `composer validate --strict` |
| Linter la configuration YAML, les templates, le conteneur | `php bin/console lint:yaml config`, `php bin/console lint:twig templates`, `php bin/console lint:container` |
| Vérifier le style du code | `vendor/bin/php-cs-fixer check --diff`, puis `vendor/bin/php-cs-fixer fix` pour corriger |
| Analyser le code avec PHPStan | `php bin/console cache:warmup`, puis `vendor/bin/phpstan analyse` |
| Valider le schéma contre PostgreSQL | `symfony console doctrine:schema:validate --env=test` |
| Lancer les tests | `symfony php bin/phpunit`, ou `docker compose exec app php bin/phpunit` |
| Vérifier le seuil de couverture | Les deux commandes du [seuil](#le-seuil-de-couverture), dans le conteneur : `docker compose exec app` devant chacune |
| Auditer les dépendances | `composer audit` |
| Vérifier le site contre PostgreSQL | `bash tests/verifier-postgresql.sh http://localhost:8080` |

Les commandes `lint:*` et `cache:warmup` s'écrivent ici sans `symfony` : elles ne se connectent pas à la base.

## Ce qui viendra plus tard

Ce niveau vérifie le code, sans rien publier. La publication d'une image arrive au palier Junior++.
