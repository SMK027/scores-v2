<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $initial['competition']['name'] }} — Écran géant</title>
    @include('partials.assets')
</head>
<body class="screen-page">
<main class="screen" aria-live="polite">
    <header class="screen-header">
        <div>
            <p class="screen-space" id="screen-space">{{ $initial['competition']['space'] }}</p>
            <h1 class="screen-title" id="screen-title">{{ $initial['competition']['name'] }}</h1>
        </div>
        <div class="screen-meta">
            <span class="screen-clock" id="screen-clock"></span>
            <span class="screen-status" id="screen-status">Mis à jour à {{ $initial['updated_at'] }}</span>
        </div>
    </header>

    <div class="screen-grid">
        <section class="screen-panel screen-ranking" aria-labelledby="ranking-title">
            <h2 id="ranking-title">Classement</h2>
            <ol class="screen-ranking-list" id="screen-ranking"></ol>
        </section>
        <section class="screen-panel" aria-labelledby="live-title">
            <h2 id="live-title">Parties en cours</h2>
            <div class="screen-games" id="screen-live"></div>
        </section>
        <section class="screen-panel" aria-labelledby="finished-title">
            <h2 id="finished-title">Derniers résultats</h2>
            <div class="screen-games" id="screen-finished"></div>
        </section>
    </div>
</main>

<script>
(function () {
    var dataUrl = '/screen/{{ $token }}/data';
    var state = @json($initial);

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }
    function empty(node, message) {
        node.replaceChildren(el('p', 'screen-empty', message));
    }
    function gameCard(game, finished) {
        var card = el('article', 'screen-game');
        var head = el('div', 'screen-game-head');
        head.append(el('span', 'screen-game-type', game.game_type));
        head.append(el('span', 'screen-game-info', finished
            ? (game.ended_at ? game.ended_at.substring(11, 16) : '')
            : (game.status === 'paused' ? 'En pause' : (game.round ? 'Manche ' + game.round : 'À démarrer'))));
        card.append(head);
        var list = el('ul', 'screen-game-players');
        game.players.forEach(function (p) {
            var li = el('li', p.winner && finished ? 'is-winner' : '');
            li.append(el('span', 'screen-player', (p.winner && finished ? '🏆 ' : '') + p.name));
            li.append(el('span', 'screen-score', p.score));
            list.append(li);
        });
        card.append(list);
        return card;
    }
    function render(data) {
        document.getElementById('screen-title').textContent = data.competition.name;
        var ranking = document.getElementById('screen-ranking');
        if (!data.rankings.length) {
            empty(ranking, 'Aucune manche terminée pour l\'instant.');
        } else {
            ranking.replaceChildren.apply(ranking, data.rankings.map(function (r) {
                var li = el('li', 'screen-rank' + (r.position <= 3 ? ' screen-rank-top' : ''));
                li.append(el('span', 'screen-rank-pos', String(r.position)));
                li.append(el('span', 'screen-rank-name', r.name));
                li.append(el('span', 'screen-rank-won', r.rounds_won + ' / ' + r.rounds_played));
                li.append(el('span', 'screen-rank-rate', r.win_rate + ' %'));
                return li;
            }));
        }
        var live = document.getElementById('screen-live');
        data.live.length ? live.replaceChildren.apply(live, data.live.map(function (g) { return gameCard(g, false); }))
                         : empty(live, 'Aucune partie en cours.');
        var done = document.getElementById('screen-finished');
        data.finished.length ? done.replaceChildren.apply(done, data.finished.map(function (g) { return gameCard(g, true); }))
                             : empty(done, 'Aucune partie terminée.');
        document.getElementById('screen-status').textContent = 'Mis à jour à ' + data.updated_at;
    }
    function tick() {
        return fetch(dataUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
            .then(function (r) {
                if (r.status === 404) { document.getElementById('screen-status').textContent = 'Lien désactivé'; throw new Error('gone'); }
                return r.json();
            })
            .then(function (data) { if (data.success) render(data); });
    }
    function clock() {
        document.getElementById('screen-clock').textContent = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    }

    render(state);
    clock();
    setInterval(clock, 15000);
    // Signal temps réel (canal public) ou, sans Reverb, relecture toutes les 15 s.
    ScoresLive.poll('screen.{{ $token }}', tick, 15000, { public: true });
})();
</script>
</body>
</html>
