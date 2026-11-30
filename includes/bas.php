<?php
/* =========================================================
 *  FICHIER : includes/bas.php
 *  RESPONSABLE : Kingston (Design)
 *  Pied de page commun + chargement de jeu.js (page de jeu uniquement).
 * ========================================================= */

// Animateur connecté ? On lit la session sans la démarrer :
// à ce stade la page est déjà envoyée, session_start() provoquerait une erreur.
$animateurConnecte = session_status() === PHP_SESSION_ACTIVE
    && ($_SESSION['admin'] ?? false) === true;
?>
    </main>
    <footer class="pied">
        <p>Badges Game — Antilles CyberEscape 2026 · IUT de la Martinique</p>
        <?php if ($animateurConnecte): ?>
            <a href="deconnexion.php" class="lien-discret">Déconnexion animateur</a>
        <?php else: ?>
            <a href="admin.php" class="lien-discret">Espace animateur</a>
        <?php endif; ?>
    </footer>

    <?php if (($pageCourante ?? '') === 'jeu.php'): ?>
        <script src="assets/jeu.js"></script>
    <?php endif; ?>
</body>
</html>
