# Badges Game — V1

Épreuve « Jeu des Badges » de l'**Antilles CyberEscape (ACE) 2026**, IUT de la Martinique.

L'équipe doit retrouver l'**ordre secret de 4 badges**. Après chaque essai, la machine
indique seulement **combien de badges sont bien placés**.

> Exemple avec le secret `ABCD` :
> - `ACBD` → **2** (A et D sont bien placés)
> - `BCDA` → **0** (aucun badge bien placé)

Dans cette V1, le lecteur de badges est **simulé dans le navigateur** (clic) : aucun
matériel n'est nécessaire. En V2, un Raspberry Pi avec un lecteur RFID RC522 remplacera
le clic, sans changer les pages, la base ni la logique.

## Installation (XAMPP ou WampServer)

1. Copier le dossier `Badges_games` dans `htdocs/` (XAMPP) ou `www/` (WAMP).
2. Démarrer **Apache** et **MySQL**.
3. Importer `sql/base.sql` dans phpMyAdmin (onglet *Importer*).
   Le script crée la base `badges_game`, ses **3 tables** (`badges`, `parties`,
   `tentatives`) et les **4 badges** (rouge, bleu, jaune, vert).
   Il peut être relancé sans erreur.
   *Si vous oubliez cette étape, le jeu crée les tables tout seul au premier chargement.*
4. Ouvrir `http://localhost/Badges_games/` (redirige vers la page de jeu).

Le jeu fonctionne **sans connexion Internet** (aucune ressource externe).

## Configuration (`config.php`)

| Réglage | Rôle |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Connexion MySQL (`root` / mot de passe vide sous XAMPP et WAMP) |
| `ADMIN_PASSWORD` | Mot de passe de l'espace animateur. Par défaut `ChangeCeMotDePasse123!` : **à changer avant l'intervention** |
| `TAILLE_COMBINAISON` | Nombre de badges dans l'ordre secret (4) |
| `MAX_TENTATIVES` | Nombre d'essais maximum par partie (`0` = illimité). Au-delà, la partie est perdue |
| `AFFICHER_ERREURS` | `true` pour afficher le message technique en cas d'erreur (dépannage) |

Pour ajouter des badges (jusqu'à 6), insérer des lignes dans la table `badges`
(`code_badge`, `nom`, `couleur`).

## Règles du jeu et utilisation

L'application compte **3 pages** : **Jouer** (`jeu.php`), **Classement**
(`classement.php`) et **Animateur** (`admin.php`).

### L'équipe (`jeu.php`)
1. Saisit le **nom de son équipe** et clique sur *Lancer la partie* : le chrono démarre.
2. Présente les badges **un par un** en cliquant dessus (ou touches `1` à `4`,
   `Retour arrière` pour retirer le dernier, `Échap` pour recommencer).
   L'essai part automatiquement après le 4e badge.
3. Lit le nombre de badges **bien placés** et consulte l'**historique** de ses essais.
4. À **4/4**, la partie est gagnée : le temps total s'affiche et l'équipe entre au classement.

La combinaison secrète reste côté serveur (session + base) : elle n'est jamais envoyée
au navigateur.

### Le classement (`classement.php`)
Top 10 des équipes gagnantes, trié par **temps**, puis par **nombre d'essais**.

### L'animateur (`admin.php`)
Accessible avec le mot de passe `ADMIN_PASSWORD`, vérifié côté serveur.
- Statistiques et parties récentes, **avec leur code secret** (pour aider une équipe bloquée).
- **Déclarer perdue (Lose)** une partie en cours : l'équipe passe à la suite de l'escape game.
- **Tout remettre à zéro** entre deux sessions (supprime parties et essais).

## Base de données (`sql/base.sql`)

| Table | Colonnes |
|---|---|
| `badges` | `id`, `code_badge` (unique, ex. `BADGE_ROUGE`, plus tard l'UID RFID), `nom`, `couleur` |
| `parties` | `id`, `nom_equipe`, `combinaison_secrete`, `statut` (`en_cours`, `gagne`, `perdu`, `abandon`), `date_debut`, `date_fin`, `temps_secondes`, `code_epreuve` (V2) |
| `tentatives` | `id`, `id_partie` (clé étrangère, `ON DELETE CASCADE`), `combinaison_proposee`, `nb_corrects` (0 à 4), `date_tentative` |

## Organisation du code

| Fichier | Rôle | Responsable |
|---|---|---|
| `admin.php` | Espace animateur (statistiques, codes secrets, Lose, remise à zéro) | Anthony AKKARI |
| `README.md` | Documentation (installation, configuration, règles) | Anthony AKKARI |
| `includes/auth.php` | Vérification du mot de passe de l'animateur | Anthony AKKARI |
| `index.php` | Entrée du site, redirige vers le jeu | Anthony AKKARI |
| `deconnexion.php` | Déconnexion de l'animateur | Anthony AKKARI |
| `sql/base.sql` | Création de la base, des 3 tables et des badges | Anthony AIT-OUARET |
| `includes/db.php` | Connexion à la base (PDO) | Anthony AIT-OUARET |
| `config.php` | Réglages (MySQL, mot de passe animateur, règles) | Anthony AIT-OUARET |
| `includes/logique.php` | Tirage, comptage des bien placés, victoire | Jeffrey |
| `tests/test_logique.php` | Tests de la logique | Jeffrey |
| `includes/fonctions.php` | Requêtes SQL et fonctions métier | Christophe |
| `jeu.php` | Page de jeu | Malick |
| `assets/jeu.js` | Simulation du lecteur de badges (clic) | Malick |
| `classement.php` | Classement des équipes gagnantes | Kingston |
| `includes/haut.php`, `includes/bas.php` | En-tête/menu et pied de page | Kingston |
| `assets/style.css` | Design | Kingston |

## Tests

```bash
php tests/test_logique.php
```

Vérifie le comptage des badges bien placés (ACBD → 2, BCDA → 0), la victoire,
le tirage de 4 badges distincts et la validation des propositions.
