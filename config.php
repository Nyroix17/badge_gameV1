<?php
/* =========================================================
 *  Configuration du Jeu des Badges
 *  À adapter selon votre installation (XAMPP, WAMP, Laragon...)
 * ========================================================= */

// --- Connexion MySQL ---
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'badges_game');
define('DB_USER', 'root');
define('DB_PASS', '');            // XAMPP / WAMP : vide par défaut / MAMP : 'root'

// --- Règles du jeu ---
// Nombre de badges dans l'ordre secret
define('TAILLE_COMBINAISON', 4);

// Nombre maximum de tentatives par partie (0 = illimité)
define('MAX_TENTATIVES', 10);

// --- Espace animateur ---
// Mot de passe de l'espace animateur (admin.php), vérifié côté serveur.
// À changer avant l'intervention. S'il est vide, l'espace animateur reste fermé.
define('ADMIN_PASSWORD', 'ChangeCeMotDePasse123!');

// --- Affichage des erreurs ---
// false : les joueurs voient une page « Oups ! » simple (à garder pendant l'intervention).
// true  : affiche aussi le message technique (pratique pour dépanner).
define('AFFICHER_ERREURS', false);
