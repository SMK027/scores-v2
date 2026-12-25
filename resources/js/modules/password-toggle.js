// --- Password toggle visibility ---
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-toggle-password');
        if (!btn) return;

        var targetId = btn.getAttribute('data-target');
        var input = document.getElementById(targetId);
        if (!input) return;

        if (input.type === 'password') {
            input.type = 'text';
            btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
            btn.classList.add('active');
            btn.title = 'Masquer le mot de passe';
        } else {
            input.type = 'password';
            btn.innerHTML = '<i class="bi bi-eye"></i>';
            btn.classList.remove('active');
            btn.title = 'Afficher le mot de passe';
        }
    });
})();
