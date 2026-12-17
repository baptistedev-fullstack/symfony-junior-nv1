# 6. Le mode sudo

## Ce que c'est

Le **mode sudo** redemande le mot de passe avant une action sensible, même à une personne déjà connectée. Le nom vient de la commande `sudo` de Linux et macOS, qui fait la même chose avant une commande d'administration.

Ici, trois pages le demandent quand le dernier mot de passe saisi date de plus de cinq minutes :

| Page | Pourquoi elle est sensible |
|---|---|
| `/profil/email` | L'adresse sert à se connecter : la changer met la vraie personne dehors |
| `/profil/mot-de-passe` | Qui change le mot de passe prend le compte |
| `/admin/membres/{id}/role` | Elle donne des pouvoirs |

## Pourquoi ça existe

Une session dit que quelqu'un s'est connecté un jour sur cet appareil. Elle ne dit pas que cette personne est toujours devant l'écran. Un ordinateur laissé ouvert, un cookie volé, et quelqu'un d'autre agit à sa place. Qu'un inconnu lise le profil de Léa est gênant. Qu'il change son mot de passe lui fait perdre son compte.

Redemander le mot de passe partout serait insupportable. On le fait donc seulement là où les dégâts sont durables.

## Où le voir dans ce projet

- [src/Controller/ProfileController.php](../../src/Controller/ProfileController.php) : les attributs d'`email()` et de `password()`.
- [src/Controller/Admin/MemberController.php](../../src/Controller/Admin/MemberController.php) : ceux de `role()`.
- [src/Security/PasswordConfirmation.php](../../src/Security/PasswordConfirmation.php) : la page de confirmation, et la session neuve.
- [src/Controller/SecurityController.php](../../src/Controller/SecurityController.php) et [templates/security/login.html.twig](../../templates/security/login.html.twig) : une page pour deux usages.
- [tests/Controller/SudoTest.php](../../tests/Controller/SudoTest.php) : les cinq minutes, à la seconde près.

## Comment lire ce code

### Quatre niveaux de certitude

Symfony ne se contente pas de « connecté » ou « pas connecté ». Ces quatre attributs vont du moins exigeant au plus exigeant :

| Attribut | Ce qu'il exige | « Se souvenir de moi » suffit ? |
|---|---|---|
| `IS_AUTHENTICATED` | Être connecté, peu importe comment | Oui |
| `IS_AUTHENTICATED_FULLY` | S'être connecté pendant cette session | Non |
| `IS_AUTHENTICATED_RECENTLY` | Avoir saisi son mot de passe depuis deux heures au plus | Non |
| `IS_AUTHENTICATED_VERY_RECENTLY` | L'avoir saisi depuis cinq minutes au plus | Non |

`FULLY` ne suffit pas ici : une session ouverte ce matin le satisfait encore ce soir. Le projet utilise le dernier :

```php
    #[IsGranted(new Expression(SensitiveAction::NOT_IMPERSONATING), message: SensitiveAction::REFUSAL)]
    #[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
    #[Route('/profil/email', name: 'app_profile_email', methods: ['GET', 'POST'])]
```

L'ordre compte : Symfony lit les attributs de haut en bas et s'arrête au premier refus. Pendant un emprunt d'identité, le premier répond 403. Demander le mot de passe n'aurait pas de sens : l'administrateur ne connaît pas celui du membre.

### D'où viennent les cinq minutes

Aucun délai n'est écrit dans le projet. Ce sont les valeurs par défaut de Symfony, en secondes :

```bash
docker compose exec app php bin/console debug:config security
```

```text
    recent_authentication_lifetime: 7200
    very_recent_authentication_lifetime: 300
```

À la connexion, Symfony note l'heure de la saisie dans le jeton de sécurité. On la voit dans le Profiler, panneau **Security**, sous le nom `auth_proofs`. À chaque demande, il compare cette heure à l'heure actuelle.

### Le chemin d'une confirmation

1. Léa ouvre `/profil/mot-de-passe`, dix minutes après sa connexion.
2. Symfony refuse, garde l'adresse demandée en session, et redirige vers `/connexion`.
3. La page s'affiche avec le titre « Confirmez votre mot de passe ». L'adresse est remplie et ne peut pas être modifiée.
4. Léa saisit son mot de passe. C'est une connexion ordinaire, par le même chemin que dans [la fiche 1](01-authentification-et-autorisation.md#le-chemin-dune-connexion).
5. Symfony la ramène à `/profil/mot-de-passe`.

Pourquoi une classe `PasswordConfirmation` ? Symfony indique au site qu'une confirmation est demandée, mais il garde cette indication jusqu'à la connexion suivante. Si Léa abandonnait, la page de connexion parlerait encore d'action sensible une heure plus tard. Ici, l'indication ne sert qu'une fois. Seule exception : après un mot de passe erroné, la page reste une confirmation.

Un effet visible : **recharger la page de confirmation affiche la connexion ordinaire**, avec « Vous êtes déjà connecté avec l'adresse… ». Rien n'est cassé : se connecter depuis cette page ramène quand même à la page demandée.

### Une session neuve après la confirmation

La confirmation crée une preuve récente, enregistrée dans la session. Si un pirate possède une copie du cookie de session, il profite lui aussi de cette preuve, sans connaître le mot de passe.

À une connexion ordinaire, Symfony change le numéro de session, voir [la fiche 3](03-connexion-et-attaques.md#la-fixation-de-session). Mais il le garde dans un cas précis : la même personne, déjà connectée de la même façon. Ce choix évite de changer le numéro sans cesse sur les sites où chaque requête refait une connexion. Or une confirmation est exactement ce cas. Le projet change donc le numéro lui-même, dans la méthode `onLogin()` de `PasswordConfirmation`.

Qui appelle cette méthode ? Personne dans notre code. À certains moments, Symfony annonce ce qui vient de se passer : c'est un **événement**. Après une connexion réussie, il envoie `LoginSuccessEvent`. L'attribut `#[AsEventListener]`, posé sur `onLogin()`, demande à Symfony d'appeler cette méthode à chaque fois. On dit qu'elle **écoute** l'événement. Le type de son argument, `LoginSuccessEvent $event`, indique lequel.

Voici la fin de la méthode :

```php
        } elseif ($previous::class === $event->getAuthenticatedToken()::class) {
            // Le seul cas où Symfony garde l'identifiant de session : le même membre, déjà connecté par mot de passe.
            // Sans ce changement, une copie volée du cookie de session profiterait de la preuve récente.
            $session->migrate(true);
        }
```

Le même geste suit un changement d'adresse ou de mot de passe, voir [la fiche 4](04-sessions-et-se-souvenir-de-moi.md#changer-son-mot-de-passe-sans-être-déconnecté).

### Un envoi trop tardif est perdu

Léa ouvre le formulaire, part déjeuner, revient et l'envoie. Les cinq minutes sont passées. Symfony refuse, demande le mot de passe, puis amène Léa sur `/profil`, et non sur le formulaire. **Sa saisie est perdue**, rien n'a été modifié, et elle doit recommencer.

Pourquoi ne pas rejouer l'envoi ? Symfony ne retient que l'adresse d'une page `GET`. Retenir un `POST` voudrait dire garder en session ce qu'il contient, ici un nouveau mot de passe en clair. La perte est une limite acceptée : ces formulaires n'ont qu'une ou deux cases.

Dans un cas plus rare, Léa arrive ailleurs que sur son profil. Si elle avait abandonné une confirmation plus tôt, Symfony la ramène à la page demandée à ce moment-là.

### Pourquoi `loginUser()` ne suffit pas dans les tests

Symfony propose un raccourci de test, `$client->loginUser($member)`, qui connecte un membre sans passer par le formulaire. Il place un jeton en session, mais **personne n'a saisi de mot de passe** : il n'y a pas de preuve. Essayé sur ce projet :

| Page, après `loginUser()` | Réponse |
|---|---|
| `/profil` | 200 |
| `/profil/mot-de-passe` | 302 vers `/connexion` |

[MemberTrait](../../tests/MemberTrait.php) passe donc par le vrai formulaire, avec sa méthode `logIn()`. Les tests vérifient ainsi la limite de tentatives et les comptes désactivés au passage.

Et personne n'attend cinq minutes : les tests avancent l'horloge, voir [la fiche 8](08-tests-sur-postgresql.md#avancer-lhorloge).

```php
        static::mockTime('+300 seconds');
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        static::mockTime('+1 second');
        $this->client->request('GET', $url);
        $this->assertResponseRedirects('/connexion');
```

## À essayer

Attendre cinq minutes est long. Pour vos essais, ajoutez une ligne au début de [security.yaml](../../config/packages/security.yaml), juste sous `security:` :

```yaml
security:
    very_recent_authentication_lifetime: 10
```

1. Connectez-vous avec `lina-blanc@example.com` et ouvrez aussitôt <http://localhost:8080/profil/mot-de-passe> : la page s'affiche.
2. Attendez dix secondes et rechargez : « Confirmez votre mot de passe ».
3. Rechargez encore : la connexion ordinaire.
4. Confirmez, puis ouvrez <http://localhost:8080/profil/email>, saisissez une nouvelle adresse et attendez dix secondes avant d'envoyer. Après la confirmation, vous êtes sur le profil, et l'adresse n'a pas changé.

Retirez ensuite la ligne.

## Commandes officielles utilisées

Le mode sudo n'ajoute aucune commande. `debug:config security`, montrée plus haut, affiche les deux délais.

Documentation officielle : [redemander une authentification](https://symfony.com/doc/8.2/security.html#asking-users-to-authenticate-again).

## À retenir

- Être connecté ne prouve pas qu'on est encore devant l'écran.
- `FULLY` parle de la session, `VERY_RECENTLY` parle des cinq dernières minutes.
- Une preuve récente doit aller avec un nouveau numéro de session.
- Un `POST` envoyé trop tard est perdu : Symfony ne retient que les pages `GET`.
- `loginUser()` connecte sans mot de passe, donc sans preuve récente.
