# 8. Les tests sur PostgreSQL

## Ce que c'est

Jusqu'au niveau précédent, les tests utilisaient SQLite, une base rangée dans un simple fichier. Le site, lui, tournait sur PostgreSQL. Ici, **les tests et le site utilisent la même base**, PostgreSQL 16, chacun avec la sienne : `app` pour le site, `app_test` pour les tests.

## Pourquoi ça existe

SQLite a un grand avantage : rien à démarrer. Mais un test qui passe sur SQLite prouve que le code marche **sur SQLite**.

### L'exemple de la table `user`

`user` est un mot réservé de PostgreSQL. La même instruction donne deux résultats :

| Base | `CREATE TABLE user (id INT)` |
|---|---|
| SQLite | Acceptée |
| PostgreSQL | `ERROR:  syntax error at or near "user"` |

Avec des tests sur SQLite, l'erreur ne se verrait qu'au moment de créer la table du site. Ici, la table s'appelle `member`, et le problème ne se pose pas. D'autres différences sont plus discrètes : SQLite accepte un texte plus long que sa colonne, PostgreSQL le refuse.

Le prix à payer : il faut une base en marche pour lancer les tests, et la remettre à zéro entre deux tests.

## Où le voir dans ce projet

- [config/packages/doctrine.yaml](../../config/packages/doctrine.yaml) : le suffixe `_test`.
- [phpunit.dist.xml](../../phpunit.dist.xml) : l'extension qui annule les écritures.
- [tests/MemberTrait.php](../../tests/MemberTrait.php) : la création de membres et la connexion.
- [tests/Config/DatabaseConfigTest.php](../../tests/Config/DatabaseConfigTest.php) : le garde-fou contre une mauvaise base.
- [tests/Controller/SudoTest.php](../../tests/Controller/SudoTest.php) : l'horloge avancée.
- [.github/workflows/ci.yml](../../.github/workflows/ci.yml) : la même base dans la CI.

## Comment lire ce code

### Deux bases, une configuration

`phpunit.dist.xml` fixe `APP_ENV` à `test`. Dans cet environnement, Doctrine ajoute `_test` au nom de la base. L'adresse du serveur est la même, et les comptes du site ne risquent rien. Le détail est dans [base-de-donnees.md](../base-de-donnees.md#deux-bases-dans-le-même-postgresql).

La base et sa table sont créées une seule fois, par les mêmes migrations que le site. Les migrations sont donc testées aussi.

### Une transaction annulée après chaque test

Un test crée Léa. Si elle restait en base, le test suivant, qui crée Léa aussi, échouerait : l'adresse est unique. Il faut repartir d'une table vide à chaque fois.

Au niveau 3, un trait recréait toute la base. C'était simple, mais lent. Ici, un paquet, [DAMADoctrineTestBundle](https://github.com/dmaicher/doctrine-test-bundle), utilise une **transaction** : un groupe d'écritures que la base peut valider ou annuler d'un bloc.

1. Avant le test, une transaction s'ouvre.
2. Le test écrit et lit normalement.
3. Après le test, la transaction est **annulée**. Pour PostgreSQL, rien ne s'est passé.

Une ligne dans [phpunit.dist.xml](../../phpunit.dist.xml) suffit :

```xml
        <bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension" />
```

Vous pouvez donc lancer la suite entière, puis compter les membres d'`app_test` : zéro.

Une exception : les numéros d'`id` ne reviennent pas en arrière. Un test ne doit jamais écrire `/admin/membres/1` ; il prend l'`id` du membre qu'il vient de créer.

### Passer par le vrai formulaire

`MemberTrait` fournit `createMember()`, qui enregistre un membre, et `logIn()`, qui ouvre `/connexion`, remplit le formulaire et l'envoie. [La fiche 6](06-mode-sudo.md#pourquoi-loginuser-ne-suffit-pas-dans-les-tests) explique pourquoi le raccourci `loginUser()` ne convient pas.

Hacher un mot de passe prend un tiers de seconde, et les tests en hachent des centaines. `security.yaml` baisse donc le coût au minimum, pour l'environnement `test` seulement.

### Avancer l'horloge

Comment tester un délai de cinq minutes ? Avec une horloge simulée. Le composant Clock de Symfony fournit l'heure aux autres, et `ClockSensitiveTrait` permet de la changer :

```php
        static::mockTime('+300 seconds');
```

La page s'ouvre encore. Une seconde de plus, et elle demande le mot de passe. Le test vérifie donc la limite à la seconde près, sans attendre.

Cela ne marche que pour le code qui demande l'heure à ce composant. Un code qui appelle directement `time()` ou `microtime()` de PHP voit toujours la vraie heure.

### Le compteur qui n'obéit à personne

La limite de tentatives est justement dans ce cas. Le composant RateLimiter lit l'heure réelle : avancer l'horloge de quinze minutes ne débloque pas un compte. Il n'existe donc pas, dans ce projet, de test qui attend la fin du blocage.

De plus, ses compteurs sont dans un cache sur disque, et non dans PostgreSQL : la transaction annulée ne les efface pas. Cinq échecs dans un test bloqueraient le suivant. D'où cette méthode, appelée avant les tests qui se connectent :

```php
    private function clearLoginAttempts(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
```

**À retenir pour vos projets** : la transaction ne remet à zéro que la base. Les fichiers, les caches et les emails envoyés sont à nettoyer vous-même.

### Le garde-fou

[DatabaseConfigTest](../../tests/Config/DatabaseConfigTest.php) vérifie que les tests parlent bien à PostgreSQL, dans la base `app_test`. Si quelqu'un changeait la configuration par erreur, ce test le dirait.

## À essayer

1. Lancez la suite, puis comptez les membres de la base de test :

   ```bash
   docker compose exec app php bin/phpunit
   docker compose exec app php bin/console dbal:run-sql --env=test "SELECT count(*) FROM member"
   ```

   Le compte est 0. Si `app_test` n'existe pas encore, voir [le README](../../README.md#démarrage-avec-docker).

2. Essayez la table interdite :

   ```bash
   docker compose exec database psql -U app -d app_test -c 'CREATE TABLE user (id INT)'
   ```

   PostgreSQL la refuse, avec l'erreur montrée au début de cette fiche.

3. Retirez la ligne `<bootstrap class="DAMA…` de `phpunit.dist.xml`, et lancez deux fois `docker compose exec app php bin/phpunit tests/Repository`. Les tests échouent avec `duplicate key value violates unique constraint "uniq_identifier_email"` : les membres des tests précédents sont restés.

   Remettez la ligne, puis recréez une base de test vide :

   ```bash
   docker compose exec app php bin/console doctrine:database:drop --env=test --force
   docker compose exec app php bin/console doctrine:database:create --env=test
   docker compose exec app php bin/console doctrine:migrations:migrate --env=test
   ```

   Vérifiez bien `--env=test` dans la première : sans lui, elle viserait la base du site.

## Commandes officielles utilisées

```bash
symfony console doctrine:database:create --env=test --if-not-exists
symfony console doctrine:migrations:migrate --env=test
symfony php bin/phpunit
symfony php bin/phpunit tests/Controller/SudoTest.php
```

Sur votre machine, écrivez toujours `symfony` devant, et jamais `php bin/phpunit` seul : voir [docker.md](../docker.md#le-port-65432-de-env). `--if-not-exists` évite une erreur si la base existe déjà.

Documentation officielle : [tester avec une base de données](https://symfony.com/doc/8.2/testing/database.html) et [le composant Clock](https://symfony.com/doc/8.2/components/clock.html).

## À retenir

- Tester sur une autre base que celle du site laisse passer des erreurs.
- Une transaction annulée rend chaque test indépendant, sans recréer la table.
- Les `id` ne repartent pas de 1 : ne les écrivez jamais en dur.
- L'horloge simulée n'agit que sur le code qui utilise le composant Clock.
- Ce qui n'est pas en base, comme les compteurs de tentatives, se nettoie à la main.
