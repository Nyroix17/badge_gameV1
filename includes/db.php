<?php
/* =========================================================
 *  Connexion à la base avec PDO (une seule connexion par requête HTTP)
 *  Après inclusion de ce fichier, la variable $pdo est disponible.
 * ========================================================= */

require_once __DIR__ . '/../config.php';

/* ---------------------------------------------------------
 *  Page d'erreur « propre » pour les joueurs et l'animateur.
 *  Le vrai message technique est écrit dans le journal PHP
 *  (WAMP : C:\wamp64\logs\php_error.log) et affiché seulement
 *  si AFFICHER_ERREURS vaut true dans config.php.
 * --------------------------------------------------------- */
if (!function_exists('afficherPageErreur')) {
    function afficherPageErreur(Throwable $e, string $message = 'Une erreur est survenue.'): void
    {
        error_log('[Badges Game] ' . get_class($e) . ' : ' . $e->getMessage()
            . ' dans ' . $e->getFile() . ':' . $e->getLine());

        $details = (defined('AFFICHER_ERREURS') && AFFICHER_ERREURS)
            ? '<pre style="white-space:pre-wrap;text-align:left">' . htmlspecialchars($e->getMessage()) . '</pre>'
            : '';

        if (!headers_sent()) {
            http_response_code(500);
            echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
               . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
               . '<title>Oups — Badges Game</title><link rel="stylesheet" href="assets/style.css"></head>'
               . '<body><main class="contenu">';
        }

        echo '<div class="carte" style="max-width:520px;margin:2rem auto;text-align:center">'
           . '<h1>Oups !</h1>'
           . '<p>' . htmlspecialchars($message) . '</p>'
           . '<p>Prévenez l\'animateur, puis réessayez dans un instant.</p>'
           . '<p><a href="jeu.php">Retour au jeu</a></p>'
           . $details
           . '</div>';

        if (!headers_sent()) {
            echo '</main></body></html>';
        }
        exit;
    }

    // Toute erreur non prévue (requête SQL, table manquante…) passe par ici
    set_exception_handler(function (Throwable $e) {
        afficherPageErreur($e);
    });
}

if (!isset($pdo)) {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        afficherPageErreur($e, 'Le jeu est momentanément indisponible.');
    }
}

/* ---------------------------------------------------------
 *  Installation automatique de la base
 *  - Base vide (sql/base.sql pas encore importé) : on crée
 *    les 3 tables et les badges à partir de sql/base.sql.
 *  - Base d'une ancienne version (badges sans couleur, statut
 *    « en_attente », table administrateurs) : incompatible avec
 *    le cahier des charges, on la recrée. Les anciennes parties
 *    de test sont effacées.
 * --------------------------------------------------------- */
if (!function_exists('installerBaseSiBesoin')) {
    function executerScriptSql(PDO $pdo, string $fichier): void
    {
        $script = (string) file_get_contents($fichier);

        foreach (preg_split('/;\s*(\r?\n|$)/', $script) as $instruction) {
            // On retire les commentaires « -- » et on ignore CREATE DATABASE / USE
            $instruction = trim(preg_replace('/^\s*--.*$/m', '', $instruction));
            if ($instruction === '' || preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $instruction)) {
                continue;
            }
            $pdo->exec($instruction);
        }
    }

    function installerBaseSiBesoin(PDO $pdo): void
    {
        try {
            $tables = array_map('strtolower', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));

            $ancienneVersion = in_array('administrateurs', $tables, true)
                || (in_array('badges', $tables, true)
                    && !$pdo->query("SHOW COLUMNS FROM badges LIKE 'couleur'")->fetch())
                || (in_array('parties', $tables, true)
                    && !$pdo->query("SHOW COLUMNS FROM parties LIKE 'code_epreuve'")->fetch());

            if ($ancienneVersion) {
                $pdo->exec('DROP TABLE IF EXISTS tentatives, parties, badges, administrateurs');
                error_log('[Badges Game] Ancienne base détectée : tables recréées selon sql/base.sql');
                $tables = [];
            }

            if (array_diff(['badges', 'parties', 'tentatives'], $tables)) {
                executerScriptSql($pdo, __DIR__ . '/../sql/base.sql');
            }
        } catch (PDOException $e) {
            // Droits insuffisants... : la suite affichera l'erreur
            error_log('[Badges Game] Installation de la base impossible : ' . $e->getMessage());
        }
    }

    installerBaseSiBesoin($pdo);
}
