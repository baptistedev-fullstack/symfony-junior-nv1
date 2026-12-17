# 4. Sessions et « se souvenir de moi »

## Ce que c'est

Un **cookie** est un petit texte que le serveur confie au navigateur, et que le navigateur renvoie à chaque requête vers le même site. Ce projet en utilise deux pour reconnaître une personne :

| Cookie | Contenu | Durée |
|---|---|---|
| `PHPSESSID` | Le numéro de la session, tiré au hasard | Jusqu'à la fermeture du navigateur |
| `REMEMBERME` | L'adresse, une date limite et une signature | Une semaine, seulement si la case est cochée |

Le premier est un numéro de vestiaire : il ne dit rien, il permet de retrouver ce que le serveur garde. Le second est un laissez-passer signé : il contient lui-même ce qu'il faut pour reconnecter la personne.

## Pourquoi ça existe

HTTP n'a pas de mémoire, voir [la fiche 1](01-authentification-et-autorisation.md#pourquoi-ça-existe). Le cookie est ce qui relie les requêtes d'une même personne.

Il a une conséquence importante : **qui a le cookie a la session**. Le serveur ne voit pas la personne, il voit le cookie. Toute la fiche tourne autour de deux questions : comment éviter qu'il soit volé, et comment le rendre inutile quand il le faut.

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : `remember_me`, `user_checker_on_refresh` et `clear_site_data`.
- [config/packages/framework.yaml](../../config/packages/framework.yaml) : `session`.
- [src/Entity/Member.php](../../src/Entity/Member.php) : `__serialize()`, ce que la session garde du membre.
- [src/Security/AccountChecker.php](../../src/Security/AccountChecker.php) : le refus des comptes désactivés.
- [src/Controller/ProfileController.php](../../src/Controller/ProfileController.php) : `renewAccess()`.
- [tests/Controller/SessionTest.php](../../tests/Controller/SessionTest.php) et [tests/Controller/ProfileTest.php](../../tests/Controller/ProfileTest.php) : ce qui ferme une session.

## Comment lire ce code

### Les attributs d'un cookie

Voici ce que le serveur envoie après une connexion avec la case cochée. Les valeurs sont raccourcies :

```text
Set-Cookie: PHPSESSID=62664e27…; path=/; httponly; samesite=lax
Set-Cookie: REMEMBERME=…; Max-Age=604800; path=/; httponly; samesite=lax
```

| Attribut | Ce qu'il demande au navigateur | Ce qu'il empêche |
|---|---|---|
| `httponly` | Ne pas montrer le cookie au JavaScript | Un script piégé dans la page ne peut pas le lire |
| `samesite=lax` | Ne pas l'envoyer avec un formulaire `POST` venu d'un autre site | Une partie des attaques CSRF |
| `secure` | Ne l'envoyer qu'en HTTPS | La lecture sur le réseau |
| `Max-Age=604800` | Le garder 604 800 secondes, une semaine | |

`secure` manque ici, car le conteneur répond en HTTP. Symfony décide seul : avec `symfony serve`, en HTTPS, il l'ajoute aux deux cookies. Sans `Max-Age`, un cookie disparaît à la fermeture du navigateur. Certains navigateurs le gardent pourtant, quand ils rouvrent les onglets de la dernière fois.

### Un cookie signé, et non chiffré

`REMEMBERME` contient l'adresse du membre, écrite en base64, une autre écriture que tout le monde sait relire. Elle n'est donc **pas secrète**. Ce qui protège ce cookie est sa **signature** : un calcul fait à partir de l'adresse, de la date limite, du mot de passe haché et d'`APP_SECRET`, un secret que seul le serveur connaît.

Changez une lettre de l'adresse, et la signature ne correspond plus : Symfony refuse. Il ne garde aucune liste de ces cookies, il refait le calcul. Cela a deux effets :

- Si l'adresse ou le mot de passe change, tous les anciens cookies deviennent faux d'un coup.
- Se déconnecter efface le cookie **de ce navigateur**. Une copie faite avant reste valable jusqu'à sa date limite.

Et si `APP_SECRET` est connu, n'importe qui peut calculer une signature pour un compte dont il a l'empreinte du mot de passe. C'est pourquoi celui de [.env.dev](../../.env.dev), public, ne sert qu'au développement.

### Ce qui ferme une session

À chaque requête, Symfony lit le membre gardé en session, le recharge depuis la base, et compare les deux. Une différence importante ferme la session.

| Événement | Session ouverte | Pourquoi |
|---|---|---|
| La personne se déconnecte | Fermée, sur cet appareil seulement | `/deconnexion` |
| Son mot de passe change | Fermée | L'empreinte n'est plus la même |
| Son adresse change | Fermée | L'identifiant n'est plus le même |
| Son rôle change | Fermée | Les rôles ne sont plus les mêmes |
| Son compte est désactivé | Fermée | `user_checker_on_refresh` |
| Son nom change | Gardée | Le nom ne donne aucun droit |
| Cinq minutes passent | Gardée | Mais les pages sensibles redemandent le mot de passe, voir [la fiche 6](06-mode-sudo.md) |

La personne arrive sur `/connexion` à sa prochaine requête, sans explication. Le cookie `REMEMBERME` est effacé en même temps.

La session ne garde pas l'empreinte du mot de passe, seulement un résumé, assez pour voir qu'elle a changé :

```php
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);
```

Un fichier de session volé ne donne donc pas de quoi chercher le mot de passe.

### Le compte désactivé

Symfony compare l'adresse, le mot de passe et les rôles. Il ne connaît pas notre champ `enabled`. Sans réglage, un membre désactivé garderait l'accès jusqu'à la fin de sa session.

```yaml
            user_checker: App\Security\AccountChecker
            user_checker_on_refresh: true
```

La première ligne interroge `AccountChecker` à la connexion. La seconde l'interroge aussi à chaque requête. Par défaut, elle vaut `false`.

### Changer son mot de passe sans être déconnecté

Léa change son mot de passe. Les sessions de ses autres appareils se ferment, c'est le but. Mais celui qu'elle utilise doit rester connecté. Symfony enregistre le membre à jour dans la session en cours : elle continue.

Voici le piège. Si un pirate avait copié son cookie `PHPSESSID`, il présente **le même numéro**, donc la même session, celle qui vient d'être mise à jour. Léa a changé son mot de passe pour le chasser, et il est toujours là.

Symfony change le numéro à la connexion, et à ce moment-là seulement : pour lui, modifier un champ du membre est un enregistrement ordinaire, il ne sait pas que l'action est sensible. C'est donc au projet de le faire :

```php
        $request->getSession()->migrate(true);
```

`migrate()` donne un nouveau numéro à la session. `true` supprime l'ancienne : la copie du pirate ne mène plus à rien. La méthode `renewAccess()` crée aussi un nouveau cookie `REMEMBERME`, seulement si la personne en avait un : l'ancien n'est plus valable.

### Le bouton Précédent après la déconnexion

La session est bien fermée, mais le navigateur garde une copie des pages déjà vues. Sur un ordinateur partagé, le bouton Précédent pouvait donc réafficher la liste des membres ou le profil de la personne partie, sans rien demander au serveur. Le `logout` du pare-feu envoie maintenant l'en-tête `Clear-Site-Data: "cache"`, qui demande au navigateur d'oublier ces copies :

```yaml
            logout:
                path: app_logout
                target: app_home
                enable_csrf: true
                clear_site_data: [cache]
```

Cela dépend du navigateur : certains ne gèrent pas cet en-tête, et il n'est pris en compte qu'en HTTPS ou sur `localhost`. Sur un autre navigateur, ou en HTTP sur une autre adresse, la copie peut rester.

### La durée d'une session

PHP peut supprimer une session restée 24 minutes sans visite : c'est son réglage `session.gc_maxlifetime`, de 1 440 secondes. Il fait ce ménage de temps en temps, pas à la minute près. La personne doit alors se reconnecter, sauf si elle a coché « Se souvenir de moi ».

Dans Docker, les sessions sont dans le conteneur : le recréer les ferme toutes, voir [docker.md](../docker.md#ce-qui-survit-à-un-conteneur).

## À essayer

1. Connectez-vous avec `lina-blanc@example.com` en cochant la case. Ouvrez les outils de développement du navigateur, onglet **Application** ou **Stockage**, puis **Cookies** : vous voyez les deux cookies et leurs attributs. Les autres, comme `main_auth_profile_token` ou `sf_redirect`, viennent des outils de développement de Symfony : ils n'existent pas en production.
2. Effacez `PHPSESSID` et rechargez <http://localhost:8080/profil>. Vous êtes toujours connecté : `REMEMBERME` a créé une nouvelle session. Effacez les deux, et vous arrivez sur `/connexion`.
3. Ouvrez une fenêtre de navigation privée et connectez-vous avec `admin@example.com`. Dans la liste des membres, désactivez Lina Blanc. Dans la première fenêtre, reconnectée comme Lina, rechargez le profil : la session est fermée. Réactivez le compte.
4. Connectez Lina dans deux navigateurs, puis changez son mot de passe dans l'un. L'autre est déconnecté. Remettez `demo-symfony-2026` ensuite.
5. Dans [security.yaml](../../config/packages/security.yaml), passez `user_checker_on_refresh` à `false`, puis lancez :

   ```bash
   docker compose exec app php bin/phpunit tests/Controller/SessionTest.php
   ```

   `testMemberDisabledWhileLoggedInIsSentBackToLogin` échoue. Remettez `true`.

6. Connectez-vous, ouvrez `/profil`, déconnectez-vous, puis appuyez sur Précédent : vous arrivez sur `/connexion`, et non sur le profil. Retirez `clear_site_data` de [security.yaml](../../config/packages/security.yaml) pour comparer, si votre navigateur le permet.

## Commandes officielles utilisées

```bash
docker compose exec app php bin/console debug:config framework session
```

Affiche les réglages des sessions, dont `cookie_secure: auto`, `cookie_httponly: true` et `cookie_samesite: lax`. Aucun n'est écrit dans le projet : ce sont les valeurs par défaut de Symfony.

Documentation officielle : [les sessions](https://symfony.com/doc/8.2/session.html), [« se souvenir de moi »](https://symfony.com/doc/8.2/security/remember_me.html), [les vérificateurs de compte](https://symfony.com/doc/8.2/security/user_checkers.html) et, côté navigateur, [les cookies](https://developer.mozilla.org/fr/docs/Web/HTTP/Guides/Cookies).

## À retenir

- Qui a le cookie a la session.
- `httponly`, `samesite` et `secure` limitent le vol et l'abus d'un cookie.
- `REMEMBERME` est signé, pas chiffré : on peut le lire, pas le modifier.
- Symfony relit le membre à chaque requête : un changement d'adresse, de mot de passe ou de rôle ferme les sessions.
- Après une action sensible, c'est à vous de changer le numéro de session.
