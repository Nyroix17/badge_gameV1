<?php
/**
 * FICHIER : includes/fonctions.php
 * RESPONSABLE : Christophe (Requêtes SQL & fonctions métier)
 * DESCRIPTION : Fonctions faisant le lien entre la base de données MySQL ($pdo)
 *               et les pages Web de l'application.
 */

require_once __DIR__ . '/logique.php';

/* =========================================================
 *  Badges
 * ========================================================= */

/**
 * Récupère la liste complète des badges disponibles dans la base de données.
 *
 * @return array Liste des badges (id, code_badge, nom, couleur)
 */
function recupererTousLesBadges(PDO $pdo): array
{
    $requete = $pdo->query('SELECT id, code_badge, nom, couleur FROM badges ORDER BY id ASC');

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Récupère uniquement les codes des badges (ex : ['BADGE_ROUGE', 'BADGE_BLEU', ...]).
 */
function recupererCodesBadges(PDO $pdo): array
{
    return array_map(
        fn(array $badge) => (string) $badge['code_badge'],
        recupererTousLesBadges($pdo)
    );
}

/**
 * Indexe les badges par code_badge, pour retrouver vite la couleur d'un code.
 */
function indexerBadgesParCode(array $badges): array
{
    $index = [];
    foreach ($badges as $badge) {
        $index[(string) $badge['code_badge']] = $badge;
    }
    return $index;
}

/* =========================================================
 *  Parties
 * ========================================================= */

/**
 * Crée une nouvelle partie (statut « en_cours ») quand l'équipe lance le jeu.
 *
 * @param string $nomEquipe Nom saisi par l'équipe sur jeu.php
 * @param array $combinaisonSecrete Codes de la combinaison secrète générée
 * @return int Identifiant de la partie créée
 */
function creerNouvellePartie(PDO $pdo, string $nomEquipe, array $combinaisonSecrete): int
{
    $sql = "INSERT INTO parties (nom_equipe, combinaison_secrete, statut, date_debut)
            VALUES (:nom_equipe, :combinaison, 'en_cours', NOW())";

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'nom_equipe'  => $nomEquipe,
        'combinaison' => formaterCombinaisonEnTexte($combinaisonSecrete),
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Récupère les informations d'une partie à partir de son ID (null si introuvable).
 */
function recupererPartie(PDO $pdo, int $idPartie): ?array
{
    $requete = $pdo->prepare('SELECT * FROM parties WHERE id = :id');
    $requete->execute(['id' => $idPartie]);

    $partie = $requete->fetch(PDO::FETCH_ASSOC);

    return $partie ?: null;
}

/**
 * Enregistre un essai dans la table `tentatives`.
 *
 * @param array $proposition Codes des badges proposés, dans l'ordre
 * @param int $nbCorrects Nombre de badges bien placés (compterBadgesCorrects())
 */
function enregistrerTentative(PDO $pdo, int $idPartie, array $proposition, int $nbCorrects): bool
{
    $sql = 'INSERT INTO tentatives (id_partie, combinaison_proposee, nb_corrects)
            VALUES (:id_partie, :combinaison, :nb_corrects)';

    $requete = $pdo->prepare($sql);

    return $requete->execute([
        'id_partie'   => $idPartie,
        'combinaison' => formaterCombinaisonEnTexte($proposition),
        'nb_corrects' => $nbCorrects,
    ]);
}

/**
 * Récupère tous les essais d'une partie (du premier au dernier).
 */
function recupererHistoriqueTentatives(PDO $pdo, int $idPartie): array
{
    $requete = $pdo->prepare(
        'SELECT * FROM tentatives WHERE id_partie = :id_partie ORDER BY id ASC'
    );
    $requete->execute(['id_partie' => $idPartie]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Victoire (4/4) : statut « gagne », date de fin et temps total en secondes.
 */
function declarerVictoirePartie(PDO $pdo, int $idPartie): bool
{
    return terminerPartie($pdo, $idPartie, 'gagne');
}

/**
 * Défaite (Lose) : déclarée par l'animateur, ou nombre d'essais maximum atteint.
 * L'équipe passe ensuite à la suite de l'escape game.
 */
function declarerDefaitePartie(PDO $pdo, int $idPartie): bool
{
    return terminerPartie($pdo, $idPartie, 'perdu');
}

/**
 * Abandon : l'équipe arrête elle-même la partie.
 */
function declarerAbandonPartie(PDO $pdo, int $idPartie): bool
{
    return terminerPartie($pdo, $idPartie, 'abandon');
}

/**
 * Clôture une partie « en_cours » avec le statut donné et calcule sa durée.
 * La condition sur le statut évite de clôturer deux fois la même partie.
 */
function terminerPartie(PDO $pdo, int $idPartie, string $statut): bool
{
    if (!in_array($statut, ['gagne', 'perdu', 'abandon'], true)) {
        return false;
    }

    $sql = "UPDATE parties
            SET statut = :statut,
                date_fin = NOW(),
                temps_secondes = TIMESTAMPDIFF(SECOND, date_debut, NOW())
            WHERE id = :id AND statut = 'en_cours'";

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'statut' => $statut,
        'id'     => $idPartie,
    ]);

    return $requete->rowCount() === 1;
}

/**
 * Classement des équipes gagnantes : trié par temps, puis par nombre d'essais.
 *
 * @param int $limite Nombre maximum d'équipes (top 10 par défaut)
 */
function recupererClassement(PDO $pdo, int $limite = 10): array
{
    $sql = "SELECT p.id,
                   p.nom_equipe,
                   p.temps_secondes,
                   COUNT(t.id) AS nb_essais
            FROM parties p
            LEFT JOIN tentatives t ON t.id_partie = p.id
            WHERE p.statut = 'gagne'
            GROUP BY p.id, p.nom_equipe, p.temps_secondes
            ORDER BY p.temps_secondes ASC, nb_essais ASC, p.id ASC
            LIMIT :limite";

    $requete = $pdo->prepare($sql);
    $requete->bindValue('limite', max(1, $limite), PDO::PARAM_INT);
    $requete->execute();

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Toutes les parties, les plus récentes d'abord, avec leur nombre d'essais
 * (espace animateur).
 */
function recupererToutesLesParties(PDO $pdo): array
{
    $sql = "SELECT
                p.id,
                p.nom_equipe,
                p.statut,
                p.combinaison_secrete,
                p.date_debut,
                p.date_fin,
                p.temps_secondes,
                COUNT(t.id) AS nb_essais
            FROM parties p
            LEFT JOIN tentatives t ON t.id_partie = p.id
            GROUP BY p.id, p.nom_equipe, p.statut, p.combinaison_secrete,
                     p.date_debut, p.date_fin, p.temps_secondes
            ORDER BY p.date_debut DESC, p.id DESC";

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Supprime toutes les parties et tous les essais (entre deux sessions).
 */
function reinitialiserToutesLesParties(PDO $pdo): bool
{
    // DELETE (et non TRUNCATE) : compatible avec la clé étrangère et utilisable en transaction.
    try {
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM tentatives');
        $pdo->exec('DELETE FROM parties');
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }

    // Repartir des numéros 1, 2, 3...
    $pdo->exec('ALTER TABLE tentatives AUTO_INCREMENT = 1');
    $pdo->exec('ALTER TABLE parties AUTO_INCREMENT = 1');

    return true;
}

/* =========================================================
 *  Petits utilitaires d'affichage et de sécurité
 * ========================================================= */

/**
 * Convertit des secondes en texte lisible : 125 -> "2 min 05 s"
 */
function formaterTemps(int $secondes): string
{
    $minutes = intdiv($secondes, 60);
    $reste   = $secondes % 60;

    if ($minutes === 0) {
        return $reste . ' s';
    }
    return sprintf('%d min %02d s', $minutes, $reste);
}

/**
 * HTML d'un badge coloré (couleur lue dans la table badges).
 * La lettre affichée est l'initiale de la couleur (R, B, J, V...).
 *
 * @param array|null $badge Ligne de la table badges (null = badge inconnu)
 * @param string $classes Classes CSS en plus (ex. 'badge-petit')
 */
function afficherBadge(?array $badge, string $classes = ''): string
{
    if ($badge === null) {
        return '<span class="badge ' . htmlspecialchars($classes) . '" title="Badge inconnu">?</span>';
    }

    $mots   = preg_split('/\s+/', trim((string) $badge['nom']));
    $lettre = mb_strtoupper(mb_substr((string) end($mots), 0, 1));

    return '<span class="badge ' . htmlspecialchars($classes) . '"'
         . ' style="--couleur-badge: ' . htmlspecialchars($badge['couleur']) . '"'
         . ' title="' . htmlspecialchars($badge['nom']) . '">'
         . htmlspecialchars($lettre) . '</span>';
}

/**
 * Jeton anti-CSRF stocké en session (protège les formulaires POST).
 */
function jetonCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function verifierJetonCsrf(?string $jeton): bool
{
    return is_string($jeton) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $jeton);
}
