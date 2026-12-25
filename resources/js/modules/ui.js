/**
 * Scores - JavaScript principal
 * Gère les interactions dynamiques de l'application
 */

document.addEventListener('DOMContentLoaded', function () {

    // =========================================================
    // Navigation mobile (hamburger menu)
    // =========================================================
    const navbarToggle = document.getElementById('navbarToggle');
    const navbarMenu = document.getElementById('navbarMenu');

    if (navbarToggle && navbarMenu) {
        const setMenu = function (open) {
            navbarMenu.classList.toggle('open', open);
            // Animation du bouton hamburger
            navbarToggle.classList.toggle('active', open);
            navbarToggle.setAttribute('aria-expanded', String(open));
        };

        navbarToggle.addEventListener('click', function () {
            setMenu(!navbarMenu.classList.contains('open'));
        });

        // Fermer le menu en cliquant en dehors ou avec Échap
        document.addEventListener('click', function (e) {
            if (!navbarToggle.contains(e.target) && !navbarMenu.contains(e.target)) {
                setMenu(false);
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && navbarMenu.classList.contains('open')) {
                setMenu(false);
                navbarToggle.focus();
            }
        });
    }

    // =========================================================
    // Sidebar mobile toggle
    // =========================================================
    const sidebar = document.getElementById('sidebar');
    if (sidebar) {
        // Créer le bouton de toggle pour la sidebar sur mobile
        const sidebarToggle = document.createElement('button');
        sidebarToggle.type = 'button';
        sidebarToggle.className = 'sidebar-toggle-btn';
        sidebarToggle.innerHTML = '<span aria-hidden="true">☰</span> Menu';
        sidebarToggle.setAttribute('aria-controls', 'sidebar');
        sidebarToggle.setAttribute('aria-expanded', 'false');
        sidebarToggle.style.cssText = `
            display: none;
            position: fixed;
            bottom: 1rem;
            left: 1rem;
            z-index: 1400;
            padding: 0.625rem 1.25rem;
            background: var(--primary, #4361ee);
            color: white;
            border: none;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(67, 97, 238, 0.4);
        `;
        document.body.appendChild(sidebarToggle);

        // Afficher le bouton uniquement sur mobile
        function checkSidebarToggle() {
            if (window.innerWidth <= 992) {
                sidebarToggle.style.display = 'block';
            } else {
                sidebarToggle.style.display = 'none';
                sidebar.classList.remove('open');
            }
        }
        checkSidebarToggle();
        window.addEventListener('resize', checkSidebarToggle);

        sidebarToggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            sidebarToggle.setAttribute('aria-expanded', String(sidebar.classList.contains('open')));
        });

        // Fermer sidebar en cliquant en dehors
        document.addEventListener('click', function (e) {
            if (window.innerWidth <= 992 &&
                !sidebar.contains(e.target) &&
                !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('open');
                sidebarToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // =========================================================
    // Auto-fermeture des alertes flash
    // =========================================================
    const alerts = document.querySelectorAll('.alert:not(.alert-persistent)');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            alert.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-10px)';
            setTimeout(function () {
                alert.remove();
            }, 300);
        }, 5000);
    });

    // Confirmations (data-confirm) et actions annulables (data-undo) : voir modules/dialog.js

    // =========================================================
    // Formulaire de scores dynamiques (AJAX)
    // =========================================================
    document.querySelectorAll('.score-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();

            const url = this.action;
            // Le bouton émetteur compte (« Enregistrer + manche suivante » envoie next_round=1).
            const formData = new FormData(this, e.submitter || undefined);

            fetch(url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Erreur HTTP: ' + response.status);
                }
                return response.json();
            })
            .then(function (data) {
                if (data.success) {
                    showToast(data.message || 'Scores mis à jour', 'success');
                    // Mettre à jour les totaux si fournis
                    if (data.totals) {
                        Object.keys(data.totals).forEach(function (playerId) {
                            const totalEl = document.getElementById('total-' + playerId);
                            if (totalEl) {
                                totalEl.textContent = data.totals[playerId];
                            }
                        });
                    }
                    // Manche suivante créée : recharger directement sur elle (focus sur sa saisie).
                    if (data.next_round_id) {
                        window.location.hash = 'round-' + data.next_round_id;
                        window.location.reload();
                        return;
                    }
                    // Recharger la page après 1 seconde pour afficher les changements
                    setTimeout(function() {
                        window.location.reload();
                    }, 1000);
                } else {
                    showToast(data.message || 'Erreur lors de la mise à jour', 'danger');
                }
            })
            .catch(function (error) {
                console.error('Erreur:', error);
                showToast('Erreur de connexion', 'danger');
            });
        });
    });

    // =========================================================
    // Champs de joueurs dynamiques (ajout de parties)
    // =========================================================
    const addPlayerBtn = document.getElementById('addPlayerField');
    const playerFieldsContainer = document.getElementById('playerFields');

    if (addPlayerBtn && playerFieldsContainer) {
        addPlayerBtn.addEventListener('click', function () {
            const template = playerFieldsContainer.querySelector('.player-field');
            if (template) {
                const clone = template.cloneNode(true);
                // Réinitialiser les valeurs
                clone.querySelectorAll('select, input').forEach(function (input) {
                    input.value = '';
                });
                playerFieldsContainer.appendChild(clone);
                updateRemoveButtons();
            }
        });

        // Délégation d'événement pour les boutons de suppression
        playerFieldsContainer.addEventListener('click', function (e) {
            if (e.target.closest('.remove-player')) {
                const fields = playerFieldsContainer.querySelectorAll('.player-field');
                if (fields.length > 1) {
                    e.target.closest('.player-field').remove();
                    updateRemoveButtons();
                }
            }
        });

        function updateRemoveButtons() {
            const fields = playerFieldsContainer.querySelectorAll('.player-field');
            fields.forEach(function (field) {
                const removeBtn = field.querySelector('.remove-player');
                if (removeBtn) {
                    removeBtn.style.display = fields.length > 1 ? 'inline-flex' : 'none';
                }
            });
        }
        updateRemoveButtons();
    }

    // =========================================================
    // Copier le lien d'invitation
    // =========================================================
    const copyInviteBtn = document.getElementById('copyInviteLink');
    if (copyInviteBtn) {
        copyInviteBtn.addEventListener('click', function () {
            const input = document.getElementById('inviteLink');
            if (input) {
                input.select();
                navigator.clipboard.writeText(input.value).then(function () {
                    showToast('Lien copié !', 'success');
                }).catch(function () {
                    // Fallback
                    document.execCommand('copy');
                    showToast('Lien copié !', 'success');
                });
            }
        });
    }

    // =========================================================
    // Recherche dynamique avec debounce
    // =========================================================
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        let debounceTimer;
        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            const query = this.value;
            debounceTimer = setTimeout(function () {
                if (query.length >= 2) {
                    // Soumettre le formulaire de recherche
                    searchInput.closest('form').submit();
                }
            }, 500);
        });
    }

    // =========================================================
    // Toast notification helper
    // =========================================================
    window.showToast = function (message, type) {
        type = type || 'info';
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        container.setAttribute('aria-live', 'polite');

        const toast = document.createElement('div');
        toast.className = 'toast toast-' + type;
        toast.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        toast.textContent = message;
        container.appendChild(toast);

        setTimeout(function () {
            toast.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(20px)';
            setTimeout(function () {
                toast.remove();
            }, 300);
        }, 3000);
    };

    // =========================================================
    // Prévisualisation d'avatar
    // =========================================================
    const avatarInput = document.getElementById('avatarInput');
    const avatarPreview = document.getElementById('avatarPreview');
    if (avatarInput && avatarPreview) {
        avatarInput.addEventListener('change', function () {
            const file = this.files[0];
            if (file) {
                if (file.size > 5 * 1024 * 1024) {
                    showToast('L\'image ne doit pas dépasser 5 Mo', 'danger');
                    this.value = '';
                    return;
                }
                const reader = new FileReader();
                reader.onload = function (e) {
                    avatarPreview.src = e.target.result;
                    avatarPreview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        });
    }
});
