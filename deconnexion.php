<?php
/* =========================================================
 *  Déconnexion de l'animateur, puis retour à l'espace animateur.
 *  (La partie d'une équipe jouant sur le même poste n'est pas touchée.)
 * ========================================================= */
require_once __DIR__ . '/includes/auth.php';

deconnecterAdmin();

header('Location: admin.php');
exit;
