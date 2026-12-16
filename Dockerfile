# Trois étapes : « dev » sert à apprendre et à tester, « production » ne garde que ce qui fait tourner le site.
# Sans --target, la dernière étape (production) est construite.
FROM dunglas/frankenphp:1.13.5-php8.5.12-trixie AS base

# intl : formats et traductions de Symfony. pdo_pgsql : le pilote de PostgreSQL.
RUN install-php-extensions intl pdo_pgsql

# HTTP simple sur le port 80, pour n'importe quel nom de domaine : l'image est jointe directement, sans proxy.
ENV SERVER_NAME=:80

WORKDIR /app


# Image de développement et de CI : dépendances de développement, tests et pcov (mesure de couverture).
FROM base AS dev

RUN install-php-extensions @composer zip pcov

COPY . /app

RUN composer install --no-interaction --prefer-dist


# Construction de la production : Composer reste ici, seul /app (dépendances, code, cache chauffé) passe à l'étape suivante.
FROM base AS build

RUN install-php-extensions @composer zip

# Les dépendances d'abord : cette couche ne change que si composer.lock change.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

# Seulement ce que l'application exécute : ni tests, ni outils, ni fichiers .env.
COPY bin bin
COPY config config
COPY public public
COPY src src
COPY templates templates

# Les fixtures chargent des comptes de démonstration avec un mot de passe public : elles n'ont rien à faire en production.
# Leur paquet, doctrine/doctrine-fixtures-bundle, est une dépendance de développement.
RUN rm -r src/DataFixtures

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_SHARE_DIR=var/share \
    DEFAULT_URI=http://localhost

# Le .env du dépôt n'est pas copié : il contient des valeurs de développement. Symfony veut pourtant un fichier .env,
# on en crée un vide, et chaque valeur vient de l'environnement du conteneur.
RUN touch .env \
    && composer dump-autoload --no-dev --classmap-authoritative --no-interaction

# Valeurs de construction seulement : le cache garde des références aux variables, pas leurs valeurs.
RUN APP_SECRET=construction DATABASE_URL='postgresql://construction:construction@database:5432/construction?serverVersion=16&charset=utf8' \
    php bin/console cache:warmup


FROM base AS production

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_SHARE_DIR=var/share \
    DEFAULT_URI=http://localhost

COPY --from=build /app /app

# Deux données doivent survivre à la recréation du conteneur : les compteurs de la limite de tentatives de connexion
# (var/share/prod/pools) et les sessions. PHP écrit les sessions dans /tmp par défaut : on les range à côté, dans
# var/share, que compose.yaml monte sur un volume.
RUN mkdir -p /app/var/share/sessions \
    && echo 'session.save_path=/app/var/share/sessions' > "$PHP_INI_DIR/conf.d/zz-sessions.ini"

# APP_SECRET et DATABASE_URL ne sont pas dans l'image : le conteneur les reçoit au démarrage.
# Une clé secrète vide signerait les sessions et les jetons avec une valeur que tout le monde connaît :
# le conteneur refuse de démarrer sans APP_SECRET. Le CMD reprend celui de l'image FrankenPHP, que ENTRYPOINT efface.
ENTRYPOINT ["sh", "-c", ": \"${APP_SECRET:?APP_SECRET est absent ou vide : le conteneur refuse de démarrer}\" && exec docker-php-entrypoint \"$@\"", "entrypoint"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
