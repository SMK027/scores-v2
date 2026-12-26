// Graphique « Évolution des parties jouées » (statistiques d'un espace).
// Tracé en SVG à la taille réelle du conteneur et redessiné quand elle change :
// le texte et les points gardent leurs proportions quelle que soit la largeur.
// Couleurs reprises des jetons du thème via les classes .chart-* (space-stats.css).

const SVG_NS = 'http://www.w3.org/2000/svg';

function node(tag, attrs = {}, text) {
    const el = document.createElementNS(SVG_NS, tag);
    for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, String(v));
    if (text !== undefined) el.textContent = text;
    return el;
}

// Pas « rond » pour l'axe vertical (1, 2, 5, 10, 20…), environ `count` graduations.
function niceStep(max, count) {
    const raw = Math.max(max / count, 1);
    const pow = 10 ** Math.floor(Math.log10(raw));
    const n = raw / pow;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
}

function draw(container, labels, fullLabels, values) {
    const w = Math.max(container.clientWidth, 200);
    const h = Math.max(container.clientHeight, 160);
    const step = niceStep(Math.max(...values, 1), h < 240 ? 3 : 4);
    const max = Math.max(step, Math.ceil(Math.max(...values, 1) / step) * step);
    const pad = { top: 12, right: 12, bottom: 28, left: 12 + String(max).length * 8 };
    const innerW = w - pad.left - pad.right;
    const innerH = h - pad.top - pad.bottom;
    const n = values.length;
    const x = (i) => (n === 1 ? pad.left + innerW / 2 : pad.left + (i * innerW) / (n - 1));
    const y = (v) => pad.top + innerH - (v / max) * innerH;

    const svg = node('svg', { width: w, height: h, viewBox: `0 0 ${w} ${h}`, class: 'chart', 'aria-hidden': 'true', focusable: 'false' });

    // Grille horizontale et graduations
    for (let v = 0; v <= max; v += step) {
        svg.append(node('line', { x1: pad.left, x2: pad.left + innerW, y1: y(v), y2: y(v), class: v === 0 ? 'chart-axis' : 'chart-grid' }));
        svg.append(node('text', { x: pad.left - 8, y: y(v) + 4, 'text-anchor': 'end', class: 'chart-label' }, String(v)));
    }

    // Aire et courbe
    const pts = values.map((v, i) => [x(i), y(v)]);
    const line = 'M ' + pts.map((p) => p[0].toFixed(1) + ' ' + p[1].toFixed(1)).join(' L ');
    const base = (pad.top + innerH).toFixed(1);
    svg.append(node('path', { d: `${line} L ${x(n - 1).toFixed(1)} ${base} L ${x(0).toFixed(1)} ${base} Z`, class: 'chart-area' }));
    svg.append(node('path', { d: line, class: 'chart-line' }));

    // Points avec infobulle
    pts.forEach((p, i) => {
        const c = node('circle', { cx: p[0].toFixed(1), cy: p[1].toFixed(1), r: values[i] > 0 ? 4 : 3, class: values[i] > 0 ? 'chart-dot' : 'chart-dot is-zero' });
        c.append(node('title', {}, `${fullLabels[i] || labels[i]} : ${values[i]} partie${values[i] > 1 ? 's' : ''}`));
        svg.append(c);
    });

    // Mois en abscisse : autant que la largeur le permet (~56 px par libellé),
    // le premier et le dernier toujours affichés, sans chevauchement.
    const every = Math.max(1, Math.ceil(n / Math.max(1, Math.floor(innerW / 56))));
    const ticks = [];
    for (let i = 0; i < n; i += every) ticks.push(i);
    if (n > 1 && ticks[ticks.length - 1] !== n - 1) {
        if (n - 1 - ticks[ticks.length - 1] < every * 0.8 && ticks.length > 1) ticks[ticks.length - 1] = n - 1;
        else ticks.push(n - 1);
    }
    for (const i of ticks) {
        let anchor = 'middle';
        if (n > 1 && i === 0) anchor = 'start';
        else if (n > 1 && i === n - 1) anchor = 'end';
        const tx = anchor === 'start' ? x(i) - 4 : anchor === 'end' ? x(i) + 4 : x(i);
        svg.append(node('text', { x: tx, y: h - 8, 'text-anchor': anchor, class: 'chart-label' }, labels[i] || ''));
    }

    container.replaceChildren(svg);
}

function init() {
    const container = document.getElementById('gamesEvolutionChart');
    if (!container) return;
    let labels, fullLabels, values;
    try {
        labels = JSON.parse(container.dataset.labels || '[]');
        fullLabels = JSON.parse(container.dataset.fullLabels || '[]');
        values = JSON.parse(container.dataset.values || '[]').map(Number);
    } catch {
        return;
    }
    if (!values.length) return;

    let frame = 0;
    let lastWidth = 0;
    const render = () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            if (container.clientWidth === lastWidth) return;
            lastWidth = container.clientWidth;
            draw(container, labels, fullLabels, values);
        });
    };
    render();
    if ('ResizeObserver' in window) new ResizeObserver(render).observe(container);
    else window.addEventListener('resize', render);
}

init();
