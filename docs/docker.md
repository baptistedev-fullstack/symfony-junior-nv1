# Docker

## L'essentiel

**Docker** fait tourner une application dans un **conteneur**, un environnement isolé qui contient tout ce qu'il lui faut. Ce projet en lance deux : `app`, avec PHP et le serveur web, et `database`, avec PostgreSQL.

| Terme | Sens |
|---|---|
| Image | Un modèle figé, construit à partir d'un `Dockerfile` ou téléchargé |
| Conteneur | Une image en cours d'exécution |
| Service | Un conteneur décrit dans `compose.yaml`, avec son nom |
| Volume | Un espace de stockage qui survit au conteneur |
| Bind mount | Un dossier de votre machine rendu visible dans le conteneur |
| Healthcheck | Une commande qui dit si le service est prêt |

## Ce qui a changé depuis Debutant-Nv5

| Fichier | Changement | Pourquoi |
|---|---|---|
| [Dockerfile](../Dockerfile) | L'extension `pcov`, et un avertissement en tête | Mesurer la couverture des tests, voir [la fiche 9](formations/09-analyse-statique-et-couverture.md) |
| [compose.yaml](../compose.yaml), [compose.override.yaml](../compose.override.yaml), [.dockerignore](../.dockerignore) | Inchangés | |
| [.env](../.env) | Inchangé | Le port `65432` reste [volontairement inutilisé](#le-port-65432-de-env) |

Chaque ligne de ces fichiers est expliquée dans [le document du niveau précédent](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/docker.md). Celui-ci reprend l'essentiel, et s'arrête sur ce qui compte quand un site a des comptes.

## Usage

```bash
docker compose up -d --build --wait
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

La première ligne construit l'image si besoin et démarre les deux services. `-d` rend la main, `--build` reconstruit l'image, `--wait` attend que les services soient prêts. La deuxième crée la table. La troisième **vide la base**, puis la remplit avec les comptes de démonstration. Le site répond ensuite sur <http://localhost:8080>.

```bash
docker compose ps
docker compose logs app
docker compose exec database psql -U app -d app
docker compose down
docker compose down -v
```

Dans l'ordre : voir les conteneurs, lire le journal du site, ouvrir `psql` dans la base, tout arrêter, tout arrêter en supprimant aussi les volumes, **base de données comprise**.

## Une image de développement uniquement

**Cette image ne doit jamais être mise en ligne ni publiée.** Le [Dockerfile](../Dockerfile) le rappelle dans ses premières lignes :

```dockerfile
# ATTENTION : image de développement, à ne jamais mettre en ligne.
# Elle tourne en mode debug et en root, avec les valeurs de développement de .env et de .env.dev,
# et les fixtures y créent des comptes de démonstration dont le mot de passe est public.
# L'image de production vient à un niveau suivant.
```

Les raisons, une par une :

- **Le mode debug est actif** : `APP_ENV=dev` vient de [.env](../.env). Une erreur affiche du code, et le Profiler montre les requêtes de tout le monde, données de session comprises.
- **`APP_SECRET` est public.** Il est écrit dans [.env.dev](../.env.dev), donc sur GitHub. Or il sert à signer le cookie « se souvenir de moi ». Voir [la fiche 4](formations/04-sessions-et-se-souvenir-de-moi.md#un-cookie-signé-et-non-chiffré).
- **Le mot de passe des comptes de démonstration est public**, celui d'un responsable compris.
- **Le mot de passe de la base l'est aussi** : voir plus bas.
- **Le site tourne avec l'utilisateur `root`**, voir plus bas également.
- **Le site répond en HTTP simple** : sans chiffrement, un mot de passe voyage en clair. Sur votre propre machine, il n'en sort pas.

L'image de production, avec ses propres réglages, arrive à Junior++Nv5.

### L'utilisateur `root`

`root` est l'utilisateur qui a tous les droits. Vérifiez qui fait tourner le site :

```bash
docker compose exec app whoami
```

```text
root
```

Si quelqu'un parvenait à exécuter du code dans ce conteneur, il pourrait y modifier n'importe quel fichier, et aussi votre dossier de projet, qui y est monté. Une image de production crée un utilisateur sans pouvoir et lance le site avec lui. Ici, le site n'est joignable que depuis votre machine : le risque est accepté, et écrit.

Sous Linux, il y a un effet visible : les fichiers créés par le conteneur, dans `var/` par exemple, appartiennent à `root` sur votre machine.

### Le mot de passe de la base

`!ChangeMe!` est la valeur de la recette Symfony, connue de tous. Elle ne protège rien. Ce qui protège la base, c'est que personne d'autre ne peut la joindre. [compose.override.yaml](../compose.override.yaml) publie son port sur `127.0.0.1` seulement, l'adresse qui désigne votre propre machine :

```yaml
    ports:
      - "127.0.0.1::5432"
```

Entre les deux `:`, il n'y a rien : Docker choisit un port libre, différent à chaque création du conteneur.

```bash
docker compose port database 5432
```

```text
127.0.0.1:55142
```

Le service `app` suit la même règle, avec un port fixe : `127.0.0.1:8080:80`. Écrire `8080:80` ouvrirait le site à toutes les personnes de votre réseau.

## Le port 65432 de `.env`

[.env](../.env) contient une adresse qui ne mène nulle part :

```dotenv
DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:65432/app?serverVersion=16&charset=utf8"
```

La recette écrit `5432`, le port habituel de PostgreSQL. Sur une machine de développement, ce port est souvent pris par la base d'**un autre projet**. Et les applications créées avec cette recette ont toutes le même utilisateur et le même mot de passe. Un `php bin/console doctrine:fixtures:load` lancé par habitude pourrait donc se connecter à cette autre base, et la **vider**.

Avec `65432`, la commande s'arrête tout de suite, sans dégât :

```text
connection to server at "127.0.0.1", port 65432 failed: Connection refused
```

Les usages normaux ne lisent pas cette adresse :

| Usage | D'où vient l'adresse |
|---|---|
| Le site et les commandes dans le conteneur | `DATABASE_URL` de [compose.yaml](../compose.yaml), avec `database:5432` |
| `symfony console` et `symfony php` sur votre machine | La Symfony CLI, qui demande à Docker le port publié |
| La CI | `DATABASE_URL` de [ci.yml](../.github/workflows/ci.yml) |

Dans `database:5432`, le `5432` est sans danger : c'est le port **dans** le réseau privé des deux conteneurs. Il ne désigne pas celui de votre machine.

Les tests étaient à l'abri au niveau précédent, sur SQLite. Ils se connectent maintenant à PostgreSQL : lancez-les par `symfony php bin/phpunit`, ou dans le conteneur. Avant une commande qui écrit, vous pouvez vérifier l'adresse que la Symfony CLI utilise :

```bash
symfony var:export --multiline
```

La ligne `DATABASE_URL` doit porter le port donné par `docker compose port database 5432`.

## Ce qui survit à un conteneur

**Recréer** un conteneur, c'est le supprimer et en lancer un neuf. Cela arrive avec `docker compose down` puis `up`, après une modification de `compose.yaml` ou après une reconstruction de l'image. Un simple `docker compose restart` garde le même conteneur.

| Donnée | Où elle est | Après une recréation |
|---|---|---|
| Les membres | Le volume `database_data` | Gardés, sauf avec `down -v` |
| Les sessions | `/tmp`, dans le conteneur | **Perdues** : tout le monde est déconnecté |
| Le cookie « se souvenir de moi » | Le navigateur | Gardé : la personne est reconnectée sans rien faire |
| Les compteurs de tentatives | `var/share/`, dans le dossier du projet | Gardés : un compte bloqué le reste |

L'essai a été fait : après cinq échecs, la recréation du conteneur `app` ferme les sessions ouvertes, mais la sixième tentative reste refusée, avec « Trop de tentatives de connexion échouées, veuillez réessayer dans 14 minutes. »

Pour vider les compteurs pendant vos essais :

```bash
docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
```

## Tous les visiteurs ont la même adresse IP

La limite de tentatives compte les échecs par **adresse IP**, le numéro qui désigne une machine sur le réseau. Dans ce conteneur, ce n'est pas celle du visiteur. Docker reçoit la requête et la transmet : le site voit l'adresse de la **passerelle** du réseau Docker, par exemple `172.19.0.1`, la même pour tout le monde. C'est ce qui a été mesuré avec Docker Desktop sur macOS.

Les 25 échecs autorisés par adresse IP sont donc partagés par tous les visiteurs. Sur votre machine, vous êtes seul : cela ne gêne que vos essais. En ligne, une seule personne pourrait bloquer toutes les autres. Un site placé derrière un serveur intermédiaire doit dire à Symfony à qui faire confiance pour connaître la vraie adresse : c'est le réglage [`trusted_proxies`](https://symfony.com/doc/8.2/deployment/proxies.html), hors sujet ici.

## Le montage du projet et le dossier `vendor/`

```yaml
    volumes:
      - .:/app
      - /app/vendor
```

La première ligne rend votre dossier visible dans le conteneur : une modification se voit tout de suite, sans reconstruction. Elle rend aussi visible ce que [.dockerignore](../.dockerignore) exclut de l'image, comme un fichier `.env.local`.

La seconde garde le `vendor/` de l'image, installé pour Linux. Elle a un piège : après un changement de `composer.lock`, ce volume est périmé. `docker compose down -v`, puis `docker compose up -d --build --wait`, le remplace, et supprime aussi la base.

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). Cela ne suffit pas : votre navigateur est aussi sur votre machine, et il ouvre des pages venues d'ailleurs.

Une page piégée, sur `pirate.example`, peut changer l'adresse de son propre nom pour `127.0.0.1`. Le navigateur croit rester sur `pirate.example`, mais il parle maintenant à votre site, et la page peut lire ses réponses. Cette attaque s'appelle le **DNS rebinding**.

La défense est simple. Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. Le fichier [.env](../.env) donne la liste des noms acceptés, et Symfony répond par une erreur 400 à tous les autres :

```dotenv
SYMFONY_TRUSTED_HOSTS='^localhost$,^127\.0\.0\.1$'
```

Chaque nom est une expression régulière : `^` marque le début, `$` la fin, et `\.` un vrai point. Sans `^` ni `$`, `localhost.pirate.example` serait accepté. [TrustedHostsTest](../tests/TrustedHostsTest.php) l'essaie.

Pour voir la différence, quand le site tourne :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/
```

La seconde commande affiche 400. Pour servir le site sous un autre nom, ajoutez ce nom à la variable.

## Pannes fréquentes

| Symptôme | Cause probable | Solution |
|---|---|---|
| `port is already allocated` | Le port 8080 est déjà pris | Arrêter l'autre programme |
| `relation "member" does not exist` | La migration n'a pas été jouée | `docker compose exec app php bin/console doctrine:migrations:migrate` |
| `database "app_test" does not exist` pendant les tests | La base de test n'est pas créée | Les deux commandes de [base-de-donnees.md](base-de-donnees.md#deux-bases-dans-le-même-postgresql) |
| « Identifiants invalides. » avec un compte de démonstration | Les données ne sont pas chargées | `docker compose exec app php bin/console doctrine:fixtures:load`, qui **vide la base** |
| « Trop de tentatives… » avec le bon mot de passe | La limite est atteinte | Attendre, ou vider les compteurs, voir [plus haut](#ce-qui-survit-à-un-conteneur) |
| `Connection refused` sur le port 65432 | `php bin/console` lancé sur votre machine | `symfony console`, ou la commande dans le conteneur |
| Classe introuvable après un changement de `composer.lock` | Le volume de `vendor/` est périmé | `docker compose down -v`, puis `docker compose up -d --build --wait` |
