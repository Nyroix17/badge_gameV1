<?php
/**
 * FICHIER : includes/auth.php
 * DESCRIPTION : Protection de l'espace animateur par mot de passe,
 *               vérifié côté serveur (le mot de passe est dans config.php).
 */

require_once __DIR__ . '/../config.php';

function demarrerSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

/**
 * L'animateur est-il connecté ?
 */
function estAdmin(): bool
{
    demarrerSession();

    return ($_SESSION['admin'] ?? false) === true;
}

/**
 * Vérifie le mot de passe saisi et connecte l'animateur s'il est correct.
 * Un mot de passe vide dans config.php ferme l'espace animateur.
 */
function connecterAdmin(string $motDePasse): bool
{
    demarrerSession();

    if (ADMIN_PASSWORD === '' || !hash_equals(ADMIN_PASSWORD, $motDePasse)) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['admin'] = true;

    return true;
}

function deconnecterAdmin(): void
{
    demarrerSession();
    unset($_SESSION['admin']);
}
