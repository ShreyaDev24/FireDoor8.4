<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Ironmongery saved</title>
</head>
<body>
<p>Ironmongery saved successfully. This tab will close automatically&hellip;</p>
<script>
(function () {
    var returnUrl = @json($returnUrl);
    var preserveDoorState = @json(!empty($preserveDoorState));
    var payload = {
        type: 'ironmongery-updated',
        ironmongeryId: @json($ironmongeryId),
        ts: Date.now()
    };
    var notified = false;

    function notifyOpener() {
        try {
            if (window.opener && !window.opener.closed) {
                window.opener.postMessage(payload, window.location.origin);
                try { window.opener.focus(); } catch (e) {}
                return true;
            }
        } catch (e) {}
        return false;
    }

    if (preserveDoorState) {
        // Tell the still-open door tab. Navigating this tab to the door URL loads
        // the page from the database and drops unsaved door fields, so that only
        // happens when the door tab never answers (it was closed or replaced).
        function doorTabAcked() {
            try {
                return localStorage.getItem('halspanIronmongeryAck') === String(payload.ts);
            } catch (e) {
                return false;
            }
        }
        try {
            localStorage.setItem('halspanIronmongeryUpdated', JSON.stringify(payload));
        } catch (e) {}
        try {
            if (typeof BroadcastChannel !== 'undefined') {
                var channel = new BroadcastChannel('halspan-ironmongery');
                channel.postMessage(payload);
                channel.close();
            }
        } catch (e) {}
        notifyOpener();

        var waits = 0;
        var timer = setInterval(function () {
            if (doorTabAcked()) {
                clearInterval(timer);
                window.close();
                setTimeout(function () {
                    document.body.innerHTML = '<p>Ironmongery saved. Your door details are still on the door tab, and this ironmongery set is updated there. You can close this tab.</p>';
                }, 400);
                return;
            }
            waits++;
            if (waits < 10) {
                return;
            }
            clearInterval(timer);
            try {
                localStorage.setItem('halspanDoorRestore', JSON.stringify({
                    ts: Date.now(),
                    href: returnUrl
                }));
            } catch (e) {}
            if (returnUrl) {
                window.location.replace(returnUrl);
            }
        }, 150);
        return;
    }

    notified = notifyOpener();

    if (notified) {
        window.close();
        // If the browser refuses to close the tab, keep the user informed instead of reloading the door page.
        setTimeout(function () {
            document.body.innerHTML = '<p>Ironmongery saved. You can close this tab and return to the door page.</p>';
        }, 300);
    } else {
        // Original tab is gone: fall back to the previous behaviour.
        window.location.replace(returnUrl);
    }
})();
</script>
</body>
</html>
