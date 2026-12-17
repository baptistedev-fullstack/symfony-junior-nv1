#!/usr/bin/env bash
# Usage : bash tests/verifier-postgresql.sh <adresse du site>
#
# Vérifie, sur un site branché sur PostgreSQL et rempli par les fixtures, le parcours de connexion
# de bout en bout avec un vrai client HTTP : pages publiques et protégées, connexion, refus,
# droits d'administration et attributs du cookie de session. Les tests PHPUnit couvrent le détail ;
# ce script garde le site réellement servi, avec sa vraie base.
#
# Chaque contrôle est affiché. Le premier écart arrête le script (code 1) avec la valeur
# attendue et la valeur reçue. Un échec de curl (site injoignable, délai dépassé) est aussi
# un échec : le script ne peut pas réussir sans réponse.
#
# Il se connecte avec les comptes des fixtures (mot de passe public, réservé au développement) :
# il ne sert pas sur une base d'utilisateurs réels. Il ne modifie aucune donnée, mais ses deux échecs de connexion
# comptent dans la limite de 25 échecs par adresse IP : une douzaine de passages en quinze minutes l'épuisent.
# Les connexions suivantes sont alors refusées, même justes, jusqu'à quinze minutes après le premier échec.
# Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors).
set -u

site="${1:?Usage : bash tests/verifier-postgresql.sh http://localhost:8080}"
site="${site%/}"

# Mot de passe commun des fixtures : voir App\DataFixtures\AppFixtures::PASSWORD.
mot_de_passe='demo-symfony-2026'

dossier="$(mktemp -d)" || { echo "ÉCHEC : mktemp a échoué." >&2; exit 1; }
trap 'rm -rf "$dossier"' EXIT

echec() {
  echo "ÉCHEC : $1" >&2
  shift
  for ligne in "$@"; do
    echo "  $ligne" >&2
  done
  exit 1
}

# Le site doit répondre avant le premier contrôle.
curl --silent --show-error --retry 10 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$site/" \
  || { echo "ÉCHEC : $site/ ne répond pas." >&2; exit 1; }

# requete <fichier du corps> <options de curl...> -> écrit le statut dans $statut et les en-têtes dans $dossier/entetes.
# curl ne suit pas les redirections : on contrôle chaque réponse telle quelle. --path-as-is garde les % de l'adresse.
requete() {
  corps="$1"
  shift
  statut="$(curl --silent --show-error --max-time 10 --path-as-is -D "$dossier/entetes" -o "$corps" -w '%{http_code}' "$@")" \
    || echec "curl a échoué (code $?) pour : $*"
}

# Valeur de l'en-tête Location de la dernière réponse, sans retour chariot.
emplacement() {
  grep -i '^location:' "$dossier/entetes" | head -n 1 | sed 's/^[Ll]ocation: *//' | tr -d '\r'
}

verifier_statut() {
  etiquette="$1"
  chemin="$2"
  attendu="$3"
  shift 3
  requete "$dossier/corps" "$@" "$site$chemin"
  [ "$statut" = "$attendu" ] \
    || echec "$etiquette ($chemin)" "attendu : statut $attendu" "reçu    : statut $statut"
  echo "OK : $etiquette ($chemin) -> $statut"
}

verifier_texte() {
  etiquette="$1"
  chemin="$2"
  attendu="$3"
  shift 3
  requete "$dossier/corps" "$@" "$site$chemin"
  [ "$statut" = "200" ] \
    || echec "$etiquette ($chemin)" "attendu : statut 200" "reçu    : statut $statut"
  grep -qaF -- "$attendu" "$dossier/corps" \
    || echec "$etiquette ($chemin)" "attendu : la page contient « $attendu »" "reçu    : (texte absent, statut $statut)"
  echo "OK : $etiquette ($chemin) -> 200, contient « $attendu »"
}

# envoyer_connexion <fichier des cookies> <identifiant déjà encodé> <mot de passe déjà encodé>
# Envoi sans navigateur : jeton fixe et en-tête Origin, c'est la protection CSRF sans état de Symfony.
envoyer_connexion() {
  requete "$dossier/corps" --cookie-jar "$1" --cookie "$1" --request POST --header "Origin: $site" \
    --data-raw "_username=$2&_password=$3&_csrf_token=csrf-token" "$site/connexion"
}

# se_connecter <fichier des cookies> <adresse email encodée> : succès attendu, redirection vers /profil.
se_connecter() {
  envoyer_connexion "$1" "$2" "$mot_de_passe"
  [ "$statut" = "302" ] \
    || echec "connexion de $2" "attendu : statut 302" "reçu    : statut $statut"
  [ "$(emplacement)" = "$site/profil" ] \
    || echec "connexion de $2" "attendu : redirection vers $site/profil" "reçu    : $(emplacement)" \
      "Les fixtures sont-elles chargées ? Après une douzaine de passages en quinze minutes, la limite par adresse IP" \
      "refuse aussi les bons mots de passe : attendez quinze minutes."
  echo "OK : connexion de $2 -> 302 vers /profil"
}

echo "== Visiteur anonyme =="
verifier_texte "accueil" "/" "Espace membre"
verifier_statut "profil refusé au visiteur" "/profil" 302
[ "$(emplacement)" = "$site/connexion" ] \
  || echec "profil refusé au visiteur" "attendu : redirection vers $site/connexion" "reçu    : $(emplacement)"
echo "OK : /profil mène à la connexion"
verifier_statut "administration refusée au visiteur" "/admin/membres" 302
[ "$(emplacement)" = "$site/connexion" ] \
  || echec "administration refusée au visiteur" "attendu : redirection vers $site/connexion" "reçu    : $(emplacement)"
echo "OK : /admin/membres mène à la connexion"
verifier_statut "page inexistante" "/cette-page-n-existe-pas" 404

echo "== Connexion d'un membre =="
membre="$dossier/membre.txt"
se_connecter "$membre" "camille-durand%40example.com"
# Le cookie de session ne doit pas être lisible par un script, ni suivre une requête venue d'un autre site.
# Les en-têtes sont ceux de la réponse de connexion, lue avant toute autre requête.
cookie="$(grep -i '^set-cookie: *PHPSESSID=' "$dossier/entetes" | head -n 1 | tr -d '\r')"
[ -n "$cookie" ] || echec "cookie de session" "attendu : un en-tête Set-Cookie PHPSESSID" "reçu    : aucun"
echo "$cookie" | grep -qi '; *httponly' \
  || echec "cookie de session" "attendu : HttpOnly" "reçu    : $cookie"
echo "$cookie" | grep -qi '; *samesite=lax' \
  || echec "cookie de session" "attendu : SameSite=Lax" "reçu    : $cookie"
echo "OK : cookie de session HttpOnly et SameSite=Lax"
verifier_texte "profil du membre" "/profil" "Mon profil" --cookie "$membre"

echo "== Droits =="
verifier_statut "administration refusée à un membre" "/admin/membres" 403 --cookie "$membre"
admin="$dossier/admin.txt"
se_connecter "$admin" "admin%40example.com"
verifier_texte "administration ouverte à un administrateur" "/admin/membres" "Membres" --cookie "$admin"

echo "== Refus de connexion =="
mauvais="$dossier/mauvais.txt"
envoyer_connexion "$mauvais" "camille-durand%40example.com" "mauvais-mot-de-passe"
[ "$statut" = "302" ] && [ "$(emplacement)" = "$site/connexion" ] \
  || echec "mauvais mot de passe" "attendu : 302 vers $site/connexion" "reçu    : $statut vers $(emplacement)"
verifier_texte "message de refus en français" "/connexion" "Identifiants invalides." --cookie "$mauvais"
# Un identifiant en UTF-8 invalide ne doit jamais produire une erreur 500 : PostgreSQL refuse ces octets.
envoyer_connexion "$dossier/invalide.txt" "%E9" "$mot_de_passe"
[ "$statut" = "302" ] \
  || echec "identifiant en UTF-8 invalide" "attendu : statut 302" "reçu    : statut $statut"
echo "OK : identifiant en UTF-8 invalide -> 302, pas de 500"

echo "OK : tous les contrôles du site passent."
