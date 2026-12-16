# 9. Analyse statique et couverture

## Ce que c'est

Trois outils regardent le code, chacun à sa manière :

| Outil | Question | Lance-t-il le code ? |
|---|---|---|
| **PHPStan** | Ce code peut-il se tromper de type ? | Non |
| **PHP-CS-Fixer** | Est-il mis en forme comme le reste ? | Non |
| **pcov**, avec PHPUnit | Quelles lignes les tests ont-ils exécutées ? | Oui, par les tests |

On parle d'**analyse statique** quand un outil lit le code sans l'exécuter.

## Pourquoi ça existe

Un test ne vérifie que les cas auxquels on a pensé. PHPStan lit tout le code, même les lignes qu'aucun test n'atteint. PHP-CS-Fixer évite les discussions sur la place d'une accolade : l'outil décide, et les relectures parlent du fond. La couverture montre ce que les tests n'ont jamais touché.

Aucun des trois ne dit que le programme fait ce qu'il faut. C'est le rôle des tests, et de la personne qui relit.

## Où le voir dans ce projet

- [phpstan.dist.neon](../../phpstan.dist.neon) : le niveau et les dossiers.
- [tests/object-manager.php](../../tests/object-manager.php) : ce que PHPStan demande à Doctrine.
- [.php-cs-fixer.dist.php](../../.php-cs-fixer.dist.php) : les règles de mise en forme.
- [src/Entity/Member.php](../../src/Entity/Member.php) : `@return non-empty-string`, une indication pour PHPStan.
- [tests/verifier-couverture.php](../../tests/verifier-couverture.php) : le seuil.
- [.github/workflows/ci.yml](../../.github/workflows/ci.yml) : les trois, à chaque changement.

## Comment lire ce code

### PHPStan

```neon
parameters:
    level: 8
    paths:
        - src
```

Le **niveau** va de 0 à 10. Chacun ajoute des vérifications au précédent : au niveau 0, les classes et méthodes inconnues ; au niveau 8, l'appel d'une méthode sur une valeur qui peut être `null`. Les niveaux 9 et 10 surveillent surtout les valeurs dont PHP ne connaît pas le type, notées `mixed`. Le code de ce projet les passe aussi, mais la CI demande 8 : c'est déjà exigeant, et les messages des deux derniers sont plus durs à comprendre quand on débute. Dans un vieux projet, on commence bas et on monte peu à peu.

Voici un exemple. Dans [Role.php](../../src/Security/Role.php), `label()` doit rendre un texte. Remplacez `'Responsable'` par `3` :

```text
Method App\Security\Role::label() should return string but returns int|string.
```

PHP, lui, ne dirait rien : il convertirait `3` en texte, et la page afficherait « 3 » à la place de « Responsable ».

Deux extensions lui apprennent ce que PHP seul ne dit pas. `phpstan-symfony` lit le conteneur compilé, rangé dans le cache de développement. Lancez donc `php bin/console cache:warmup` juste avant PHPStan. Sinon, il doit refaire ce cache lui-même. Selon votre machine, il peut alors manquer de mémoire et s'arrêter avec « PHPStan process crashed because it reached configured PHP memory limit ». Si cela arrive, lancez `cache:warmup`, puis recommencez. `phpstan-doctrine` connaît les entités, et sait que `findOneBy()` rend un `Member` ou `null`.

Les commentaires `@return` et `@param` précisent un type que PHP ne sait pas écrire, comme `list<Member>`, une liste de membres. PHPStan les vérifie ; PHP les ignore.

### PHP-CS-Fixer

```php
    ->setRules([
        '@Symfony' => true,
    ])
```

`@Symfony` est le style officiel de Symfony : environ cent cinquante petites règles déjà choisies. `check` montre les écarts sans rien changer, `fix` les corrige.

```bash
vendor/bin/php-cs-fixer check --diff
vendor/bin/php-cs-fixer fix
```

Il ne change que la forme : espaces, ordre des `use`, virgules. Il ne trouve pas d'erreur de logique.

### La couverture

**Couvrir** une ligne, c'est l'exécuter au moins une fois pendant les tests. L'extension `pcov` note les lignes exécutées, PHPUnit écrit un rapport, et un script compare le total au seuil :

```bash
docker compose exec app php bin/phpunit --coverage-clover var/coverage/clover.xml
docker compose exec app php tests/verifier-couverture.php var/coverage/clover.xml 90
```

```text
OK : 346 lignes couvertes sur 356, soit 97.19 % (seuil : 90 %)
```

Pour voir le détail par fichier, demandez un rapport en texte :

```bash
docker compose exec app php bin/phpunit --coverage-text
```

Le total peut varier d'une ligne, 346 ou 347 : une méthode du `Kernel` ne s'exécute que si le cache de test est à refaire.

Sur votre machine, sans `pcov` ni autre outil de mesure, PHPUnit refuse de lancer les tests avec ces options : « No code coverage driver available ».

### Ce que la couverture prouve, et ce qu'elle ne prouve pas

Une ligne **non couverte** est une information sûre : aucun test ne l'a exécutée. Ici, une dizaine de lignes sont dans ce cas. Par exemple, l'exception de `logout()`, dans [SecurityController](../../src/Controller/SecurityController.php) : le pare-feu répond avant, elle n'est jamais levée.

Une ligne **couverte** dit seulement qu'elle a été exécutée. Pas que son résultat est juste. Un test sans aucune assertion couvre autant de lignes qu'un bon test.

Elle ne voit pas non plus **ce qui manque**. Essayé sur ce projet : dans [Admin/MemberController.php](../../src/Controller/Admin/MemberController.php), retirez cette ligne au-dessus de `role()` :

```php
    #[IsGranted(new Expression(SensitiveAction::NOT_IMPERSONATING), message: SensitiveAction::REFUSAL)]
```

Les 296 tests des contrôleurs passent toujours, et la couverture ne bouge pas. Dans ce cas précis, ce n'est pas grave : le voter refuse déjà, et l'attribut est une sécurité de plus, comme le dit le commentaire du code. Mais aucun outil de cette fiche ne signale une protection oubliée. C'est pour cela que [PageProtectionTest](../../tests/Controller/PageProtectionTest.php) et [AccessMatrixTest](../../tests/Controller/Admin/AccessMatrixTest.php) partent de la **liste des règles**, et non du code.

Le seuil est à 90 %, pas à 100. Viser 100 % pousse à écrire des tests inutiles pour des lignes sans risque. 90 % sert d'alarme : si le nombre chute, une partie du code est arrivée sans tests.

## À essayer

1. Faites l'essai du `3` dans `Role.php`, puis lancez `php bin/console cache:warmup` et `vendor/bin/phpstan analyse`. Remettez `'Responsable'`.
2. Décalez une ligne de code de deux espaces, puis lancez `vendor/bin/php-cs-fixer check --diff` et `vendor/bin/php-cs-fixer fix`. `git diff` ne montre plus rien.
3. Demandez à PHPStan son niveau le plus strict : `vendor/bin/phpstan analyse --level=10`. La réponse est `[OK] No errors`.
4. Lancez le script de couverture avec un seuil de 100 : il échoue, et le dit.

## Commandes officielles utilisées

```bash
php bin/console cache:warmup
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer check
symfony php bin/phpunit
```

`cache:warmup`, PHPStan et PHP-CS-Fixer n'écrivent rien en base : ils marchent aussi sans `symfony` devant.

Documentation officielle : [les niveaux de PHPStan](https://phpstan.org/user-guide/rule-levels), [les règles `@Symfony`](https://cs.symfony.com/doc/ruleSets/Symfony.html) et [la couverture dans PHPUnit](https://docs.phpunit.de/en/13.5/code-coverage.html).

## À retenir

- PHPStan lit tout le code et trouve les erreurs de type, sans rien lancer.
- PHP-CS-Fixer décide de la forme, pour que les relectures parlent du fond.
- Une ligne non couverte n'est pas testée. Une ligne couverte n'est pas forcément bien testée.
- Aucun de ces outils ne voit une règle oubliée : il faut un test qui parte des règles.
