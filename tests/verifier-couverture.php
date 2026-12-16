<?php

// Usage : php tests/verifier-couverture.php <clover.xml> <seuil en pourcentage>
//
// PHPUnit 13 n'a pas d'option de seuil : ce script lit le fichier produit par --coverage-clover.
// Code 0 si au moins <seuil> % des lignes exécutables sont couvertes, code 1 dans tous les autres cas :
// sous le seuil, fichier absent, illisible, ou sans aucune ligne (une mesure vide ne doit jamais passer).

const ECHEC = 1;

function echec(string $message): never
{
    fwrite(\STDERR, "ÉCHEC : $message\n");

    exit(ECHEC);
}

if (3 !== $argc) {
    echec('usage : php tests/verifier-couverture.php <clover.xml> <seuil>');
}

[, $fichier, $seuil] = $argv;

if (!is_numeric($seuil) || $seuil < 0 || $seuil > 100) {
    echec("le seuil doit être un nombre entre 0 et 100, reçu « $seuil ».");
}
if (!is_file($fichier)) {
    echec("le fichier de couverture $fichier n'existe pas.");
}

libxml_use_internal_errors(true);
$clover = simplexml_load_file($fichier);
if (false === $clover) {
    echec("le fichier $fichier n'est pas un XML lisible.");
}

// Une ligne exécutable est un élément <line type="stmt"> : les lignes « method » comptent les déclarations, pas le code.
$lignes = 0;
$couvertes = 0;
foreach ($clover->xpath('//file/line[@type="stmt"]') ?: [] as $ligne) {
    ++$lignes;
    if ((int) $ligne['count'] > 0) {
        ++$couvertes;
    }
}

if (0 === $lignes) {
    echec("aucune ligne exécutable dans $fichier : la couverture n'a rien mesuré.");
}

$pourcentage = 100 * $couvertes / $lignes;
$resume = sprintf('%d lignes couvertes sur %d, soit %.2f %% (seuil : %s %%)', $couvertes, $lignes, $pourcentage, $seuil);

if ($pourcentage < (float) $seuil) {
    echec($resume);
}

echo "OK : $resume\n";
