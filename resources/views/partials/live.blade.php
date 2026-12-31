{{-- Mises à jour en direct. ScoresLive.poll(canal, tick, intervalle[, {public: true}]) relit l'état par polling ;
     quand le module temps réel (resources/js/modules/realtime.js) est connecté à Reverb, chaque signal
     du canal déclenche tick() immédiatement et le polling ralentit (filet de sécurité).
     Script classique dans <head> : disponible pour les scripts inline des pages. --}}
<script>
window.ScoresLiveConfig = {!! json_encode(\App\Realtime\Realtime::clientConfig()) !!};
window.ScoresLive = (function () {
    var subscriptions = [];
    var listeners = [];
    var connected = false;

    function poll(channel, tick, interval, options) {
        var stopped = false;
        var timer = null;
        var running = false;
        var again = false;
        var sub = {
            channel: channel,
            isPublic: !!(options && options.public),
            run: function () {
                if (stopped) return;
                if (running) { again = true; return; } // signal reçu pendant une lecture : relire ensuite
                running = true;
                Promise.resolve().then(tick).catch(function () {}).then(function () {
                    running = false;
                    if (again) { again = false; sub.run(); } else { schedule(); }
                });
            }
        };
        function schedule() {
            clearTimeout(timer);
            if (stopped) return;
            timer = setTimeout(sub.run, connected ? Math.max(interval * 8, 20000) : interval);
        }
        subscriptions.push(sub);
        listeners.forEach(function (fn) { fn(sub); });
        schedule();
        return { stop: function () { stopped = true; clearTimeout(timer); } };
    }

    return {
        poll: poll,
        onSubscribe: function (fn) { listeners.push(fn); subscriptions.forEach(fn); },
        setConnected: function (value) {
            var resync = value && !connected;
            connected = value;
            if (resync) subscriptions.forEach(function (sub) { sub.run(); });
        },
        isConnected: function () { return connected; }
    };
})();
</script>
