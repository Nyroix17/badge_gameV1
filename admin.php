<?php
/* =========================================================
 *  FICHIER : admin.php
 *  RESPONSABLE : Anthony AKKARI (Chef de projet)
 *  Espace animateur, protégé par mot de passe (vérifié côté serveur) :
 *   - statistiques et parties récentes avec leur code secret
 *     (pour aider une équipe bloquée) ;
 *   - déclarer une partie perdue (Lose) pour faire passer l'équipe à la suite ;
 *   - réinitialiser toutes les parties entre deux sessions.
 * ========================================================= */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/fonctions.php';

demarrerSession();

// ---------- Actions (POST → redirection → GET) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'connexion') {
        // Vérification du mot de passe côté serveur
        if (!connecterAdmin((string) ($_POST['mot_de_passe'] ?? ''))) {
            $_SESSION['flash'] = ['erreur', 'Mot de passe incorrect.'];
        }

    } elseif (!estAdmin()) {
        // Toute autre action exige d'être connecté
        $_SESSION['flash'] = ['erreur', 'Accès réservé à l\'animateur.'];

    } elseif (!verifierJetonCsrf($_POST['csrf'] ?? null)) {
        $_SESSION['flash'] = ['erreur', 'Session expirée, veuillez réessayer.'];

    } elseif ($action === 'declarer_perdue') {
        $idPartie = (int) ($_POST['id_partie'] ?? 0);
        $_SESSION['flash'] = declarerDefaitePartie($pdo, $idPartie)
            ? ['succes', "La partie n° $idPartie est enregistrée comme perdue (Lose)."]
            : ['erreur', "La partie n° $idPartie n'était pas en cours."];

    } elseif ($action === 'reinitialiser') {
        $_SESSION['flash'] = reinitialiserToutesLesParties($pdo)
            ? ['succes', 'Toutes les parties et tous les essais ont été supprimés.']
            : ['erreur', 'La remise à zéro a échoué.'];

    }

    header('Location: admin.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$titre = 'Espace animateur';

// ---------- Non connecté : formulaire de mot de passe ----------
if (!estAdmin()) {
    require __DIR__ . '/includes/haut.php';
    ?>
    <h1>Espace animateur</h1>

    <div class="carte">
        <h2>Connexion</h2>

        <?php if ($flash !== null): ?>
            <div class="message message-erreur" role="alert"><?= htmlspecialchars($flash[1]) ?></div>
        <?php endif; ?>

        <?php if (ADMIN_PASSWORD === ''): ?>
            <p>Aucun mot de passe n'est défini : renseignez <code>ADMIN_PASSWORD</code> dans <code>config.php</code>.</p>
        <?php else: ?>
            <form method="POST" action="admin.php">
                <input type="hidden" name="action" value="connexion">
                <label for="mot_de_passe">Mot de passe :</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe"
                       autocomplete="current-password" required autofocus>
                <div>
                    <button type="submit" class="bouton">Se connecter</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/includes/bas.php';
    exit;
}

// ---------- Connecté : données ----------
$parties     = recupererToutesLesParties($pdo);
$badgesIndex = indexerBadgesParCode(recupererTousLesBadges($pdo));

$nbParties = count($parties);
$nbEnCours = count(array_filter($parties, fn($p) => $p['statut'] === 'en_cours'));
$gagnees   = array_filter($parties, fn($p) => $p['statut'] === 'gagne');
$nbGagnees = count($gagnees);
$nbPerdues = count(array_filter($parties, fn($p) => in_array($p['statut'], ['perdu', 'abandon'], true)));
$meilleurTemps = $gagnees ? min(array_map(fn($p) => (int) $p['temps_secondes'], $gagnees)) : null;

$libellesStatut = [
    'en_cours' => 'En cours',
    'gagne'    => 'Gagnée',
    'perdu'    => 'Perdue (Lose)',
    'abandon'  => 'Abandonnée',
];

require __DIR__ . '/includes/haut.php';
?>

<h1>Espace animateur</h1>

<?php if ($flash !== null): ?>
    <div class="message <?= $flash[0] === 'erreur' ? 'message-erreur' : 'message-succes' ?>" role="status">
        <?= htmlspecialchars($flash[1]) ?>
    </div>
<?php endif; ?>

<div class="statistiques">
    <div class="carte"><span class="chiffre"><?= $nbParties ?></span> partie<?= $nbParties > 1 ? 's' : '' ?></div>
    <div class="carte"><span class="chiffre"><?= $nbEnCours ?></span> en cours</div>
    <div class="carte"><span class="chiffre"><?= $nbGagnees ?></span> gagnée<?= $nbGagnees > 1 ? 's' : '' ?></div>
    <div class="carte"><span class="chiffre"><?= $nbPerdues ?></span> perdue<?= $nbPerdues > 1 ? 's' : '' ?></div>
    <div class="carte">
        <span class="chiffre"><?= $meilleurTemps !== null ? formaterTemps($meilleurTemps) : '—' ?></span>
        meilleur temps
    </div>
</div>

<h2 class="titre-section">Parties récentes</h2>

<?php if (empty($parties)): ?>
    <div class="carte vide"><p>Aucune partie pour le moment. Les équipes lancent leur partie depuis la page Jouer.</p></div>
<?php else: ?>
    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Équipe</th>
                    <th>Statut</th>
                    <th>Code secret</th>
                    <th class="nombre">Essais</th>
                    <th class="nombre">Temps</th>
                    <th>Début</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($parties as $partie): ?>
                    <tr>
                        <td class="rang"><?= (int) $partie['id'] ?></td>
                        <td><?= htmlspecialchars($partie['nom_equipe']) ?></td>
                        <td><?= htmlspecialchars($libellesStatut[$partie['statut']] ?? $partie['statut']) ?></td>
                        <td class="code-secret">
                            <?php foreach (decoderCombinaisonTexte($partie['combinaison_secrete']) as $code): ?>
                                <?= afficherBadge($badgesIndex[$code] ?? null, 'badge-petit') ?>
                            <?php endforeach; ?>
                        </td>
                        <td class="nombre"><?= (int) $partie['nb_essais'] ?></td>
                        <td class="nombre">
                            <?= $partie['temps_secondes'] !== null ? formaterTemps((int) $partie['temps_secondes']) : '—' ?>
                        </td>
                        <td><?= htmlspecialchars(date('d/m H:i', strtotime($partie['date_debut']))) ?></td>
                        <td>
                            <?php if ($partie['statut'] === 'en_cours'): ?>
                                <form method="POST" action="admin.php"
                                      onsubmit="return confirm('Enregistrer cette partie comme perdue (Lose) ?');">
                                    <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
                                    <input type="hidden" name="action" value="declarer_perdue">
                                    <input type="hidden" name="id_partie" value="<?= (int) $partie['id'] ?>">
                                    <button type="submit" class="bouton bouton-secondaire bouton-petit">Déclarer perdue (Lose)</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<div class="carte zone-danger">
    <h2>Remise à zéro</h2>
    <p>Supprime toutes les parties et tous les essais (à faire entre deux sessions). Irréversible.</p>
    <form method="POST" action="admin.php"
          onsubmit="return confirm('Supprimer définitivement toutes les parties ?');">
        <input type="hidden" name="csrf" value="<?= jetonCsrf() ?>">
        <input type="hidden" name="action" value="reinitialiser">
        <button type="submit" class="bouton bouton-danger">Tout remettre à zéro</button>
    </form>
</div>

<?php require __DIR__ . '/includes/bas.php'; ?>
