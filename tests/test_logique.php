<?php
/* =========================================================
 *  Tests de la logique du jeu (sans base de données)
 *  Lancer : php tests/test_logique.php
 * ========================================================= */
require_once __DIR__ . '/../includes/logique.php';

$reussis = 0;
$echecs  = 0;

function verifier(string $description, bool $condition): void
{
    global $reussis, $echecs;

    if ($condition) {
        $reussis++;
        echo "  OK    $description\n";
    } else {
        $echecs++;
        echo "  ECHEC $description\n";
    }
}

echo "compterBadgesCorrects\n";
// Exemples du README (A=1, B=2, C=3, D=4) : secret ABCD
verifier('ACBD contre ABCD -> 2', compterBadgesCorrects(['1', '3', '2', '4'], ['1', '2', '3', '4']) === 2);
verifier('BCDA contre ABCD -> 0', compterBadgesCorrects(['2', '3', '4', '1'], ['1', '2', '3', '4']) === 0);
verifier('ABCD contre ABCD -> 4', compterBadgesCorrects(['1', '2', '3', '4'], ['1', '2', '3', '4']) === 4);
verifier('entiers et textes comparés pareil', compterBadgesCorrects([1, 2, 3, 4], ['1', '2', '3', '4']) === 4);
verifier('proposition trop courte', compterBadgesCorrects(['1'], ['1', '2', '3', '4']) === 1);

echo "estCombinaisonGagnante\n";
verifier('4 sur 4 -> gagné', estCombinaisonGagnante(4, 4) === true);
verifier('3 sur 4 -> pas gagné', estCombinaisonGagnante(3, 4) === false);
verifier('0 sur 0 -> pas gagné', estCombinaisonGagnante(0, 0) === false);

echo "genererCombinaisonSecrete\n";
$codes = ['1', '2', '3', '4'];
$secret = genererCombinaisonSecrete($codes, 4);
verifier('4 badges', count($secret) === 4);
verifier('aucun doublon', count(array_unique($secret)) === 4);
verifier('uniquement des badges existants', array_diff($secret, $codes) === []);
$vus = [];
for ($i = 0; $i < 300; $i++) {
    $vus[implode('', genererCombinaisonSecrete($codes, 4))] = true;
}
verifier('combinaisons variées (aléatoire)', count($vus) > 10);
$erreur = false;
try {
    genererCombinaisonSecrete(['1', '2'], 4);
} catch (InvalidArgumentException $e) {
    $erreur = true;
}
verifier('erreur si pas assez de badges', $erreur);

echo "formaterCombinaisonEnTexte / decoderCombinaisonTexte\n";
verifier('tableau -> texte', formaterCombinaisonEnTexte(['3', '1', '4', '2']) === '3,1,4,2');
verifier('texte -> tableau', decoderCombinaisonTexte('3,1,4,2') === ['3', '1', '4', '2']);
verifier('texte vide -> tableau vide', decoderCombinaisonTexte('') === []);
verifier('aller-retour', decoderCombinaisonTexte(formaterCombinaisonEnTexte($secret)) === array_map('strval', $secret));

echo "estPropositionValide\n";
verifier('permutation valide', estPropositionValide(['2', '1', '4', '3'], $codes, 4));
verifier('doublon refusé', !estPropositionValide(['1', '1', '2', '3'], $codes, 4));
verifier('badge inconnu refusé', !estPropositionValide(['1', '2', '3', '9'], $codes, 4));
verifier('mauvaise taille refusée', !estPropositionValide(['1', '2', '3'], $codes, 4));

echo "Codes réels de sql/base.sql (A=ROUGE, B=BLEU, C=JAUNE, D=VERT)\n";
[$A, $B, $C, $D] = ['BADGE_ROUGE', 'BADGE_BLEU', 'BADGE_JAUNE', 'BADGE_VERT'];
verifier('ACBD contre ABCD -> 2', compterBadgesCorrects([$A, $C, $B, $D], [$A, $B, $C, $D]) === 2);
verifier('BCDA contre ABCD -> 0', compterBadgesCorrects([$B, $C, $D, $A], [$A, $B, $C, $D]) === 0);
$six = [$A, $B, $C, $D, 'BADGE_VIOLET', 'BADGE_ORANGE'];
$secret6 = genererCombinaisonSecrete($six, 4);
verifier('4 badges distincts tirés parmi 6', count(array_unique($secret6)) === 4 && array_diff($secret6, $six) === []);

echo "\n$reussis test(s) réussi(s), $echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
