# 7. L'emprunt d'identité

## Ce que c'est

L'**emprunt d'identité**, _impersonation_ en anglais, permet à un administrateur de voir le site exactement comme un membre, sans connaître son mot de passe. Un bouton le commence, un autre le termine.

## Pourquoi ça existe

Léa écrit : « mon profil affiche une erreur ». L'administrateur ouvre le sien, et tout va bien. Pour comprendre, il faut voir ce que Léa voit.

Sans cet outil, on finit par demander son mot de passe à Léa, ou par le changer. Les deux sont pires : elle apprend que donner son mot de passe est normal.

C'est aussi un pouvoir dangereux. L'administrateur agit **sous le nom d'un autre**. Le projet pose donc cinq bornes :

| Borne | Où |
|---|---|
| Seulement un simple membre, actif | [MemberVoter](../../src/Security/Voter/MemberVoter.php) |
| Seulement les droits de ce membre | Symfony, avec son jeton |
| Ni l'adresse ni le mot de passe | [SensitiveAction](../../src/Security/SensitiveAction.php) |
| Un seul emprunt à la fois | [SingleImpersonation](../../src/Security/SingleImpersonation.php) |
| Un bandeau toujours visible | [base.html.twig](../../templates/base.html.twig) |

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : `switch_user`.
- [src/Controller/Admin/MemberController.php](../../src/Controller/Admin/MemberController.php) : la route `/admin/emprunt`.
- [templates/admin/member.html.twig](../../templates/admin/member.html.twig) : le bouton qui commence l'emprunt.
- [templates/base.html.twig](../../templates/base.html.twig) : le bandeau et le bouton de retour.
- [tests/Controller/Admin/ImpersonationTest.php](../../tests/Controller/Admin/ImpersonationTest.php) : les bornes, une par une.

## Comment lire ce code

### La configuration

```yaml
            switch_user:
                # Cette route n'accepte que POST : un lien ne peut pas lancer un emprunt.
                path: app_impersonate
                enable_csrf: true
                # Droit décidé par App\Security\Voter\MemberVoter, selon le membre visé.
                role: MEMBER_IMPERSONATE
```

Sans `path`, Symfony accepterait le paramètre `_switch_user` sur **n'importe quelle** adresse du site, dans un simple lien. Avec une route en `POST` et un jeton CSRF, il faut passer par le bouton.

`role` porte mal son nom ici : on y met le droit `MEMBER_IMPERSONATE`, que Symfony demande au voter en lui donnant le membre visé. Un rôle comme `ROLE_ADMIN` laisserait un administrateur emprunter l'identité d'un responsable, donc tous ses pouvoirs.

Le contrôleur ne fait presque rien : le pare-feu répond avant lui. Il ne reçoit que les envois sans membre lisible, et répond 400.

### Deux jetons l'un dans l'autre

Pendant l'emprunt, le jeton de la session est un `SwitchUserToken`. Il contient deux personnes :

- **Léa**, l'utilisatrice. `app.user` est Léa, et les droits sont les siens. `/admin/membres` répond donc 403.
- **Le jeton d'origine**, celui de l'administrateur, gardé pour le retour.

`IS_IMPERSONATOR` est vrai quand la session contient ce jeton. C'est la question que pose le bandeau :

```twig
        {% if is_granted('IS_IMPERSONATOR') %}
            <div class="impersonation" role="region" aria-label="Emprunt d'identité">
                <p>Vous voyez le site en tant que {{ app.user.name }}.</p>
```

### Ce qui reste interdit

```php
    public const NOT_IMPERSONATING = 'not is_granted("IS_IMPERSONATOR")';
```

C'est une petite **expression**, un calcul écrit dans un texte, que `#[IsGranted]` sait lire. Les pages `/profil/email` et `/profil/mot-de-passe` l'exigent : la réponse est 403, « Action impossible pendant un emprunt d'identité. » Sans elle, un administrateur pourrait changer le mot de passe de Léa et prendre son compte pour de bon.

Le profil cache aussi ces deux liens. Mais le nom, lui, reste modifiable : l'administrateur agit alors à la place de Léa, et **rien n'en garde la trace**. Un vrai site tiendrait un journal des emprunts. C'est une limite connue de celui-ci.

### Un seul emprunt à la fois

Symfony permet de passer directement de Léa à Hugo : il quitte le premier emprunt, reprend les droits de l'administrateur, puis commence le second. L'administrateur aurait donc, pendant l'emprunt, plus de droits que Léa. `SingleImpersonation` l'interdit. Sa méthode `onSwitch()` écoute un événement, comme `onLogin()` dans [la fiche 6](06-mode-sudo.md#une-session-neuve-après-la-confirmation). Celui-ci s'appelle `SwitchUserEvent`, et Symfony l'envoie à chaque changement d'identité. Pendant un emprunt, la méthode refuse tout sauf le retour. La réponse est 403, et l'emprunt en cours continue.

### Revenir à son compte

Le bouton du bandeau envoie la valeur spéciale `_exit` à la même route. La personne qui l'envoie est Léa pour Symfony, et Léa n'est pas administratrice : d'où l'exception d'`access_control` pour cette adresse, vue dans [la fiche 5](05-roles-et-voters.md#trois-endroits-pour-poser-une-règle).

Trois détails vérifiés par les tests :

- Le retour ne rajeunit pas la preuve du [mode sudo](06-mode-sudo.md) : les cinq minutes comptent depuis la saisie du mot de passe.
- Si l'un des deux comptes change pendant l'emprunt, désactivé ou de rôle différent, toute la session se ferme.
- « Se déconnecter » ferme tout, et ne ramène pas à l'administrateur.

### Les pages d'erreur n'ont pas de bandeau

La page d'erreur générale, celle d'une 403 par exemple, doit s'afficher même quand la base est en panne : elle ne demande donc pas qui est connecté. Et quand aucune page n'existe à l'adresse demandée, Symfony répond 404 avant d'avoir lu la session. Dans les deux cas, le bandeau manque, mais l'emprunt continue : revenez à l'accueil pour le retrouver. En développement, vous voyez la page de debug de Symfony à la place.

## À essayer

1. Connectez-vous avec `admin@example.com`, ouvrez la fiche de **Léa Martin** et cliquez sur **Voir le site en tant que Léa Martin**. Le bandeau apparaît, le lien « Membres » disparaît.
2. Ouvrez <http://localhost:8080/admin/membres>, puis <http://localhost:8080/profil/email> : 403 les deux fois.
3. Sur le profil, ouvrez le panneau **Security** du Profiler : le jeton est un `SwitchUserToken`.
4. Cliquez sur **Revenir à mon compte** : vous êtes de nouveau sur la fiche, en administrateur.
5. Toujours avec `admin@example.com`, ouvrez la fiche de Nathan Roux, désactivé, et celle d'`admin2@example.com` : le bouton **Voir le site en tant que…** n'y est pas. Chez Nathan, il reste seulement **Réactiver le compte**.

## Commandes officielles utilisées

L'emprunt d'identité n'ajoute aucune commande. Deux fonctions Twig de Symfony affichent les boutons, avec leur jeton : `impersonation_button()` et `impersonation_exit_button()`.

Documentation officielle : [emprunter l'identité d'un utilisateur](https://symfony.com/doc/8.2/security/impersonating_user.html) et [les expressions de sécurité](https://symfony.com/doc/8.2/security/expressions.html).

## À retenir

- L'emprunt évite de demander son mot de passe à quelqu'un.
- Pendant l'emprunt, on a les droits du membre, et seulement eux.
- Les actions qui donnent le compte restent interdites.
- `SwitchUserToken` garde les deux identités ; `_exit` ramène à la première.
- Un emprunt devrait laisser une trace. Ce projet n'en garde pas.
