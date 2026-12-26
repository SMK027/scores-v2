// Point d'entrée Vite. Les modules s'exécutent après l'analyse du document
// (script de type module, donc différé), comme l'ancien <script> placé en fin de <body>.
import './modules/dialog.js';
import './modules/ui.js';
import './modules/score-entry.js';
import './modules/data-table.js';
import './modules/combobox.js';
import './modules/command-palette.js';
import './modules/password-toggle.js';
import './modules/notifications.js';

// Calendrier des parties : FullCalendar n'est téléchargé que sur cette page.
if (document.getElementById('fc-calendar')) {
    import('./pages/calendar.js');
}

// Graphique d'évolution des statistiques d'un espace.
if (document.getElementById('gamesEvolutionChart')) {
    import('./pages/stats-chart.js');
}

// Temps réel : bibliothèques WebSocket chargées à la demande, uniquement si Reverb est configuré.
if (window.ScoresLiveConfig) {
    import('./modules/realtime.js');
}
