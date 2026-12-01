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
    var notified = false;

    try {
        if (window.opener && !window.opener.closed) {
            window.opener.postMessage({
                type: 'ironmongery-updated',
                ironmongeryId: @json($ironmongeryId)
            }, window.location.origin);
            notified = true;
        }
    } catch (e) {}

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
