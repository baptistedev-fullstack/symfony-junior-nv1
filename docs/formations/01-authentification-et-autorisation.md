# 1. Authentification et autorisation

## Ce que c'est

Deux mots proches, deux questions différentes :

| Mot | Question | Dans ce projet |
|---|---|---|
| **Authentification** | Qui êtes-vous ? | L'adresse et le mot de passe de la page `/connexion` |
| **Autorisation** | Qu'avez-vous le droit de faire ? | Un membre voit son profil, mais pas `/admin/membres` |

La première vient toujours avant la seconde. Pour savoir si Camille a le droit de voir une page, il faut d'abord savoir que c'est Camille.

## Pourquoi ça existe

HTTP n'a pas de mémoire : chaque requête arrive seule, sans lien avec la précédente. Sans rien de plus, il faudrait taper son mot de passe à chaque page. Le serveur a donc besoin d'un moyen de reconnaître la même personne d'une requête à l'autre.

Écrire ce mécanisme soi-même est risqué, car les erreurs ne se voient pas : le site marche, mais il est ouvert. Le composant Security de Symfony le fournit, et on le configure.

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : toute la configuration de la sécurité.
- [src/Entity/Member.php](../../src/Entity/Member.php) : le membre, que Symfony appelle l'utilisateur.
- [src/Repository/MemberRepository.php](../../src/Repository/MemberRepository.php) : la recherche d'un membre par son adresse.
- [src/Controller/SecurityController.php](../../src/Controller/SecurityController.php) : la page de connexion.
- [src/Controller/ProfileController.php](../../src/Controller/ProfileController.php) : des pages réservées aux membres.
- [tests/Controller/PageProtectionTest.php](../../tests/Controller/PageProtectionTest.php) : le test qui cherche les pages oubliées.

## Comment lire ce code

### Cinq mots à connaître

| Mot | Sens |
|---|---|
| **Pare-feu** (_firewall_) | La partie de Symfony qui regarde chaque requête avant votre contrôleur. Elle reconnaît la personne, et peut répondre à la place du contrôleur |
| **Authentificateur** (_authenticator_) | Une classe du pare-feu qui sait reconnaître quelqu'un d'une certaine façon. Il y en a deux ici : le formulaire de connexion et « se souvenir de moi » |
| **Fournisseur** (_provider_) | Ce qui retrouve un utilisateur, ici dans la table `member` |
| **Jeton** (_token_) | L'objet qui dit « cette requête vient de tel utilisateur, avec tels rôles » |
| **Session** | Un fichier gardé sur le serveur, qui contient le jeton entre deux requêtes. Le navigateur n'en reçoit que le numéro, dans un cookie |

Le mot « jeton » sert aussi pour la protection CSRF. Ce sont deux choses sans rapport.

### Le pare-feu

[security.yaml](../../config/packages/security.yaml) en déclare deux :

```yaml
        dev:
            # Ensure dev tools and static assets are always allowed
            pattern: ^/(_profiler(/|$)|(_wdt|assets|build)/)
            security: false
        main:
            lazy: true
            provider: app_user_provider
```

Symfony prend le premier dont l'adresse correspond. `dev` laisse passer les outils de développement. `main` n'a pas de `pattern` : il reçoit tout le reste, donc tout le site.

`lazy: true` veut dire « paresseux ». Symfony ne lit la session que si la page a besoin de savoir qui est là.

Un pare-feu ne ferme aucune page à lui seul. Un visiteur peut ouvrir l'accueil, qui passe pourtant par `main`. Ce sont les règles d'autorisation qui ferment.

### L'utilisateur et son fournisseur

`Member` implémente deux interfaces de Symfony. `UserInterface` demande un identifiant et des rôles. `PasswordAuthenticatedUserInterface` demande le mot de passe haché.

```php
    public function getRoles(): array
    {
        return [$this->role->value];
    }
```

Le fournisseur est configuré en trois lignes :

```yaml
        app_user_provider:
            entity:
                class: App\Entity\Member
```

Aucune option `property` n'indique la colonne à utiliser. Symfony appelle alors `loadUserByIdentifier()` dans [MemberRepository](../../src/Repository/MemberRepository.php). Cette méthode nettoie l'adresse avant de chercher : `Bob@Example.com` et `bob@example.com` sont la même personne.

### Le chemin d'une connexion

Quand le formulaire est envoyé, `POST /connexion` n'atteint jamais le contrôleur. Le pare-feu répond avant lui, dans cet ordre :

1. Trop d'essais récents ? Il s'arrête là.
2. Il vérifie le jeton CSRF du formulaire.
3. Il cherche le membre par son adresse.
4. Il vérifie le mot de passe.
5. Il prépare le jeton, puis demande à [AccountChecker](../../src/Security/AccountChecker.php) si le compte est actif.
6. Il enregistre le jeton dans la session.
7. Il redirige vers la page demandée au départ, sinon vers `/profil`.

Si une étape échoue, il redirige vers `/connexion`, et c'est là que le contrôleur sert : il affiche le formulaire et l'erreur.

À la requête suivante, le pare-feu lit le jeton dans la session, recharge le membre depuis la base, et compare les deux. [La fiche 4](04-sessions-et-se-souvenir-de-moi.md#ce-qui-ferme-une-session) dit ce qui se passe quand ils diffèrent.

### L'autorisation

```php
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
```

Cet attribut ferme toutes les pages de la classe à qui n'a pas le rôle `ROLE_USER`. La réponse dépend de la personne :

| Qui demande `/profil` ou `/admin/membres` | Réponse |
|---|---|
| Un visiteur, sur l'une ou l'autre | 302 vers `/connexion` : « dites-moi d'abord qui vous êtes » |
| Un membre sur `/admin/membres` | 403 : « je sais qui vous êtes, et c'est non » |

Après la connexion, le visiteur revient à la page qu'il demandait : Symfony l'a gardée en session.

### Une page oubliée est une page ouverte

Sans `#[IsGranted]` ni règle dans `security.yaml`, une nouvelle page est ouverte à tous. Rien ne le signale. `PageProtectionTest` inverse la règle : il prend **toutes** les routes du site et exige que chacune renvoie un visiteur vers `/connexion`, sauf celles de cette liste :

```php
    private const PUBLIC_ROUTES = ['app_home', 'app_register', 'app_login', 'app_logout'];
```

Ouvrir une page devient un choix écrit, et non un oubli.

## À essayer

Démarrez le site, comme l'explique [le README](../../README.md#démarrage-avec-docker).

1. Ouvrez <http://localhost:8080/admin/membres> sans être connecté. Vous arrivez sur la connexion.
2. Connectez-vous avec `camille-durand@example.com` et `demo-symfony-2026`. Symfony vous ramène à la page demandée, et répond 403 : vous êtes reconnue, mais pas autorisée.
3. Ouvrez <http://localhost:8080/profil>. Dans la barre de debug, en bas, cliquez sur l'adresse de Camille : le panneau **Security** du Profiler s'ouvre. Lisez le jeton, `UsernamePasswordToken`, et les rôles, `ROLE_USER`.
4. Plus bas, **Access decision log** liste chaque question posée pendant la page. La ligne `MEMBER_VIEW` est refusée avec une raison en français, « Il faut être administrateur. » : c'est le menu qui demande s'il doit montrer le lien « Membres ».
5. Pour voir la connexion elle-même, ouvrez <http://localhost:8080/_profiler/> et choisissez la ligne `POST` de `/connexion`. Le panneau **Security** montre `FormLoginAuthenticator` en `success`, et `RememberMeAuthenticator` en `skipped`, parce que votre navigateur n'avait pas de cookie `REMEMBERME`.

## Commandes officielles utilisées

```bash
symfony console make:user Member -n --is-entity --identity-property-name=email --with-password
symfony console make:security:form-login -n --controller-name=SecurityController --firewall-name=main --user-class='App\Entity\Member' --username-field=email --logout
```

La première crée l'entité, son dépôt et le fournisseur. La seconde crée la page de connexion et complète `security.yaml`. Les deux résultats ont été adaptés à la main. `-n` supprime les questions ; la commande prévient alors qu'elle est faite pour en poser.

```bash
docker compose exec app php bin/console debug:firewall main
```

Affiche les réglages du pare-feu et ses deux authentificateurs.

Documentation officielle : [la sécurité dans Symfony](https://symfony.com/doc/8.2/security.html).

## À retenir

- Authentification : qui êtes-vous ? Autorisation : qu'avez-vous le droit de faire ?
- Le pare-feu reconnaît la personne avant votre contrôleur. Il ne ferme aucune page à lui seul.
- Un visiteur refusé est envoyé à la connexion ; une personne connectée et refusée reçoit une 403.
- Une page sans règle est ouverte. Un test peut chercher les oublis à votre place.
