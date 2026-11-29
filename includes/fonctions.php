<?php
/**
 * FICHIER : includes/fonctions.php
 * RESPONSABLE : Christophe (Requêtes SQL & Fonctions métiers)
 * DESCRIPTION : Fonctions faisant le lien entre la base de données MySQL ($pdo)
 *               et les pages Web de l'application.
 */

require_once __DIR__ . '/logique.php';

/**
 * Récupère la liste complète des badges disponibles dans la base de données.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @return array Liste associative des badges (id, code_badge, nom[, couleur])
 */
function recupererTousLesBadges(PDO $pdo): array
{
    $requete = $pdo->query('SELECT * FROM badges ORDER BY id ASC');

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Récupère uniquement les codes des badges (ex : ['1', '2', '3', '4']).
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @return array Liste des codes de badges sous forme de chaînes
 */
function recupererCodesBadges(PDO $pdo): array
{
    return array_map(
        fn(array $badge) => (string) $badge['code_badge'],
        recupererTousLesBadges($pdo)
    );
}

/**
 * Crée une nouvelle partie locale (sans lien ACE) et renvoie son identifiant.
 * Utile pour les tests locaux ou un lancement autonome hors site ACE.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param string $nomEquipe Nom de l'équipe
 * @param array $combinaisonSecrete Tableau des codes de la combinaison secrète générée
 * @param string $statut Statut initial ('en_cours' ou 'en_attente')
 * @return int Identifiant de la partie créée
 */
function creerNouvellePartie(
    PDO $pdo,
    string $nomEquipe,
    array $combinaisonSecrete,
    string $statut = 'en_cours'
): int {
    if (!in_array($statut, ['en_attente', 'en_cours'], true)) {
        $statut = 'en_cours';
    }

    $sql = 'INSERT INTO parties (nom_equipe, combinaison_secrete, statut, date_debut)
            VALUES (:nom_equipe, :combinaison, :statut, NOW())';

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'nom_equipe'  => mb_substr(trim($nomEquipe), 0, 100),
        'combinaison' => formaterCombinaisonEnTexte($combinaisonSecrete),
        'statut'      => $statut,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Récupère la partie d'une équipe ACE (une seule partie par équipe).
 *
 * @param PDO $pdo Instance de connexion à la BDD du jeu
 * @param string $idEquipeAce Identifiant (UUID) de l'équipe sur le site ACE
 * @return array|null La partie, ou null si l'équipe n'a pas encore joué
 */
function recupererPartieParEquipeAce(PDO $pdo, string $idEquipeAce): ?array
{
    $requete = $pdo->prepare('SELECT * FROM parties WHERE id_equipe_ace = :id LIMIT 1');
    $requete->execute(['id' => $idEquipeAce]);
    $partie = $requete->fetch(PDO::FETCH_ASSOC);

    return $partie ?: null;
}

/**
 * Crée la partie d'une équipe ACE à sa première connexion :
 * ordre secret tiré au sort, statut « en_cours », chrono lancé maintenant.
 * Si l'équipe a déjà une partie (deux appareils en même temps), on renvoie celle-là.
 *
 * @param PDO $pdo Instance de connexion à la BDD du jeu
 * @param string $idEquipeAce Identifiant (UUID) de l'équipe sur le site ACE
 * @param string $nomEquipe Nom de l'équipe sur le site ACE
 * @param array $combinaisonSecrete Tableau des codes de la combinaison secrète générée
 * @return array La partie de l'équipe
 */
function creerPartiePourEquipeAce(PDO $pdo, string $idEquipeAce, string $nomEquipe, array $combinaisonSecrete): array
{
    $sql = "INSERT INTO parties (id_equipe_ace, nom_equipe, combinaison_secrete, statut, date_debut)
            VALUES (:id_equipe_ace, :nom_equipe, :combinaison, 'en_cours', NOW())";

    try {
        $requete = $pdo->prepare($sql);
        $requete->execute([
            'id_equipe_ace' => $idEquipeAce,
            'nom_equipe'    => mb_substr(trim($nomEquipe), 0, 100),
            'combinaison'   => formaterCombinaisonEnTexte($combinaisonSecrete),
        ]);
    } catch (PDOException $e) {
        // 23000 = doublon : l'équipe vient d'être créée depuis un autre appareil
        if ($e->getCode() !== '23000') {
            throw $e;
        }
    }

    return recupererPartieParEquipeAce($pdo, $idEquipeAce);
}

/**
 * Récupère les informations d'une partie à partir de son ID.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie en cours
 * @return array|null Tableau associatif contenant les infos de la partie, ou null si introuvable
 */
function recupererPartie(PDO $pdo, int $idPartie): ?array
{
    $sql = 'SELECT * FROM parties WHERE id = :id';

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'id' => $idPartie,
    ]);

    $partie = $requete->fetch(PDO::FETCH_ASSOC);

    return $partie ?: null;
}

/**
 * Démarre une partie à la première connexion de l'équipe :
 * statut « en_cours » et chrono remis à l'heure actuelle.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie
 * @return bool True si la partie est bien passée de 'en_attente' à 'en_cours'
 */
function demarrerPartie(PDO $pdo, int $idPartie): bool
{
    $requete = $pdo->prepare(
        "UPDATE parties SET statut = 'en_cours', date_debut = NOW()
         WHERE id = :id AND statut = 'en_attente'"
    );
    $requete->execute(['id' => $idPartie]);

    return $requete->rowCount() === 1;
}

/**
 * Enregistre une tentative d'équipe dans la table `tentatives`.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie en cours
 * @param array $proposition Tableau ordonné des codes de badges testés par le joueur
 * @param int $nbCorrects Nombre de badges bien placés calculé par compterBadgesCorrects()
 * @return bool True si l'insertion a réussi, False sinon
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
 * Récupère la liste de toutes les tentatives effectuées lors d'une partie.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie en cours
 * @return array Liste des tentatives (du premier au dernier essai)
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
 * Compte le nombre de tentatives déjà enregistrées pour une partie.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie
 * @return int Nombre d'essais
 */
function compterTentatives(PDO $pdo, int $idPartie): int
{
    $requete = $pdo->prepare('SELECT COUNT(*) FROM tentatives WHERE id_partie = :id_partie');
    $requete->execute(['id_partie' => $idPartie]);

    return (int) $requete->fetchColumn();
}

/**
 * Clôture une partie lorsque l'équipe a trouvé la bonne combinaison.
 * Met le statut à 'gagne', enregistre date_fin et calcule temps_secondes.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie gagnée
 * @return bool True si la mise à jour a réussi
 */
function declarerVictoirePartie(PDO $pdo, int $idPartie): bool
{
    return terminerPartie($pdo, $idPartie, 'gagne');
}

/**
 * Clôture une partie perdue (abandon, bouton « Terminer » animateur ou max d'essais atteint).
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie
 * @return bool True si la mise à jour a réussi
 */
function declarerAbandonPartie(PDO $pdo, int $idPartie): bool
{
    return terminerPartie($pdo, $idPartie, 'abandon');
}

/**
 * Passe une partie « en_attente » ou « en_cours » au statut donné et calcule sa durée.
 * La condition sur le statut évite de clôturer deux fois la même partie.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $idPartie Identifiant de la partie
 * @param string $statut Statut final ('gagne' ou 'abandon')
 * @return bool True si une partie a bien été clôturée
 */
function terminerPartie(PDO $pdo, int $idPartie, string $statut): bool
{
    $sql = "UPDATE parties
            SET statut = :statut,
                date_fin = NOW(),
                temps_secondes = GREATEST(0, TIMESTAMPDIFF(SECOND, date_debut, NOW()))
            WHERE id = :id AND statut IN ('en_attente', 'en_cours')";

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'statut' => $statut,
        'id'     => $idPartie,
    ]);

    return $requete->rowCount() === 1;
}

/**
 * Récupère le classement des meilleures équipes (parties gagnées).
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @param int $limite Nombre maximum d'équipes à afficher (par défaut 10)
 * @return array Tableau contenant id, nom_equipe, temps_secondes et nb_essais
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
 * Récupère toutes les parties enregistrées dans la BDD.
 * Utilisée notamment par l'espace animateur.
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @return array Liste de toutes les parties (avec leur nombre d'essais)
 */
function recupererToutesLesParties(PDO $pdo): array
{
    $sql = "SELECT
                p.id,
                p.id_equipe_ace,
                p.nom_equipe,
                p.statut,
                p.combinaison_secrete,
                p.date_debut,
                p.date_fin,
                p.temps_secondes,
                COUNT(t.id) AS nb_essais
            FROM parties p
            LEFT JOIN tentatives t ON t.id_partie = p.id
            GROUP BY p.id, p.id_equipe_ace, p.nom_equipe, p.statut, p.combinaison_secrete,
                     p.date_debut, p.date_fin, p.temps_secondes
            ORDER BY p.date_debut DESC, p.id DESC";

    $requete = $pdo->query($sql);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Réinitialise l'historique des parties (réservé à admin.php).
 *
 * @param PDO $pdo Instance de connexion à la BDD
 * @return bool True si la réinitialisation a fonctionné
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

    // Repartir des numéros d'équipe 1, 2, 3... (sans bloquer si le compte SQL n'a pas ALTER)
    try {
        $pdo->exec('ALTER TABLE tentatives AUTO_INCREMENT = 1');
        $pdo->exec('ALTER TABLE parties AUTO_INCREMENT = 1');
    } catch (PDOException $e) {
        error_log('[Badges Game] Impossible de réinitialiser AUTO_INCREMENT : ' . $e->getMessage());
    }

    return true;
}


/* =========================================================
 *  Petits utilitaires d'affichage et de sécurité
 * ========================================================= */

/**
 * Convertit des secondes en texte lisible : 125 -> "2 min 05 s"
 *
 * @param int $secondes Durée en secondes
 * @return string Durée formatée
 */
function formaterTemps(int $secondes): string
{
    $secondes = max(0, $secondes);
    $minutes  = intdiv($secondes, 60);
    $reste    = $secondes % 60;

    if ($minutes === 0) {
        return $reste . ' s';
    }
    return sprintf('%d min %02d s', $minutes, $reste);
}

/**
 * Jeton anti-CSRF stocké en session (protège les formulaires POST sensibles).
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
