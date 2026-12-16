# 5. Rôles et voters

## Ce que c'est

Un **rôle** est une étiquette posée sur un membre, comme `ROLE_ADMIN`. Il répond à une question générale : « cette personne est-elle administrateur ? »

Un **voter**, « votant » en français, est une classe qui répond à une question précise : « cette personne peut-elle désactiver **ce** membre ? » Symfony l'appelle chaque fois qu'on lui demande un droit.

## Pourquoi ça existe

Au début, les rôles suffisent : les administrateurs voient la liste, les autres non. Puis vient une règle comme celle-ci : un administrateur peut désactiver un membre, mais pas un autre administrateur, ni lui-même.

Le rôle de la personne ne suffit plus pour répondre : il faut aussi regarder le compte visé. Sans voter, ces conditions se retrouvent copiées dans les contrôleurs et les templates, et une copie finit par être oubliée.

## Où le voir dans ce projet

- [src/Security/Role.php](../../src/Security/Role.php) : les trois rôles.
- [src/Security/Voter/MemberVoter.php](../../src/Security/Voter/MemberVoter.php) : toutes les règles sur les membres.
- [config/packages/security.yaml](../../config/packages/security.yaml) : `role_hierarchy` et `access_control`.
- [src/Controller/Admin/MemberController.php](../../src/Controller/Admin/MemberController.php) : les attributs `#[IsGranted]`.
- [templates/admin/member.html.twig](../../templates/admin/member.html.twig) : les boutons montrés ou cachés.
- [src/Command/ChangeRoleCommand.php](../../src/Command/ChangeRoleCommand.php) : le premier responsable.
- [tests/Controller/Admin/AccessMatrixTest.php](../../tests/Controller/Admin/AccessMatrixTest.php) : le tableau, vérifié.

## Comment lire ce code

### Trois rôles, une hiérarchie

| Valeur | Nom affiché |
|---|---|
| `ROLE_USER` | Membre |
| `ROLE_ADMIN` | Administrateur |
| `ROLE_SUPER_ADMIN` | Responsable |

Un nom de rôle commence toujours par `ROLE_` : c'est à cela que Symfony le reconnaît. Chaque membre n'en a qu'un en base. La **hiérarchie** lui donne aussi ceux du dessous :

```yaml
    role_hierarchy:
        ROLE_ADMIN: ROLE_USER
        ROLE_SUPER_ADMIN: ROLE_ADMIN
```

Un responsable est donc aussi administrateur et membre. Une conséquence : ne comparez jamais le rôle à la main. `$member->getRole() === Role::Admin` est faux pour un responsable, alors qu'il a tous les droits d'un administrateur. Demandez à Symfony, qui connaît la hiérarchie.

### Trois endroits pour poser une règle

| Endroit | Ce qu'il protège | Dans ce projet |
|---|---|---|
| `access_control`, dans `security.yaml` | Toutes les adresses qui commencent pareil | `^/admin` demande `ROLE_ADMIN` |
| `#[IsGranted]` | Une page, ou toutes celles d'un contrôleur | Chaque page réservée en a un, sur elle ou sur son contrôleur |
| `is_granted()`, dans Twig | Rien : il cache un lien ou un bouton | Les boutons de la fiche |

La dernière ligne mérite d'être répétée : **cacher un bouton ne protège rien**. La requête peut être envoyée sans le bouton, avec `curl` par exemple. Le contrôleur doit toujours reposer la question.

`access_control` est ici une seconde barrière :

```yaml
        - { route: app_impersonate, roles: ROLE_USER }
        - { path: ^/admin, roles: ROLE_ADMIN }
```

Si quelqu'un ajoute demain une page `/admin/statistiques` sans attribut, les membres n'y entrent pas. Symfony s'arrête à la **première** ligne qui correspond : l'ordre compte. La première est une exception, expliquée dans [la fiche 7](07-emprunt-d-identite.md#revenir-à-son-compte).

### Lire le voter

`supports()` dit si la question concerne ce voter. `voteOnAttribute()` répond oui ou non. Les règles sont dans une seule méthode, `refusal()`, qui rend la raison du refus, ou `null` si c'est permis :

```php
            self::CHANGE_STATUS => match (true) {
                !$isAdmin => 'Il faut être administrateur.',
                // Sinon, le dernier responsable pourrait se fermer la porte.
                $isSelf => 'Personne ne change son propre statut.',
                Role::Member !== $member?->getRole() && !$isOwner => 'Seul un responsable agit sur un administrateur ou un responsable.',
                default => null,
            },
```

`match (true)` essaie les lignes de haut en bas et s'arrête à la première qui est vraie. On lit donc la règle comme une phrase : il faut être administrateur, pas sur soi-même, et responsable si le compte visé n'est pas un simple membre.

La raison n'est pas montrée au visiteur. Elle paraît dans le Profiler, pour vous.

### Poser la question

```php
    #[IsGranted(MemberVoter::CHANGE_STATUS, subject: 'member')]
```

`subject: 'member'` transmet au voter l'argument `$member` de l'action : le membre visé, trouvé grâce à l'`id` de l'adresse. Sans `subject`, le voter ne saurait pas de qui on parle.

Un refus donne une 403 à une personne connectée, et renvoie un visiteur vers `/connexion`.

### Le tableau complet

`connexion` veut dire : renvoyé vers la page de connexion.

| Action | Visiteur | Membre | Administrateur | Responsable |
|---|---|---|---|---|
| Voir son profil | connexion | oui | oui | oui |
| Voir la liste ou la fiche d'un membre | connexion | non | oui | oui |
| Désactiver ou réactiver un membre | connexion | non | oui | oui |
| Désactiver ou réactiver un administrateur ou un responsable | connexion | non | non | oui |
| Changer le rôle d'un autre | connexion | non | non | oui |
| Emprunter l'identité d'un membre actif | connexion | non | oui | oui |
| Emprunter celle d'un administrateur, d'un responsable ou d'un compte désactivé | connexion | non | non | non |
| Changer son propre statut ou son propre rôle | connexion | non | non | non |

Deux lignes peuvent surprendre. Personne ne change son propre rôle, pas même un responsable : sinon, le dernier pourrait perdre son rôle par erreur. Et personne n'emprunte l'identité d'un administrateur : ce qu'il fait doit rester fait par lui.

### Le test qui garde le tableau

Un tableau dans une documentation finit par mentir : le code change, pas lui. Ici, deux tests le surveillent :

- `AccessMatrixTest` contient le même tableau dans `TABLE`. Pour chacune des 32 cases, il se connecte avec le bon rôle, envoie de vraies requêtes, vérifie le statut **et** regarde en base si quelque chose a changé.
- [DocsConsistencyTest](../../tests/Docs/DocsConsistencyTest.php) compare le tableau ci-dessus à `TABLE`, mot pour mot.

Le code, le test et cette page disent donc la même chose, ou la CI échoue.

### Le premier responsable

Seul un responsable nomme un responsable. Qui nomme le premier ? Aucune page, car elle serait ouverte à tous. C'est une commande, que seule une personne qui a accès au serveur peut lancer :

```bash
docker compose exec app php bin/console app:member:role owner@example.com responsable
```

Elle passe à côté du voter : qui peut lancer des commandes sur le serveur a déjà tous les pouvoirs.

### Deux limites liées au temps

Le droit est vérifié au début de la requête, et l'écriture vient quelques millisecondes plus tard. Entre les deux, une autre requête peut passer :

- **Le statut.** Un administrateur désactive un membre à l'instant où un responsable nomme ce membre administrateur. La désactivation passe, alors que la règle l'interdirait une fois le rôle changé. Un responsable peut réactiver le compte.
- **Deux responsables qui se retirent leur rôle l'un à l'autre au même moment.** Chacun en a le droit quand sa requête commence. À la fin, il n'y a plus de responsable. La commande ci-dessus répare.

Les empêcher demanderait de verrouiller des lignes en base, sujet effleuré dans [la fiche 7 du niveau 4](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/07-concurrence-et-donnees-personnelles.md). Pour ce projet, le cas est rare et se répare : la limite est acceptée, et écrite.

## À essayer

1. Connectez-vous avec `admin@example.com` et ouvrez, depuis la liste, la fiche d'un simple membre, puis celle d'`admin2@example.com`. Les boutons disparaissent.
2. Sur la fiche d'`admin2@example.com`, ouvrez le Profiler, panneau **Security**, partie **Access decision log** : les refus portent leur raison.
3. Ajoutez `/role` à la fin de l'adresse de la fiche : 403, même sans bouton.
4. Cassez une règle. Dans `MemberVoter`, à la ligne « Il faut être responsable. », remplacez `!$isOwner` par `!$isAdmin`, puis lancez :

   ```bash
   docker compose exec app php bin/phpunit tests/Controller/Admin/AccessMatrixTest.php
   ```

   Le test nomme la case fausse : `Administrateur : Changer le rôle d'un autre`. Remettez `!$isOwner`.

5. Dans un terminal, changez le rôle d'un membre connecté dans votre navigateur :

   ```bash
   docker compose exec app php bin/console app:member:role lina-blanc@example.com administrateur
   ```

   Sa session se ferme à la page suivante, voir [la fiche 4](04-sessions-et-se-souvenir-de-moi.md#ce-qui-ferme-une-session). Remettez `membre`.

## Commandes officielles utilisées

```bash
symfony console make:voter MemberVoter -n
docker compose exec app php bin/console debug:roles
```

La première crée le squelette du voter. La seconde affiche les rôles et leur hiérarchie.

Documentation officielle : [les voters](https://symfony.com/doc/8.2/security/voters.html) et [`access_control`](https://symfony.com/doc/8.2/security/access_control.html).

## À retenir

- Un rôle dit ce qu'est une personne. Un voter dit ce qu'elle peut faire sur un objet précis.
- Passez par Symfony pour tester un rôle, sinon la hiérarchie est ignorée.
- Cacher un bouton est du confort. La protection est dans le contrôleur.
- Un tableau de droits doit être vérifié par un test, sinon il finit faux.
