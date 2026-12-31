// Connexion WebSocket à Laravel Reverb (chargée seulement si window.ScoresLiveConfig est défini).
// Chaque canal enregistré par ScoresLive.poll() est écouté : un signal « changed » relance sa lecture.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const config = window.ScoresLiveConfig;
const csrf = document.querySelector('meta[name="csrf-token"]');

const echo = new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: config.key,
    wsHost: config.host,
    wsPort: config.port,
    wssPort: config.port,
    forceTLS: config.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/broadcasting/auth',
    auth: { headers: { 'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : '' } },
});

echo.connector.pusher.connection.bind('state_change', (states) => {
    window.ScoresLive.setConnected(states.current === 'connected');
});

window.ScoresLive.onSubscribe((sub) => {
    // Canal public (écran géant ouvert sans compte) ou privé (autorisé par /broadcasting/auth).
    const channel = sub.isPublic ? echo.channel(sub.channel) : echo.private(sub.channel);
    channel.listen('.changed', () => sub.run());
});
