# 2. Les mots de passe

## Ce que c'est

Le site doit vérifier un mot de passe **sans jamais le garder**. Il enregistre à la place une **empreinte**, aussi appelée _hash_ : un texte calculé à partir du mot de passe, dont on ne peut pas repartir pour le retrouver.

```text
demo-symfony-2026  ->  $2y$13$wWzJ6LHGcQZY7QoHQNp6kOm5nbcCBU5DqVenwuNEWrpP/nAq9dwaW
```

## Pourquoi ça existe

Une base de données peut être volée : une sauvegarde oubliée, une faille, un ordinateur perdu. Si elle contient les mots de passe, le voleur les a tous, et il les essaiera sur d'autres sites, car beaucoup de gens utilisent le même partout.

**Hacher n'est pas chiffrer.** Un texte chiffré se déchiffre avec une clé, et la clé peut être volée aussi. Une empreinte n'a pas de clé : personne ne peut la « déhacher », pas même vous. Il reste au voleur une seule méthode, essayer des mots de passe un par un. Tout le travail consiste à rendre ces essais lents.

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : `password_hashers`.
- [src/Controller/RegistrationController.php](../../src/Controller/RegistrationController.php) : le hachage à l'inscription.
- [src/Validator/StrongPassword.php](../../src/Validator/StrongPassword.php) : les règles d'un mot de passe choisi.
- [src/Form/ChosenPasswordType.php](../../src/Form/ChosenPasswordType.php) : le champ, saisi deux fois.
- [src/Form/Extension/PlainTextExtension.php](../../src/Form/Extension/PlainTextExtension.php) : pourquoi un mot de passe n'est pas nettoyé.
- [src/Repository/MemberRepository.php](../../src/Repository/MemberRepository.php) : `upgradePassword()`, le rehachage.
- [tests/Controller/LoginTest.php](../../tests/Controller/LoginTest.php) : `testPasswordIsUsedExactlyAsTyped()`.

## Comment lire ce code

### Lire une empreinte

| Morceau | Sens |
|---|---|
| `$2y$` | La méthode : bcrypt |
| `13$` | Le **coût** |
| Les 22 caractères suivants | Le **sel** |
| Le reste | L'empreinte elle-même |

**Le sel** est une valeur tirée au hasard pour chaque mot de passe. Deux personnes qui choisissent le même ont donc deux empreintes différentes : on ne peut pas voir qu'elles sont égales, ni préparer d'avance une table d'empreintes. Le sel n'est pas secret, il est rangé avec l'empreinte.

**Le coût** règle la lenteur. Ajouter 1 double le temps de calcul. Mesuré dans le conteneur du projet :

| Coût | Temps pour une empreinte |
|---|---|
| 4 | 1 ms |
| 10 | 48 ms |
| 13 | 366 ms |
| 15 | 1 458 ms |

Un tiers de seconde est invisible pour une personne qui se connecte. Pour un voleur qui veut essayer un milliard de mots de passe, c'est plus de onze ans de calcul avec une machine comme celle-là.

### Symfony choisit la méthode

```yaml
    password_hashers:
        Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface: 'auto'
```

`auto` laisse Symfony choisir une bonne méthode, et changer d'avis dans une version future. Le code ne nomme jamais bcrypt :

```php
            $member->changePassword($hasher->hashPassword($member, (string) $data->password));
```

`changePassword()` reçoit donc une empreinte, jamais le mot de passe. L'entité ne connaît à aucun moment le texte saisi.

Pour les tests, `security.yaml` baisse le coût au minimum, 4 : ils créent des centaines de comptes, et leurs mots de passe ne protègent rien.

### Le rehachage automatique

Un jour, le coût 13 sera trop faible. Comment refaire les empreintes, puisque personne ne connaît les mots de passe ? On attend que chacun se connecte : à cet instant, et à cet instant seulement, le site a le mot de passe sous la main.

Symfony le fait seul. Après une connexion réussie, si l'empreinte est trop faible pour le réglage actuel, il en calcule une nouvelle et appelle `upgradePassword()`, dans [MemberRepository](../../src/Repository/MemberRepository.php). La personne ne remarque rien.

### Longueur contre complexité

« Au moins une majuscule, un chiffre et un symbole » produit surtout des `Motdepasse1!`, que les outils d'attaque essaient en premier. Une phrase de plusieurs mots est plus longue, donc plus dure à deviner, et plus facile à retenir. Les [recommandations du NIST](https://pages.nist.gov/800-63-4/sp800-63b.html), l'institut américain des normes, demandent de ne plus imposer ces mélanges de caractères.

[StrongPassword](../../src/Validator/StrongPassword.php) vérifie donc quatre choses, dans cet ordre, et s'arrête à la première qui échoue :

```php
                new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                new Assert\Length(min: 12, minMessage: 'Le mot de passe doit contenir au moins 12 caractères.', charsetMessage: PlainTextTransformer::MESSAGE),
                // En octets, comme la limite du hachage : au-delà, celui-ci lève une exception.
                new Assert\Length(max: 4096, maxMessage: 'Le mot de passe est trop long.', countUnit: Assert\Length::COUNT_BYTES),
                new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop facile à deviner.'),
```

`PasswordStrength` estime la difficulté à partir de la longueur et de la variété des caractères. Ce que cela donne :

| Mot de passe | Réponse |
|---|---|
| `Azerty2026!` | Au moins 12 caractères |
| `Motdepasse1!` | Trop facile à deviner |
| `aaaaaaaaaaaaaa` | Trop facile à deviner |
| `trois tasses bleues` | Accepté |
| `clé 🔑 maison` | Accepté |

Cette estimation ne connaît pas les mots de passe déjà volés ailleurs. Symfony a une contrainte pour cela, [`NotCompromisedPassword`](https://symfony.com/doc/8.2/reference/constraints/NotCompromisedPassword.html), qui interroge un service en ligne. Elle n'est pas utilisée ici. Autre différence : le NIST demande 15 caractères quand le mot de passe est la seule protection du compte. Ce projet s'arrête à 12.

### Ne jamais modifier la saisie

Par défaut, un champ de formulaire Symfony retire les espaces au bord d'un texte. Pour un nom, c'est utile. Pour un mot de passe, c'est un piège : si une page nettoie la saisie et une autre non, la personne ne peut plus se connecter, et ne comprend pas pourquoi.

La règle du projet est simple : **les octets saisis sont ceux qu'on hache**, partout. Le champ `PasswordType` de Symfony ne retire déjà pas les espaces. Et notre extension, qui refuse les caractères bizarres dans tous les champs texte, saute ce champ-là :

```php
        // On remonte les parents : un type maison basé sur PasswordType est exclu aussi.
        for ($type = $builder->getType(); null !== $type; $type = $type->getParent()) {
            if ($type->getInnerType() instanceof PasswordType) {
                return;
            }
        }
```

Espaces au bord, accents et emojis comptent donc. Une limite reste : un même « é » peut être écrit de deux façons en mémoire, selon l'appareil. Les deux s'affichent pareil, mais donnent deux mots de passe différents. C'est rare.

## À essayer

1. Regardez les empreintes de deux comptes qui ont le même mot de passe :

   ```bash
   docker compose exec app php bin/console dbal:run-sql "SELECT email, password FROM member WHERE email LIKE 'admin%'"
   ```

   Elles sont différentes : c'est l'effet du sel.

2. Hachez deux fois le même mot de passe. La commande vous le demande :

   ```bash
   docker compose exec app php bin/console security:hash-password
   ```

3. Voyez le rehachage. Donnez à un compte une empreinte de coût 4, celle de `demo-symfony-2026` :

   ```bash
   docker compose exec app php -r 'echo password_hash("demo-symfony-2026", PASSWORD_BCRYPT, ["cost" => 4]), "\n";'
   docker compose exec database psql -U app -d app
   ```

   Dans `psql`, collez l'empreinte obtenue à la place de `EMPREINTE` :

   ```sql
   UPDATE member SET password = 'EMPREINTE' WHERE email = 'tom-faure@example.com';
   SELECT left(password, 7) FROM member WHERE email = 'tom-faure@example.com';
   ```

   La réponse est `$2y$04$`. Connectez-vous sur le site avec ce compte, puis relancez le `SELECT` : `$2y$13$`.

4. Sur <http://localhost:8080/inscription>, essayez les mots de passe du tableau plus haut.

## Commandes officielles utilisées

```bash
docker compose exec app php bin/console security:hash-password
```

Calcule une empreinte avec les réglages du projet. Elle affiche aussi `Self-salting hasher used` : la méthode crée elle-même le sel.

Documentation officielle : [le hachage des mots de passe](https://symfony.com/doc/8.2/security/passwords.html) et [la contrainte PasswordStrength](https://symfony.com/doc/8.2/reference/constraints/PasswordStrength.html).

## À retenir

- On garde une empreinte, jamais le mot de passe. Personne ne peut revenir en arrière.
- Le sel rend chaque empreinte unique ; le coût rend chaque essai lent.
- `auto` et `upgradePassword()` font évoluer les empreintes, connexion après connexion.
- La longueur protège mieux que les mélanges imposés.
- Un mot de passe ne se nettoie pas : ni espaces, ni accents, ni majuscules.
