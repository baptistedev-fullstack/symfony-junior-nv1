# Symfony Junior Nv1 : espace membre

Sixième niveau du parcours de formation Symfony, et premier du palier Junior. Le projet est un petit espace membre : on y crée un compte, on se connecte, on modifie son profil. Des administrateurs gèrent les membres, et un responsable distribue les rôles.

Le but n'est pas l'espace membre lui-même, mais de comprendre deux questions que toute application finit par poser : **qui est connecté**, et **qu'a-t-il le droit de faire**. Ce niveau installe aussi les contrôles du palier Junior : des tests sur PostgreSQL, une analyse du code et une mesure de couverture.

Ce dépôt se lit : le code d'un côté, la documentation de l'autre. Commencez par [le guide de formation](docs/formations/index.md).

## Prérequis

- Avoir suivi le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-debutant-nv5), ou connaître les routes, Twig, Doctrine et les formulaires de Symfony : ils ne sont pas réexpliqués ici.
- Docker avec Docker Compose. C'est tout ce qu'il faut pour la première façon de démarrer.
- Pour la seconde façon : PHP 8.5.12 ou plus avec les extensions `intl` et `pdo_pgsql`, Composer et la [Symfony CLI](https://symfony.com/download). Docker reste nécessaire pour la base.

## Démarrage avec Docker

```bash
docker compose up -d --build --wait
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

La première commande construit l'image et démarre deux conteneurs : `app`, le site, et `database`, PostgreSQL 16. `--wait` attend que les deux soient prêts, une cinquantaine de secondes une fois l'image construite. La deuxième crée la table des membres. La troisième charge les comptes de démonstration.

**`doctrine:fixtures:load` vide la base avant de la remplir.** Les deux dernières commandes demandent une confirmation, à laquelle on répond `yes`.

Ouvrez ensuite <http://localhost:8080>. Le site et la base ne sont accessibles que depuis votre machine.

Les tests utilisent une base à part, `app_test`, à créer une fois :

```bash
docker compose exec app php bin/console doctrine:database:create --env=test
docker compose exec app php bin/console doctrine:migrations:migrate --env=test
docker compose exec app php bin/phpunit
```

Pour tout arrêter :

```bash
docker compose down
```

Les comptes sont gardés pour la prochaine fois. `docker compose down -v` supprime aussi les données.

## Démarrage avec la Symfony CLI

Ici, PHP tourne sur votre machine, et Docker ne sert qu'à la base :

```bash
composer install
docker compose up -d --wait database
symfony console doctrine:migrations:migrate
symfony console doctrine:fixtures:load
symfony serve -d
```

Le site répond sur <https://127.0.0.1:8000>. Cette adresse est en HTTPS : si votre navigateur se méfie du certificat, suivez [la documentation de la Symfony CLI](https://symfony.com/doc/8.2/setup/symfony_cli.html).

Les tests :

```bash
symfony console doctrine:database:create --env=test --if-not-exists
symfony console doctrine:migrations:migrate --env=test
symfony php bin/phpunit
```

Et pour tout arrêter :

```bash
symfony server:stop
docker compose down
```

Écrivez toujours `symfony console` et `symfony php`, jamais `php bin/console` ni `php bin/phpunit` seuls, dès qu'une commande utilise la base. La Symfony CLI trouve le port que Docker a choisi pour la base. Sans elle, l'adresse vient de [.env](.env), dont le port est [volontairement inutilisé](docs/docker.md#le-port-65432-de-env) : la commande échoue. Ne la « réparez » pas en écrivant `5432` : sur votre machine, ce port appartient souvent à la base d'un autre projet, et `doctrine:fixtures:load` la viderait.

## Les comptes de démonstration

Tous ont le même mot de passe, `demo-symfony-2026`. Il est public : ces comptes sont **réservés au développement**.

| Adresse | Rôle affiché | Ce que ce compte permet d'essayer |
|---|---|---|
| `responsable@example.com` | Responsable | Tout, dont changer un rôle |
| `admin@example.com`, `admin2@example.com` | Administrateur | Désactiver un membre, emprunter son identité |
| `camille-durand@example.com` et 19 autres | Membre | Le profil, sans l'administration |
| `nathan-roux@example.com`, `jade-garnier@example.com` | Membre | Un compte désactivé, refusé à la connexion |

La liste complète est sur la page `/admin/membres`, avec un compte d'administrateur.

## Créer le premier responsable

Sans les données de démonstration, personne n'est responsable, et aucune page ne permet de le devenir : ce serait une porte ouverte à tous. Une commande s'en charge :

1. Créez un compte sur la page `/inscription`, par exemple `owner@example.com`.
2. Donnez-lui le rôle : `docker compose exec app php bin/console app:member:role owner@example.com responsable`
3. Reconnectez-vous : le changement de rôle a fermé votre session.

La commande accepte trois rôles : `membre`, `administrateur` et `responsable`.

## Ce que fait le site

| Adresse | Méthode | Pour qui | Résultat |
|---|---|---|---|
| `/` | `GET` | Tous | L'accueil |
| `/inscription` | `GET`, `POST` | Tous | Créer un compte, et être connecté aussitôt |
| `/connexion` | `GET`, `POST` | Tous | Se connecter, ou confirmer son mot de passe |
| `/deconnexion` | `POST` | Tous | Se déconnecter |
| `/profil` | `GET` | Membres | Son nom et son adresse |
| `/profil/modifier` | `GET`, `POST` | Membres | Changer son nom |
| `/profil/email` | `GET`, `POST` | Membres, mot de passe récent | Changer son adresse |
| `/profil/mot-de-passe` | `GET`, `POST` | Membres, mot de passe récent | Changer son mot de passe |
| `/admin/membres` | `GET` | Administrateurs | La liste, vingt membres par page |
| `/admin/membres/{id}` | `GET` | Administrateurs | La fiche d'un membre |
| `/admin/membres/{id}/statut` | `POST` | Administrateurs | Désactiver ou réactiver un compte |
| `/admin/membres/{id}/role` | `GET`, `POST` | Responsables, mot de passe récent | Changer un rôle |
| `/admin/emprunt` | `POST` | Administrateurs | Voir le site à la place d'un membre, puis revenir |

« Mot de passe récent » veut dire : saisi depuis moins de cinq minutes. Sinon, le site le redemande. Le détail des droits, rôle par rôle, est dans [la fiche 5](docs/formations/05-roles-et-voters.md#le-tableau-complet).

## Les contrôles de qualité

```bash
symfony php bin/phpunit
php bin/console cache:warmup
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer check
```

Dans l'ordre : lancer les tests, mettre à jour le cache que PHPStan lit, chercher des erreurs dans le code sans l'exécuter, vérifier la mise en forme. `vendor/bin/php-cs-fixer fix` corrige cette dernière. `cache:warmup` s'écrit sans `symfony` : cette commande prépare des fichiers et ne se connecte pas à la base. Elles sont expliquées dans [la fiche 9](docs/formations/09-analyse-statique-et-couverture.md).

La couverture demande l'extension `pcov`, présente dans l'image Docker :

```bash
docker compose exec app php bin/phpunit --coverage-clover var/coverage/clover.xml
docker compose exec app php tests/verifier-couverture.php var/coverage/clover.xml 90
```

## Limites connues

Elles sont assumées à ce niveau :

- **Pas de mot de passe oublié, ni de vérification de l'adresse.** Les deux demandent d'envoyer des emails, sujet de Junior-Nv3. N'importe qui peut donc s'inscrire avec l'adresse d'un autre.
- **L'inscription révèle qu'une adresse est déjà prise**, et rien ne limite le nombre d'envois de ce formulaire. Voir [la fiche 3](docs/formations/03-connexion-et-attaques.md#ce-que-la-limite-ne-bloque-pas).
- **La limite de tentatives dépend de l'adresse IP.** 25 échecs depuis une même adresse bloquent toutes les personnes qui la partagent. Dans Docker, tous les visiteurs ont la même.
- **Une copie du cookie « se souvenir de moi » survit à la déconnexion.** Elle reste valable jusqu'à sa date limite, une semaine au plus, ou jusqu'à un changement de mot de passe ou d'adresse. Voir [la fiche 4](docs/formations/04-sessions-et-se-souvenir-de-moi.md#un-cookie-signé-et-non-chiffré).
- **Le bouton Précédent après la déconnexion** n'efface les pages privées que si le navigateur gère `Clear-Site-Data`, en HTTPS ou sur `localhost`. Voir [la fiche 4](docs/formations/04-sessions-et-se-souvenir-de-moi.md#le-bouton-précédent-après-la-déconnexion).
- **Aucun journal des actions d'administration** : rien ne garde la trace de qui a désactivé un compte ou emprunté une identité.
- **Une saisie envoyée après cinq minutes est perdue** sur les pages sensibles. Voir [la fiche 6](docs/formations/06-mode-sudo.md#un-envoi-trop-tardif-est-perdu).
- **Deux responsables peuvent se retirer leur rôle l'un à l'autre au même moment**, et il n'en reste aucun. La commande `app:member:role` répare. Voir [la fiche 5](docs/formations/05-roles-et-voters.md#deux-limites-liées-au-temps).
- **Les pages d'erreur n'affichent pas le bandeau** qui signale un emprunt d'identité. Voir [la fiche 7](docs/formations/07-emprunt-d-identite.md#les-pages-derreur-nont-pas-de-bandeau).
- **Recréer le conteneur `app` ferme toutes les sessions.** Voir [docker.md](docs/docker.md#ce-qui-survit-à-un-conteneur).

**L'image Docker de ce dépôt sert uniquement au développement.** Elle ne doit être ni mise en ligne ni publiée : le mode debug est actif, le site tourne avec l'utilisateur `root`, et le mot de passe de la base, `!ChangeMe!`, est une valeur publique. L'image de production arrive à Junior++Nv5. Les raisons sont dans [docs/docker.md](docs/docker.md#une-image-de-développement-uniquement).

## Documentation

| Document | Contenu |
|---|---|
| [docs/formations/index.md](docs/formations/index.md) | L'ordre de lecture et le parcours du code |
| [1. Authentification et autorisation](docs/formations/01-authentification-et-autorisation.md) | Qui êtes-vous, qu'avez-vous le droit de faire |
| [2. Les mots de passe](docs/formations/02-mots-de-passe.md) | Le hachage, et les règles de saisie |
| [3. La connexion et ses attaques](docs/formations/03-connexion-et-attaques.md) | La limite de tentatives, CSRF, la fixation de session |
| [4. Sessions et « se souvenir de moi »](docs/formations/04-sessions-et-se-souvenir-de-moi.md) | Les cookies, et ce qui ferme une session |
| [5. Rôles et voters](docs/formations/05-roles-et-voters.md) | Le tableau des droits |
| [6. Le mode sudo](docs/formations/06-mode-sudo.md) | Redemander le mot de passe avant une action sensible |
| [7. L'emprunt d'identité](docs/formations/07-emprunt-d-identite.md) | Voir le site à la place d'un membre |
| [8. Les tests sur PostgreSQL](docs/formations/08-tests-sur-postgresql.md) | La fin de SQLite, et une base toujours propre |
| [9. Analyse statique et couverture](docs/formations/09-analyse-statique-et-couverture.md) | PHPStan, PHP-CS-Fixer, pcov |
| [docs/base-de-donnees.md](docs/base-de-donnees.md) | La table `member`, et les commandes pour l'inspecter |
| [docs/arborescence.md](docs/arborescence.md) | Chaque dossier et fichier du projet |
| [docs/versions.md](docs/versions.md) | PHP, Symfony, FrankenPHP, PostgreSQL et chaque paquet |
| [docs/docker.md](docs/docker.md) | Le conteneur du site et celui de la base |
| [docs/ci-cd.md](docs/ci-cd.md) | Chaque étape de la CI |

## Navigation dans le parcours

- Niveau précédent : [symfony-debutant-nv5](https://github.com/baptistedev-fullstack/symfony-debutant-nv5).
- Niveau suivant : [symfony-junior-nv2](https://github.com/baptistedev-fullstack/symfony-junior-nv2) (à venir).

## Licence

MIT, voir [LICENSE](LICENSE).
