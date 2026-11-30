/* =========================================================
 *  FICHIER : assets/jeu.js (JavaScript natif ES6, sans bibliothèque)
 *  RESPONSABLE : Malick (Interface de jeu)
 *  Simulation du lecteur de badges (V1, sans matériel) :
 *  - un clic (ou une touche 1/2/3/4, ou A/B/C/D) = un badge présenté
 *    (1 ou A = 1er badge du lecteur, 2 ou B = 2e badge...)
 *  - Retour arrière : retire le dernier badge ; Échap : recommence
 *  - après le dernier badge, l'essai est envoyé au serveur PHP
 *  Le code secret n'est JAMAIS connu du navigateur.
 * ========================================================= */
(() => {
    'use strict';

    const formulaire = document.getElementById('form-proposition');
    if (!formulaire) {
        return; // pas de partie en cours : rien à simuler
    }

    const taille        = Number.parseInt(formulaire.dataset.taille, 10) || 4;
    const champ         = document.getElementById('proposition');
    const zoneSequence  = document.getElementById('sequence');
    const boutonEffacer = document.getElementById('bouton-effacer');
    const boutonsBadges = [...formulaire.querySelectorAll('.lecteur button.badge')];

    let sequence     = [];
    let envoiEnCours = false;

    // JavaScript actif : on masque la saisie manuelle
    document.getElementById('saisie-manuelle').hidden = true;

    const boutonDuCode = (code) => boutonsBadges.find((b) => b.dataset.code === code);

    const afficher = () => {
        zoneSequence.innerHTML = '';

        for (let i = 0; i < taille; i++) {
            const caseBadge = document.createElement('span');

            if (i < sequence.length) {
                const bouton = boutonDuCode(sequence[i]);
                caseBadge.className = 'badge';
                caseBadge.style.setProperty('--couleur-badge', bouton.dataset.couleur);
                caseBadge.textContent = bouton.dataset.lettre;
                caseBadge.title = bouton.getAttribute('aria-label');
            } else {
                caseBadge.className = 'badge emplacement';
                caseBadge.textContent = String(i + 1);
            }
            zoneSequence.appendChild(caseBadge);
        }

        boutonsBadges.forEach((bouton) => {
            const dejaPresente = sequence.includes(bouton.dataset.code);
            bouton.disabled = dejaPresente || envoiEnCours;
            bouton.classList.toggle('selectionne', dejaPresente);
        });

        boutonEffacer.disabled = sequence.length === 0 || envoiEnCours;
        champ.value = sequence.join(','); // codes des badges, ex. BADGE_ROUGE,BADGE_BLEU,...
    };

    const presenterBadge = (code) => {
        if (envoiEnCours || sequence.length >= taille || sequence.includes(code)) {
            return;
        }

        sequence.push(code);

        if (sequence.length === taille) {
            envoiEnCours = true;
            afficher();
            // Petite pause pour voir le dernier badge avant l'envoi
            setTimeout(() => formulaire.submit(), 600);
            return;
        }

        afficher();
    };

    boutonsBadges.forEach((bouton) => {
        bouton.addEventListener('click', () => presenterBadge(bouton.dataset.code));
    });

    boutonEffacer.addEventListener('click', () => {
        if (!envoiEnCours) {
            sequence = [];
            afficher();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey || envoiEnCours) {
            return;
        }

        const touche = e.key.toUpperCase();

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

        // Touche 1, 2, 3... ou A, B, C... = 1er, 2e, 3e badge du lecteur
        let bouton = null;
        if (/^[1-9]$/.test(touche)) {
            bouton = boutonsBadges[Number(touche) - 1];
        } else if (/^[A-Z]$/.test(touche)) {
            bouton = boutonsBadges[touche.charCodeAt(0) - 65];
        }

        if (bouton) {
            presenterBadge(bouton.dataset.code);
        }
    });

    afficher();
})();
