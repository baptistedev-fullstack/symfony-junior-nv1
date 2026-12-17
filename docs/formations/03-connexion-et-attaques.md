# 3. La connexion et ses attaques

## Ce que c'est

La page de connexion est la porte du site. C'est donc elle qu'on attaque en premier. Cette fiche présente cinq attaques simples, et ce que le projet fait contre chacune :

| Attaque | Réponse du projet |
|---|---|
| Chercher quelles adresses ont un compte | Le même message pour les deux erreurs |
| Essayer beaucoup de mots de passe | Une limite de tentatives |
| Envoyer le formulaire depuis un autre site (**CSRF**) | Un jeton dans le formulaire |
| Faire utiliser une session connue d'avance (**fixation de session**) | Un nouveau numéro de session à la connexion |
| Déconnecter quelqu'un avec un lien | Une déconnexion par `POST`, avec un jeton |

## Pourquoi ça existe

Un site en ligne reçoit des essais automatiques dès ses premiers jours. Un programme peut envoyer des milliers de mots de passe par heure, sans se fatiguer. La plupart de ces protections existent déjà dans Symfony : il faut les activer, puis vérifier qu'elles marchent vraiment. L'histoire racontée plus bas montre que la seconde partie compte autant que la première.

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : `login_throttling`, `enable_csrf` et `logout`.
- [config/packages/csrf_protection.yaml](../../config/packages/csrf_protection.yaml) : les jetons CSRF.
- [src/Controller/SecurityController.php](../../src/Controller/SecurityController.php) : la déconnexion, en `POST` seulement.
- [src/Security/AccountChecker.php](../../src/Security/AccountChecker.php) : le moment où l'on refuse un compte désactivé.
- [src/Entity/Member.php](../../src/Entity/Member.php) : `normalizeEmail()`, au cœur de l'histoire.
- [tests/Controller/LoginTest.php](../../tests/Controller/LoginTest.php) et [tests/InvisibleSpaces.php](../../tests/InvisibleSpaces.php) : les tests qui la gardent.

## Comment lire ce code

### Le même message pour les deux erreurs

Une adresse inconnue et un mauvais mot de passe donnent la même réponse : « Identifiants invalides. » Avec « Cette adresse n'existe pas », n'importe qui pourrait tester une liste d'adresses et apprendre qui a un compte.

La durée parlerait aussi. Vérifier un mot de passe prend un tiers de seconde ; si le site répondait aussitôt pour une adresse inconnue, la différence se mesurerait. Symfony fait donc un calcul inutile dans ce cas. Mesuré sur le projet : 0,40 s dans les deux cas.

`AccountChecker` suit la même idée. Il a deux méthodes, appelées avant et après la vérification du mot de passe. Le projet n'utilise que la seconde :

```php
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof Member && !$user->isEnabled()) {
            throw new CustomUserMessageAccountStatusException('Ce compte est désactivé. Contactez un responsable.');
        }
    }
```

Seule une personne qui connaît le mot de passe lit ce message.

### La limite de tentatives

```yaml
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
```

Symfony tient alors deux compteurs d'échecs :

| Compteur | Limite en 15 minutes | Contre quoi |
|---|---|---|
| Par adresse email **et** adresse IP | 5 | Un programme qui essaie beaucoup de mots de passe sur un compte |
| Par adresse IP seule | 25, soit 5 × 5 | Un programme qui essaie un mot de passe sur beaucoup de comptes |

L'**adresse IP** est le numéro d'une machine sur le réseau. Au sixième essai, même avec le bon mot de passe, la page répond « Trop de tentatives de connexion échouées, veuillez réessayer dans 15 minutes. » Répondre autre chose au bon mot de passe dirait à l'attaquant qu'il l'a trouvé.

Une connexion réussie remet le premier compteur à zéro, mais pas le second. Sinon, un attaquant qui possède un compte n'aurait qu'à s'y connecter de temps en temps pour retrouver ses 25 essais.

Pourquoi ne pas compter par adresse email seule ? Parce que n'importe qui pourrait alors bloquer le compte de Camille, en se trompant cinq fois exprès. Ici, il ne bloque que sa propre adresse IP.

### Ce que la limite ne bloque pas

- **Un attaquant qui a beaucoup d'adresses IP.** Chacune a ses propres compteurs. La première défense reste un mot de passe difficile à deviner.
- **Le partage d'une adresse IP.** Toutes les personnes d'un même bureau ont souvent la même. Les 25 échecs sont pour tout le monde : une seule personne peut bloquer les autres. Dans Docker, le site voit tous les visiteurs avec la même adresse, voir [docker.md](../docker.md#tous-les-visiteurs-ont-la-même-adresse-ip).
- **L'inscription.** Ce formulaire répond « Un compte existe déjà avec cette adresse. » : il révèle ce que la connexion cache, et rien ne limite le nombre d'envois. L'éviter demande d'envoyer un email à l'adresse saisie, sujet de Junior-Nv3. C'est une limite connue du projet.

### L'histoire d'un contournement

Pendant l'écriture de ce projet, la limite était active et ses tests passaient. Elle pouvait pourtant être contournée.

**Ce qui se passait.** Unicode, la table de tous les caractères, contient des espaces peu connus. Le caractère `U+2028`, un séparateur de ligne, ne se voit pas. Écrivons-le devant une adresse :

| Saisie | Compteur de Symfony | Compte trouvé par le projet |
|---|---|---|
| `lea@example.com` | Compteur A | Léa |
| `U+2028` puis `lea@example.com` | Compteur **B** | Léa |

Symfony nettoie l'adresse avant de compter, mais il ne retire pas `U+2028`. C'était donc, pour lui, une autre adresse. Le projet, de son côté, nettoyait l'adresse avec `mb_trim()`, qui retire aussi ces espaces : il retrouvait Léa. Même compte, nouveau compteur, donc cinq nouveaux essais. Avec deux `U+2028`, cinq de plus, et ainsi de suite, jusqu'à la limite de 25 par adresse IP.

**La cause.** Deux parties du code n'avaient pas la même réponse à la question « ces deux adresses sont-elles la même ? ». Aucune des deux n'était fausse toute seule.

**La correction.** Le projet nettoie maintenant l'adresse comme le formulaire de Symfony, avec `trim()`, qui ne retire que les espaces ordinaires. S'il reste un espace invisible au bord, l'adresse est refusée :

```php
        $trimmed = trim($email);
        if ('' === $trimmed) {
            throw new \InvalidArgumentException('L\'adresse email est vide.');
        }
        if (mb_trim($trimmed) !== $trimmed) {
            throw new \InvalidArgumentException('L\'adresse email est entourée d\'espaces invisibles.');
        }
```

**Le test.** [InvisibleSpaces](../../tests/InvisibleSpaces.php) calcule la liste de tous ces caractères, au lieu d'en recopier quelques-uns. `testIdentifiersOfTheSameMemberShareTheSameCounter()` vérifie ensuite la vraie règle : si deux écritures ouvrent le même compte, elles partagent le même compteur.

**La leçon.** Une protection activée n'est pas une protection vérifiée. Et quand deux parties comparent la même valeur, elles doivent la nettoyer de la même façon.

### CSRF : un formulaire envoyé depuis ailleurs

**CSRF** veut dire _cross-site request forgery_, « fausse requête venue d'un autre site ». Une page piégée contient un formulaire caché qui vise notre site. Le navigateur de la victime l'envoie, parfois avec ses cookies.

Sur la connexion, l'attaque a une forme particulière : le pirate connecte la victime à **son** compte à lui, et espère qu'elle y écrira des informations.

`enable_csrf: true` exige un jeton dans le formulaire. Ce jeton est **sans état** : Symfony vérifie surtout que la requête vient de notre site, grâce à l'en-tête `Origin` ajouté par le navigateur. Le mécanisme est expliqué dans [la fiche 6 du niveau 3](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/06-validation-et-csrf.md#le-jeton-du-formulaire--sans-état). Une connexion envoyée depuis un autre site reçoit « Jeton CSRF invalide. »

### La fixation de session

Le navigateur présente un numéro de session, gardé dans un cookie. Imaginez qu'un pirate parvienne à faire utiliser à la victime un numéro qu'il connaît déjà. Elle se connecte, et ce numéro devient celui d'une session connectée : le pirate n'a plus qu'à le présenter lui aussi.

La parade est de **changer le numéro au moment de la connexion**. Symfony le fait seul : `debug:config security` montre `session_fixation_strategy: migrate`. Le numéro connu du pirate ne vaut plus rien.

Il existe un cas où Symfony garde le numéro. Le projet le traite lui-même, voir [la fiche 6](06-mode-sudo.md#une-session-neuve-après-la-confirmation).

### Se déconnecter par `POST`

```php
    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
```

Une page `GET` s'ouvre avec un simple lien, ou avec une image dont l'adresse est `/deconnexion`, posée sur n'importe quel site. En `POST` avec un jeton, seul notre bouton marche. Le template l'affiche avec `logout_button('Se déconnecter')`. Être déconnecté par surprise n'est pas grave, mais c'est la même règle partout : **une requête qui change quelque chose n'est pas un `GET`**.

## À essayer

Vos échecs de connexion comptent tous pour la même adresse IP. Pour remettre les compteurs à zéro :

```bash
docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
```

1. Sur <http://localhost:8080/connexion>, essayez `inconnu@example.com`, puis `camille-durand@example.com` avec un mauvais mot de passe. Le message est le même.
2. Videz les compteurs. Trompez-vous cinq fois avec `camille-durand@example.com`, puis donnez le bon mot de passe, `demo-symfony-2026` : il est refusé. Essayez `lina-blanc@example.com` : ce compte marche. Videz les compteurs.
3. Essayez `nathan-roux@example.com` avec le bon mot de passe, puis avec un mauvais. Seul le premier essai dit que le compte est désactivé.
4. Déconnectez-vous, puis ouvrez <http://localhost:8080/deconnexion> dans la barre d'adresse : la réponse est 405, « méthode non autorisée ».
5. Rejouez l'histoire. Dans [Member.php](../../src/Entity/Member.php), remplacez `trim($email)` par `mb_trim($email)`, puis lancez :

   ```bash
   docker compose exec app php bin/phpunit tests/Controller/LoginTest.php
   ```

   22 tests échouent. Remettez `trim($email)`.

## Commandes officielles utilisées

```bash
docker compose exec app php bin/console debug:config security
docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
```

La première affiche toute la configuration de la sécurité, valeurs par défaut comprises. La seconde vide les compteurs de tentatives.

Documentation officielle : [la limite de tentatives](https://symfony.com/doc/8.2/security.html#limiting-login-attempts), [la protection CSRF](https://symfony.com/doc/8.2/security/csrf.html) et [le composant RateLimiter](https://symfony.com/doc/8.2/rate_limiter.html).

## À retenir

- Un message d'erreur ne doit pas dire si l'adresse existe.
- La limite de tentatives ralentit un attaquant, elle ne remplace pas un bon mot de passe.
- Deux écritures qui ouvrent le même compte doivent partager le même compteur.
- Le numéro de session change à la connexion.
- Ce qui change quelque chose passe par `POST`, avec un jeton.
