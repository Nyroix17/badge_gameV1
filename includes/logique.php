<?php
/**
 * FICHIER : includes/logique.php
 * RESPONSABLE : Personne 2 (Moteur & Logique du jeu)
 * DESCRIPTION : Fonctions pures de génération et de vérification de l'ordre des badges.
 *               Aucune requête SQL ne doit figurer dans ce fichier.
 */

/**
 * Génère aléatoirement une combinaison secrète à partir des badges disponibles.
 *
 * @param array $listeCodesBadges Tableau contenant tous les code_badge existants (ex: ['1', '2', '3', '4'])
 * @param int $taille Nombre de badges dans la combinaison à trouver (par défaut 4)
 * @return array Tableau ordonné des codes choisis (ex: ['3', '1', '4', '2'])
 */
function genererCombinaisonSecrete(array $listeCodesBadges, int $taille = 4): array
{
    $codes = array_values(array_unique(array_map('strval', $listeCodesBadges)));

    if ($taille <= 0 || count($codes) < $taille) {
        throw new InvalidArgumentException(
            "Impossible de générer une combinaison de $taille badges avec " . count($codes) . ' badge(s) disponible(s).'
        );
    }

    // Mélange de Fisher-Yates avec random_int() (aléatoire sûr, non prévisible)
    for ($i = count($codes) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$codes[$i], $codes[$j]] = [$codes[$j], $codes[$i]];
    }

    return array_slice($codes, 0, $taille);
}

/**
 * Compare la combinaison proposée par les joueurs avec la combinaison secrète.
 * Rappel : Seul le nombre de badges placés au bon endroit ("corrects") est comptabilisé.
 *
 * @param array $proposition Tableau ordonné des codes proposés par le joueur
 * @param array $secret Tableau ordonné de la combinaison secrète
 * @return int Nombre exact de badges à la bonne position (entre 0 et la taille de la combinaison)
 */
function compterBadgesCorrects(array $proposition, array $secret): int
{
    $proposition = array_values($proposition);
    $secret      = array_values($secret);
    $corrects    = 0;

    foreach ($secret as $i => $code) {
        if (isset($proposition[$i]) && (string) $proposition[$i] === (string) $code) {
            $corrects++;
        }
    }

    return $corrects;
}

/**
 * Vérifie si le nombre de badges corrects correspond à une victoire.
 *
 * @param int $nbCorrects Nombre de badges bien placés obtenus lors de l'essai
 * @param int $tailleAttendue Nombre total de badges dans la combinaison (par défaut 4)
 * @return bool True si tous les badges sont au bon endroit, False sinon
 */
function estCombinaisonGagnante(int $nbCorrects, int $tailleAttendue = 4): bool
{
    return $tailleAttendue > 0 && $nbCorrects === $tailleAttendue;
}

/**
 * Convertit un tableau de codes de badges en chaîne de caractères pour le stockage en BDD.
 * Exemple : ['1', '3'] -> '1,3'
 *
 * @param array $combinaison Tableau de codes de badges
 * @return string Chaîne séparée par des virgules
 */
function formaterCombinaisonEnTexte(array $combinaison): string
{
    return implode(',', array_map(fn($code) => trim((string) $code), $combinaison));
}

/**
 * Convertit une chaîne de caractères issue de la BDD en tableau PHP de codes de badges.
 * Exemple : '1,3' -> ['1', '3']
 *
 * @param string $combinaisonTexte Chaîne séparée par des virgules
 * @return array Tableau ordonné de codes de badges
 */
function decoderCombinaisonTexte(string $combinaisonTexte): array
{
    $combinaisonTexte = trim($combinaisonTexte);

    if ($combinaisonTexte === '') {
        return [];
    }

    return array_map('trim', explode(',', $combinaisonTexte));
}

/**
 * Vérifie qu'une proposition est valide : la bonne taille, uniquement des badges
 * existants, et chaque badge utilisé une seule fois (comme avec les vrais badges).
 *
 * @param array $proposition Codes proposés par le joueur
 * @param array $codesExistants Tous les code_badge connus
 * @param int $taille Taille attendue
 * @return bool
 */
function estPropositionValide(array $proposition, array $codesExistants, int $taille = 4): bool
{
    $proposition    = array_map('strval', array_values($proposition));
    $codesExistants = array_map('strval', $codesExistants);

    if (count($proposition) !== $taille) {
        return false;
    }

    if (count(array_unique($proposition)) !== $taille) {
        return false;
    }

    foreach ($proposition as $code) {
        if (!in_array($code, $codesExistants, true)) {
            return false;
        }
    }

    return true;
}
