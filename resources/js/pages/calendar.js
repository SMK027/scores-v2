// Calendrier des parties (page /profile/calendar), avec FullCalendar compilé par Vite.
// Chargé à la demande par app.js quand la page contient #fc-calendar.
// L'adresse des événements (filtres compris) est fournie par data-events-url.

import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import frLocale from '@fullcalendar/core/locales/fr';

let calendar = null;

function bindCollapsibles() {
    document.querySelectorAll('.collapsible-toggle').forEach((toggleBtn) => {
        toggleBtn.addEventListener('click', () => {
            const targetId = toggleBtn.getAttribute('data-target');
            const target = targetId ? document.getElementById(targetId) : null;
            if (!target) return;

            const isCollapsed = target.classList.toggle('is-collapsed');
            toggleBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
            const expandLabel = toggleBtn.getAttribute('data-label-expand') || 'Afficher';
            const collapseLabel = toggleBtn.getAttribute('data-label-collapse') || 'Replier';
            toggleBtn.textContent = isCollapsed ? expandLabel : collapseLabel;

            if (!isCollapsed && targetId === 'calendar-section-content' && calendar) {
                calendar.updateSize();
            }
        });
    });
}

function getToolbar(mobile) {
    return mobile
        ? { left: 'prev,next', center: 'title', right: 'today' }
        : { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listMonth' };
}

function init() {
    bindCollapsibles();

    const calendarEl = document.getElementById('fc-calendar');
    if (!calendarEl) return;

    const isMobile = window.innerWidth < 700;

    calendar = new Calendar(calendarEl, {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin],
        locale: frLocale,
        initialView: isMobile ? 'listMonth' : 'dayGridMonth',
        headerToolbar: getToolbar(isMobile),
        buttonText: { today: "Aujourd'hui", month: 'Mois', week: 'Semaine', list: 'Liste' },
        views: {
            timeGridWeek: {
                allDaySlot: true,
                slotMinTime: '06:00:00',
                slotMaxTime: '23:00:00',
                expandRows: true,
            },
        },
        eventOrder: 'start,-duration,allDay,title',
        displayEventEnd: true,
        height: 'auto',
        events: {
            url: calendarEl.dataset.eventsUrl,
            failure() {
                const error = document.createElement('p');
                error.className = 'alert alert-danger';
                error.setAttribute('role', 'alert');
                error.textContent = 'Erreur lors du chargement des événements.';
                calendarEl.before(error);
            },
        },
        eventClick(info) {
            if (info.event.url) {
                info.jsEvent.preventDefault();
                window.location.href = info.event.url;
            }
        },
        eventDidMount(info) {
            const p = info.event.extendedProps;
            const parts = [p.space, p.status];
            if (p.entry_type === 'competition') {
                parts.push('Rôle: ' + p.role);
            } else {
                if (p.rank) parts.push('#' + p.rank);
                parts.push(p.player_count + ' joueur(s)');
            }
            info.el.title = parts.join(' · ');
        },
        windowResize() {
            const mobile = window.innerWidth < 700;
            calendar.changeView(mobile ? 'listMonth' : 'dayGridMonth');
            calendar.setOption('headerToolbar', getToolbar(mobile));
        },
        noEventsContent: 'Aucune partie sur cette période.',
    });

    calendar.render();
}

init();
