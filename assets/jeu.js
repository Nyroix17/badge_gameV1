/* =========================================================
 *  Simulation du lecteur de badges (côté navigateur)
 =RESPONSABLE = Malick
 *  - un clic (ou une touche 1/2/3/4, ou A/B/C/D) = un badge présenté
 *  - Retour arrière : retire le dernier badge ; Échap : recommence
 *  - après le dernier badge, la séquence est envoyée au serveur PHP
 *  Le code secret n'est JAMAIS connu du navigateur.
 * ========================================================= */
(function () {
    'use strict';

    var formulaire = document.getElementById('form-proposition');
    if (!formulaire) {
        return; // partie terminée : rien à simuler
    }

    var taille       = parseInt(formulaire.dataset.taille, 10) || 4;
    var champ        = document.getElementById('proposition');
    var zoneSequence = document.getElementById('sequence');
    var boutonEffacer = document.getElementById('bouton-effacer');
    var boutonsBadges = Array.prototype.slice.call(formulaire.querySelectorAll('.lecteur button.badge'));
    var sequence     = [];
    var envoiEnCours = false;

    // JavaScript actif : on masque la saisie manuelle
    document.getElementById('saisie-manuelle').hidden = true;

    function afficher() {
        zoneSequence.innerHTML = '';

        for (var i = 0; i < taille; i++) {
            var case_ = document.createElement('span');
            if (i < sequence.length) {
                case_.className = 'badge badge-' + sequence[i];
                case_.textContent = sequence[i];
            } else {
                case_.className = 'badge emplacement';
                case_.textContent = i + 1;
            }
            zoneSequence.appendChild(case_);
        }

        boutonsBadges.forEach(function (bouton) {
            var dejaPasse = sequence.indexOf(bouton.dataset.code) !== -1;
            bouton.disabled = dejaPasse || envoiEnCours;
            bouton.classList.toggle('selectionne', dejaPasse);
        });

        boutonEffacer.disabled = sequence.length === 0 || envoiEnCours;
        champ.value = sequence.join(',');
    }

    function presenterBadge(code) {
        if (envoiEnCours || sequence.length >= taille || sequence.indexOf(code) !== -1) {
            return;
        }

        sequence.push(code);

        if (sequence.length === taille) {
            envoiEnCours = true;
            afficher();
            // Petite pause pour voir le dernier badge avant l'envoi
            setTimeout(function () {
                formulaire.submit();
            }, 600);
            return;
        }

        afficher();
    }

    boutonsBadges.forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            presenterBadge(bouton.dataset.code);
        });
    });

    boutonEffacer.addEventListener('click', function () {
        if (!envoiEnCours) {
            sequence = [];
            afficher();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey || envoiEnCours) {
            return;
        }

        var touche = e.key.toUpperCase();

        if (touche === 'BACKSPACE') {
            sequence.pop();
            afficher();
            e.preventDefault();
            return;
        }
        if (touche === 'ESCAPE') {
            sequence = [];
            afficher();
            return;
        }

        // Touche = code du badge (1, 2, 3, 4...)
        var bouton = boutonsBadges.filter(function (b) {
            return b.dataset.code.toUpperCase() === touche;
        })[0];

        // Ou lettre A, B, C, D... = 1er, 2e, 3e, 4e badge
        if (!bouton && /^[A-Z]$/.test(touche)) {
            bouton = boutonsBadges[touche.charCodeAt(0) - 65];
        }

        if (bouton) {
            presenterBadge(bouton.dataset.code);
        }
    });

    afficher();
})();
