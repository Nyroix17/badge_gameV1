<?php
/* =========================================================
Malick
 *  Page de jeu : l'équipe retrouve l'ordre secret des badges.
 *  - le secret reste côté serveur (base), il n'est JAMAIS affiché ici
 *  - jeu.js envoie la proposition (ex. "3,1,4,2") dans le champ caché
 * ========================================================= */

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/logique.php';
require_once __DIR__ . '/includes/fonctions.php';
require_once __DIR__ . '/includes/auth.php';

// Seule une équipe connectée peut jouer
verifierJoueur();

$idPartie = (int) ($_SESSION['id_partie'] ?? 0);
$partie   = recupererPartie($pdo, $idPartie);

// La partie a été supprimée (remise à zéro par l'animateur) : retour à l'accueil
if ($partie === null) {
    $_SESSION = [];
    header('Location: index.php?type=joueur');
    exit;
}

$badges    = recupererTousLesBadges($pdo);
$codes     = array_map(fn($b) => (string) $b['code_badge'], $badges);
$secret    = decoderCombinaisonTexte($partie['combinaison_secrete']);
$taille    = count($secret);

// ---------- Traitement des formulaires (motif POST → redirection → GET) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verifierJetonCsrf($_POST['csrf'] ?? null)) {
        $_SESSION['flash'] = ['erreur', 'Session expirée, veuillez réessayer.'];
    } elseif ($partie['statut'] !== 'en_cours') {
        $_SESSION['flash'] = ['erreur', 'Cette partie est terminée.'];
    } elseif ($action === 'abandonner') {
        declarerAbandonPartie($pdo, $idPartie);
    } elseif ($action === 'proposer') {
        // Accepte "1,3,2,4", "1 3 2 4" ou "1324"
        $saisie = trim((string) ($_POST['proposition'] ?? ''));
        $proposition = preg_match('/[,;\s]/', $saisie)
            ? preg_split('/[\s,;]+/', $saisie, -1, PREG_SPLIT_NO_EMPTY)
            : str_split($saisie);

        if (!estPropositionValide($proposition, $codes, $taille)) {
            $_SESSION['flash'] = ['erreur', "Séquence invalide : passez les $taille badges, chacun une seule fois."];
        } else {
            $nbCorrects = compterBadgesCorrects($proposition, $secret);
            enregistrerTentative($pdo, $idPartie, $proposition, $nbCorrects);
            $nbEssais = count(recupererHistoriqueTentatives($pdo, $idPartie));

            if (estCombinaisonGagnante($nbCorrects, $taille)) {
                declarerVictoirePartie($pdo, $idPartie);
            } elseif (MAX_TENTATIVES > 0 && $nbEssais >= MAX_TENTATIVES) {
                declarerAbandonPartie($pdo, $idPartie);
            } else {
                $pluriel = $nbCorrects > 1 ? 's' : '';
                $_SESSION['flash'] = ['info', "$nbCorrects badge$pluriel à la bonne position."];
            }
        }
    }

    header('Location: jeu.php');
    exit;
}

// ---------- Données pour l'affichage ----------
$historique = recupererHistoriqueTentatives($pdo, $idPartie);
$nbEssais   = count($historique);
$flash      = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$titre = 'Épreuve';
require_once __DIR__ . '/includes/haut.php';
?>

<h1>Interface de décryptage des badges</h1>

<p>
    Équipe <strong><?= htmlspecialchars($partie['nom_equipe']) ?></strong>
    — numéro d'équipe <strong>#<?= (int) $partie['id'] ?></strong>
    <span class="texte-doux">(pour reprendre la partie depuis un autre appareil)</span>
</p>

<?php if ($partie['statut'] === 'gagne'): ?>

    <div class="message message-succes" role="status">
        <h2>Bravo, ordre secret trouvé !</h2>
        <p>
            En <strong><?= formaterTemps((int) $partie['temps_secondes']) ?></strong>
            et <strong><?= $nbEssais ?> essai<?= $nbEssais > 1 ? 's' : '' ?></strong>.
        </p>
        <a href="classement.php" class="bouton">Voir le classement</a>
        <a href="deconnexion.php" class="bouton bouton-secondaire">Se déconnecter</a>
    </div>

<?php elseif ($partie['statut'] === 'abandon'): ?>

    <div class="message message-erreur" role="status">
        <h2>Partie terminée</h2>
        <p>L'ordre secret était :</p>
        <div class="rangee-badges rangee-gauche">
            <?php foreach ($secret as $code): ?>
                <span class="badge badge-<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></span>
            <?php endforeach; ?>
        </div>
        <p><a href="deconnexion.php" class="bouton bouton-secondaire">Se déconnecter</a></p>
    </div>

<?php else: ?>

    <?php if ($flash !== null): ?>
        <div class="message <?= $flash[0] === 'erreur' ? 'message-erreur' : 'message-succes' ?>" role="status">
            <?= htmlspecialchars($flash[1]) ?>
        </div>
    <?php endif; ?>

    <div class="carte">
        <h2>
            Passez les <?= $taille ?> badges
            <span class="texte-doux">
                — essai <?= $nbEssais + 1 ?><?= MAX_TENTATIVES > 0 ? ' / ' . MAX_TENTATIVES : '' ?>
            </span>
        </h2>

        <p class="texte-doux">
            Cliquez sur les badges dans l'ordre voulu (ou touches <?= implode(', ', $codes) ?>).
            La séquence est envoyée automatiquement après le <?= $taille ?>e badge.
        </p>

        <form method="POST" action="jeu.php" id="form-proposition"
              data-taille="<?= $taille ?>">
            <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
            <input type="hidden" name="action" value="proposer">

            <!-- Le lecteur : les badges disponibles -->
            <div class="rangee-badges lecteur">
                <?php foreach ($badges as $badge): ?>
                    <button type="button"
                            class="badge badge-<?= htmlspecialchars($badge['code_badge']) ?>"
                            data-code="<?= htmlspecialchars($badge['code_badge']) ?>"
                            aria-label="<?= htmlspecialchars($badge['nom']) ?>">
                        <?= htmlspecialchars($badge['code_badge']) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- La séquence en cours de saisie (remplie par assets/jeu.js) -->
            <div class="rangee-badges sequence" id="sequence" aria-live="polite">
                <?php for ($i = 0; $i < $taille; $i++): ?>
                    <span class="badge emplacement"><?= $i + 1 ?></span>
                <?php endfor; ?>
            </div>

            <!-- Saisie manuelle si JavaScript est désactivé (masquée par jeu.js) -->
            <div class="saisie-manuelle" id="saisie-manuelle">
                <label for="proposition">Séquence (ex. 1,3,2,4)</label>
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
          onsubmit="return confirm('Abandonner et afficher la solution ?');">
        <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
        <input type="hidden" name="action" value="abandonner">
        <button type="submit" class="bouton bouton-danger">Abandonner</button>
    </form>

<?php endif; ?>

<?php if ($historique): ?>
    <h2 class="titre-section">Historique des essais</h2>
    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Essai</th>
                    <th>Séquence</th>
                    <th class="nombre">Bien placés</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_reverse($historique, true) as $i => $tentative): ?>
                    <tr>
                        <td class="rang">#<?= $i + 1 ?></td>
                        <td>
                            <?php foreach (decoderCombinaisonTexte($tentative['combinaison_proposee']) as $code): ?>
                                <span class="badge badge-petit badge-<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td class="nombre"><?= (int) $tentative['nb_corrects'] ?> / <?= $taille ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/bas.php'; ?>
