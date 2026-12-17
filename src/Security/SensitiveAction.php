<?php

namespace App\Security;

/**
 * Le refus des actions sensibles pendant un emprunt d'identité.
 *
 * À poser AVANT « IS_AUTHENTICATED_VERY_RECENTLY » : Symfony s'arrête au premier refus, et demander
 * ici le mot de passe n'aurait pas de sens, l'administrateur ne connaissant pas celui du membre.
 */
final class SensitiveAction
{
    public const NOT_IMPERSONATING = 'not is_granted("IS_IMPERSONATOR")';
    public const REFUSAL = 'Action impossible pendant un emprunt d\'identité.';
}
