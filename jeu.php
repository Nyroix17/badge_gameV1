<?php
/* =========================================================
 *  FICHIER : jeu.php
 *  RESPONSABLE : Malick (Interface de jeu)
 *  Page de jeu :
 *   1. l'équipe saisit son nom et lance une partie ;
 *   2. elle présente les badges un par un (clic, assets/jeu.js) ;
 *   3. le serveur renvoie le nombre de badges bien placés ;
 *   4. à 4/4 : victoire, date de fin et temps total enregistrés.
 *  Règle de sécurité : la combinaison secrète reste côté serveur
 *  (session + base). Elle n'est jamais envoyée au navigateur.
 * ========================================================= */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/fonctions.php';

demarrerSession();

$badges      = recupererTousLesBadges($pdo);
$codes       = array_map(fn($b) => (string) $b['code_badge'], $badges);
$badgesIndex = indexerBadgesParCode($badges);

// Partie de l'équipe (identifiant gardé en session)
$idPartie = (int) ($_SESSION['id_partie'] ?? 0);
$partie   = $idPartie > 0 ? recupererPartie($pdo, $idPartie) : null;

// Partie supprimée (remise à zéro par l'animateur) : on repart de zéro
if ($idPartie > 0 && $partie === null) {
    unset($_SESSION['id_partie'], $_SESSION['combinaison_secrete']);
    $idPartie = 0;
}

// Combinaison secrète : en session (copie de la base)
$secret = [];
if ($partie !== null) {
    $_SESSION['combinaison_secrete'] ??= $partie['combinaison_secrete'];
    $secret = decoderCombinaisonTexte($_SESSION['combinaison_secrete']);
}
$taille = $partie !== null ? count($secret) : TAILLE_COMBINAISON;

/**
 * Transforme la saisie manuelle (« 1,3,2,4 », « 1 3 2 4 », « 1324 » ou des codes)
 * en liste de codes de badges. Les chiffres désignent le 1er, 2e... badge du lecteur.
 */
function lireProposition(string $saisie, array $codes): array
{
    $saisie = trim($saisie);
    $morceaux = preg_match('/[,;\s]/', $saisie)
        ? preg_split('/[\s,;]+/', $saisie, -1, PREG_SPLIT_NO_EMPTY)
        : str_split($saisie);

    return array_map(function ($morceau) use ($codes) {
        if (ctype_digit($morceau) && isset($codes[(int) $morceau - 1])) {
            return $codes[(int) $morceau - 1];
        }
        return $morceau;
    }, $morceaux);
}

// ---------- Traitement des formulaires (motif POST → redirection → GET) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verifierJetonCsrf($_POST['csrf'] ?? null)) {
        $_SESSION['flash'] = ['erreur', 'Session expirée, veuillez réessayer.'];

    } elseif ($action === 'lancer_partie' && $partie === null) {
        // 1. Inscription : nom de l'équipe + création de la partie
        $nomEquipe = trim((string) ($_POST['nom_equipe'] ?? ''));
        $longueur  = mb_strlen($nomEquipe);

        if ($longueur < 2 || $longueur > 100) {
            $_SESSION['flash'] = ['erreur', "Le nom d'équipe doit contenir entre 2 et 100 caractères."];
        } else {
            $nouveauSecret = genererCombinaisonSecrete($codes, TAILLE_COMBINAISON);
            $nouvelId      = creerNouvellePartie($pdo, $nomEquipe, $nouveauSecret);

            session_regenerate_id(true);
            $_SESSION['id_partie']           = $nouvelId;
            $_SESSION['combinaison_secrete'] = formaterCombinaisonEnTexte($nouveauSecret);
        }

    } elseif ($action === 'nouvelle_partie') {
        // Partie terminée : une autre équipe peut jouer sur ce poste
        unset($_SESSION['id_partie'], $_SESSION['combinaison_secrete']);

    } elseif ($partie === null || $partie['statut'] !== 'en_cours') {
        $_SESSION['flash'] = ['erreur', 'Cette partie est terminée.'];

    } elseif ($action === 'abandonner') {
        declarerAbandonPartie($pdo, $idPartie);

    } elseif ($action === 'proposer') {
        // 2-3. Essai envoyé au serveur
        $proposition = lireProposition((string) ($_POST['proposition'] ?? ''), $codes);

        if (!estPropositionValide($proposition, $codes, $taille)) {
            $_SESSION['flash'] = ['erreur', "Séquence invalide : passez les $taille badges, chacun une seule fois."];
        } else {
            $nbCorrects = compterBadgesCorrects($proposition, $secret);
            enregistrerTentative($pdo, $idPartie, $proposition, $nbCorrects);
            $nbEssais = count(recupererHistoriqueTentatives($pdo, $idPartie));

            if (estCombinaisonGagnante($nbCorrects, $taille)) {
                // 4. Victoire
                declarerVictoirePartie($pdo, $idPartie);
            } elseif (MAX_TENTATIVES > 0 && $nbEssais >= MAX_TENTATIVES) {
                declarerDefaitePartie($pdo, $idPartie);
            } else {
                $pluriel = $nbCorrects > 1 ? 's' : '';
                $_SESSION['flash'] = ['info', "$nbCorrects badge$pluriel bien placé$pluriel sur $taille."];
            }
        }
    }

    header('Location: jeu.php');
    exit;
}

// ---------- Données pour l'affichage ----------
$historique = $partie !== null ? recupererHistoriqueTentatives($pdo, $idPartie) : [];
$nbEssais   = count($historique);
$flash      = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$titre = 'Jeu';
require_once __DIR__ . '/includes/haut.php';
?>

<h1>Escape Game — Épreuve des Badges</h1>

<?php if ($flash !== null): ?>
    <div class="message <?= $flash[0] === 'erreur' ? 'message-erreur' : 'message-succes' ?>" role="status">
        <?= htmlspecialchars($flash[1]) ?>
    </div>
<?php endif; ?>

<?php if ($partie === null): ?>

    <!-- 1. Inscription de l'équipe -->
    <div class="carte">
        <h2>Le principe</h2>
        <p>
            Une machine cache un <strong>ordre secret de <?= TAILLE_COMBINAISON ?> badges</strong>.
            Présentez les badges un par un dans l'ordre de votre choix :
            la machine vous dit seulement <strong>combien sont bien placés</strong>.
            Retrouvez l'ordre exact le plus vite possible !
        </p>
    </div>

    <div class="carte">
        <h2>Lancer une partie</h2>
        <form method="POST" action="jeu.php">
            <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
            <input type="hidden" name="action" value="lancer_partie">

            <label for="nom_equipe">Nom de votre équipe :</label>
            <input type="text" id="nom_equipe" name="nom_equipe"
                   minlength="2" maxlength="100" autocomplete="off" required autofocus>

            <div>
                <button type="submit" class="bouton">Lancer la partie</button>
            </div>
        </form>
        <p class="texte-doux">Le chrono démarre dès le lancement de la partie.</p>
    </div>

<?php else: ?>

    <p>
        Équipe <strong><?= htmlspecialchars($partie['nom_equipe']) ?></strong>
        <span class="texte-doux">— partie n° <?= (int) $partie['id'] ?></span>
    </p>

    <?php if ($partie['statut'] === 'gagne'): ?>

        <div class="message message-succes" role="status">
            <h2>Bravo, ordre secret trouvé !</h2>
            <p>
                Temps : <strong><?= formaterTemps((int) $partie['temps_secondes']) ?></strong>
                en <strong><?= $nbEssais ?> essai<?= $nbEssais > 1 ? 's' : '' ?></strong>.
            </p>
            <a href="classement.php" class="bouton">Voir le classement</a>
        </div>

    <?php elseif ($partie['statut'] === 'perdu' || $partie['statut'] === 'abandon'): ?>

        <div class="message message-erreur" role="status">
            <h2><?= $partie['statut'] === 'perdu' ? 'Partie perdue' : 'Partie abandonnée' ?></h2>
            <p>L'animateur va vous faire passer à la suite de l'escape game.</p>
        </div>

    <?php else: ?>

        <!-- 2. Lecteur de badges simulé -->
        <div class="carte">
            <h2>
                Présentez les <?= $taille ?> badges
                <span class="texte-doux">
                    — essai <?= $nbEssais + 1 ?><?= MAX_TENTATIVES > 0 ? ' / ' . MAX_TENTATIVES : '' ?>
                </span>
            </h2>

            <p class="texte-doux">
                Cliquez sur les badges un par un, dans l'ordre voulu
                (ou touches 1 à <?= count($badges) ?>).
                L'essai est envoyé automatiquement après le <?= $taille ?>e badge.
            </p>

            <form method="POST" action="jeu.php" id="form-proposition" data-taille="<?= $taille ?>">
                <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
                <input type="hidden" name="action" value="proposer">

                <!-- Les badges disponibles -->
                <div class="rangee-badges lecteur">
                    <?php foreach ($badges as $i => $badge): ?>
                        <?php $mots = preg_split('/\s+/', trim($badge['nom'])); ?>
                        <button type="button"
                                class="badge"
                                style="--couleur-badge: <?= htmlspecialchars($badge['couleur']) ?>"
                                data-code="<?= htmlspecialchars($badge['code_badge']) ?>"
                                data-couleur="<?= htmlspecialchars($badge['couleur']) ?>"
                                data-lettre="<?= htmlspecialchars(mb_strtoupper(mb_substr(end($mots), 0, 1))) ?>"
                                title="<?= htmlspecialchars($badge['nom']) ?> (touche <?= $i + 1 ?>)"
                                aria-label="<?= htmlspecialchars($badge['nom']) ?>">
                            <?= $i + 1 ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- La séquence en cours (remplie par assets/jeu.js) -->
                <div class="rangee-badges sequence" id="sequence" aria-live="polite">
                    <?php for ($i = 0; $i < $taille; $i++): ?>
                        <span class="badge emplacement"><?= $i + 1 ?></span>
                    <?php endfor; ?>
                </div>

                <!-- Saisie manuelle si JavaScript est désactivé (masquée par jeu.js) -->
                <div class="saisie-manuelle" id="saisie-manuelle">
                    <label for="proposition">Numéros des badges dans l'ordre (ex. 1,3,2,4)</label>
                    <input type="text" id="proposition" name="proposition" autocomplete="off">
                    <button type="submit" class="bouton">Valider</button>
                </div>

                <div class="actions">
                    <button type="button" class="bouton bouton-secondaire" id="bouton-effacer">
                        Recommencer la séquence
                    </button>
                </div>
            </form>
        </div>

        <form method="POST" action="jeu.php"
              onsubmit="return confirm('Abandonner la partie ?');">
            <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
            <input type="hidden" name="action" value="abandonner">
            <button type="submit" class="bouton bouton-danger">Abandonner</button>
        </form>

    <?php endif; ?>

    <?php if ($partie['statut'] !== 'en_cours'): ?>
        <form method="POST" action="jeu.php" class="actions">
            <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
            <input type="hidden" name="action" value="nouvelle_partie">
            <button type="submit" class="bouton bouton-secondaire">Nouvelle partie (autre équipe)</button>
        </form>
    <?php endif; ?>

    <!-- 3. Historique des essais -->
    <?php if ($historique): ?>
        <h2 class="titre-section">Historique des essais</h2>
        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Essai</th>
                        <th>Proposition</th>
                        <th class="nombre">Bien placés</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_reverse($historique, true) as $i => $tentative): ?>
                        <tr>
                            <td class="rang">#<?= $i + 1 ?></td>
                            <td>
                                <?php foreach (decoderCombinaisonTexte($tentative['combinaison_proposee']) as $code): ?>
                                    <?= afficherBadge($badgesIndex[$code] ?? null, 'badge-petit') ?>
                                <?php endforeach; ?>
                            </td>
                            <td class="nombre"><?= (int) $tentative['nb_corrects'] ?> / <?= $taille ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/bas.php'; ?>
