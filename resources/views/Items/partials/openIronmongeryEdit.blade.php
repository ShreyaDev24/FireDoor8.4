{{-- Shared: open selected Ironmongery edit page in a new tab (outside #itemForm) --}}
@once
<form action="{{ route('updAddIronmongery') }}"
      method="POST"
      id="openIronmongeryEdit"
      target="_blank">
    @csrf
    <input type="hidden"
           name="updAddIronmongery"
           id="selectedIronmongeryEditId">
    <input type="hidden"
           name="return_url"
           id="ironmongeryReturnUrl">
    <input type="hidden"
           name="source_page"
           value="door-config">
    @if(!empty($preserveDoorState))
    <input type="hidden" name="preserve_door_state" value="1">
    @endif
</form>
<script>
// Receives 'ironmongery-updated' from the Ironmongery edit tab and refreshes ONLY the
// ironmongery data via AJAX (the door form is never reloaded, submitted or reset).
(function () {
    if (window.__ironmongeryUpdateListenerBound) {
        return;
    }
    window.__ironmongeryUpdateListenerBound = true;

    // The route lives under the quotation prefix. A bare /refresh-ironmongery
    // URL misses the route and the app redirects it to the home page.
    var refreshUrlBase = @json(url('/quotation/refresh-ironmongery'));
    var preserveDoorState = @json(!empty($preserveDoorState));
    var refreshLock = { id: '', ts: 0 };

    function syncFolderSetName(updated) {
        if (!preserveDoorState || !updated || !updated.Setname) {
            return;
        }
        if (typeof folderIronmongeryMap === 'undefined' || !folderIronmongeryMap) {
            return;
        }
        var id = String(updated.id);
        Object.keys(folderIronmongeryMap).forEach(function (folderId) {
            var rows = folderIronmongeryMap[folderId] || [];
            for (var r = 0; r < rows.length; r++) {
                if (String(rows[r].ironmongery_id) === id) {
                    rows[r].Setname = updated.Setname;
                }
            }
        });
    }

    function applyIronmongeryUpdate(updated) {
        var list = [];
        try {
            list = JSON.parse(window.IronmongeryJson || '[]') || [];
        } catch (e) {
            list = [];
        }

        var replaced = false;
        for (var i = 0; i < list.length; i++) {
            if (String(list[i].id) === String(updated.id)) {
                list[i] = updated;
                replaced = true;
                break;
            }
        }
        if (!replaced) {
            list.push(updated);
        }

        // Same format as the Blade-rendered original: a JSON string of the set array.
        window.IronmongeryJson = JSON.stringify(list);
        window.ParsedIronmongerySet = JSON.parse(window.IronmongeryJson);
        // Plain `var IronmongeryJson` globals are window properties, so the line above
        // already updates them; this keeps any non-global alias working too.
        try { IronmongeryJson = window.IronmongeryJson; } catch (e) {}

        // Refresh the visible set name in the dropdown, keeping the current selection.
        if (window.jQuery && updated.Setname) {
            jQuery('#IronmongeryID option').filter(function () {
                return String(this.value) === String(updated.id);
            }).text(updated.Setname);
        }
        syncFolderSetName(updated);
    }

    function requestIronmongeryRefresh(ironmongeryId, force) {
        if (!ironmongeryId || !window.jQuery) {
            return;
        }
        var key = String(ironmongeryId);
        var now = Date.now();
        // Automatic updates (edit-tab message) stay debounced. A Refresh click
        // passes force so the latest set is always fetched.
        if (!force && refreshLock.id === key && (now - refreshLock.ts) < 2500) {
            return;
        }
        refreshLock = { id: key, ts: now };

        return jQuery.ajax({
            url: refreshUrlBase + '/' + encodeURIComponent(ironmongeryId),
            type: 'GET',
            dataType: 'json',
            success: function (response) {
                if (response && response.status && response.ironmongery) {
                    applyIronmongeryUpdate(response.ironmongery);
                    // Redraw only if a set is already chosen and it is the one that changed.
                    if (String(jQuery('#IronmongeryID').val()) === String(ironmongeryId)) {
                        jQuery('#IronmongeryID').trigger('change');
                        // Halspan: the drawing function is not reachable through this
                        // jQuery's trigger(). refreshHalspanCad() redraws from the
                        // ironmongery set just loaded above.
                        if (preserveDoorState && typeof window.refreshHalspanCad === 'function') {
                            try {
                                window.refreshHalspanCad();
                            } catch (err) {
                                console.error('Unable to redraw CAD after ironmongery update', err);
                            }
                        }
                    }
                }
            },
            error: function (xhr) {
                refreshLock = { id: '', ts: 0 };
                console.error('Unable to refresh Ironmongery data', xhr.responseText);
            }
        });
    }

    function acknowledgeIronmongeryUpdate(data) {
        if (!preserveDoorState || !data || !data.ts) {
            return;
        }
        try {
            localStorage.setItem('halspanIronmongeryAck', String(data.ts));
        } catch (e) {}
    }

    function onIronmongeryUpdatedMessage(data) {
        if (!data || data.type !== 'ironmongery-updated' || !data.ironmongeryId) {
            return;
        }
        acknowledgeIronmongeryUpdate(data);
        requestIronmongeryRefresh(data.ironmongeryId);
    }

    function snapshotHalspanDoorForm() {
        var form = document.getElementById('itemForm');
        if (!form) {
            return;
        }
        var elements = form.querySelectorAll('input, select, textarea');
        var fields = [];
        for (var i = 0; i < elements.length; i++) {
            var el = elements[i];
            var type = (el.type || '').toLowerCase();
            if (type === 'file') {
                continue;
            }
            fields.push({
                name: el.name || '',
                id: el.id || '',
                type: type,
                value: el.value,
                checked: !!el.checked
            });
        }
        try {
            localStorage.setItem('halspanDoorDraft', JSON.stringify({
                href: window.location.href,
                savedAt: Date.now(),
                fields: fields
            }));
        } catch (e) {}
    }

    function applyDraftFields(fields) {
        var form = document.getElementById('itemForm');
        if (!form || !fields) {
            return;
        }
        var savedById = {};
        var savedByName = {};
        for (var i = 0; i < fields.length; i++) {
            var field = fields[i];
            if (field.id) {
                savedById[field.id] = field;
            }
            var nameKey = field.name || '';
            if (!savedByName[nameKey]) {
                savedByName[nameKey] = [];
            }
            savedByName[nameKey].push(field);
        }
        var elements = form.querySelectorAll('input, select, textarea');
        var nameCursor = {};
        for (var j = 0; j < elements.length; j++) {
            var el = elements[j];
            var type = (el.type || '').toLowerCase();
            if (type === 'file') {
                continue;
            }
            var saved = (el.id && savedById[el.id]) ? savedById[el.id] : null;
            var key = el.name || '';
            var list = savedByName[key] || [];
            if (saved) {
                for (var q = 0; q < list.length; q++) {
                    if (list[q] === saved) {
                        list.splice(q, 1);
                        break;
                    }
                }
            } else {
                var cursor = nameCursor[key] || 0;
                saved = list[cursor] || null;
                nameCursor[key] = cursor + 1;
            }
            if (!saved) {
                continue;
            }
            if (type === 'checkbox' || type === 'radio') {
                el.checked = !!saved.checked;
            } else {
                el.value = saved.value;
            }
        }
    }

    function restoreHalspanDoorDraft() {
        var rawFlag = null;
        var rawDraft = null;
        try {
            rawFlag = localStorage.getItem('halspanDoorRestore');
            rawDraft = localStorage.getItem('halspanDoorDraft');
        } catch (e) {
            return;
        }
        if (!rawFlag || !rawDraft) {
            return;
        }

        var flag;
        var draft;
        try {
            flag = JSON.parse(rawFlag);
            draft = JSON.parse(rawDraft);
        } catch (e) {
            return;
        }
        if (!flag || !draft || !draft.fields || !draft.href) {
            return;
        }
        if (Math.abs(Date.now() - Number(flag.ts || 0)) > 120000) {
            try { localStorage.removeItem('halspanDoorRestore'); } catch (e) {}
            return;
        }
        var draftPath = '';
        try {
            draftPath = new URL(draft.href, window.location.origin).pathname;
        } catch (e) {
            return;
        }
        if (draftPath !== window.location.pathname) {
            return;
        }
        try { localStorage.removeItem('halspanDoorRestore'); } catch (e) {}

        applyDraftFields(draft.fields);
        if (!window.jQuery) {
            return;
        }
        var ironmongeryId = jQuery('#IronmongeryID').val();
        if (jQuery('#folder_id').length) {
            jQuery('#folder_id').trigger('change');
            jQuery('#IronmongeryID').val(ironmongeryId);
        }
        if (jQuery('#ironmongerySet').length) {
            jQuery('#ironmongerySet').trigger('change');
        }
        var frameOff = document.getElementById('frameonoff');
        if (frameOff) {
            if (frameOff.checked) {
                jQuery('.framehideshow').hide();
            } else {
                jQuery('.framehideshow').css('display', '');
            }
        }
        if (ironmongeryId) {
            jQuery('#IronmongeryID').trigger('change');
        }
        if (typeof window.refreshHalspanCad === 'function') {
            try {
                window.refreshHalspanCad();
            } catch (err) {
                console.error('Unable to redraw CAD after restoring the door form', err);
            }
        }
        try {
            localStorage.removeItem('halspanDoorDraft');
        } catch (e) {}
    }

    window.__snapshotHalspanDoorForm = snapshotHalspanDoorForm;
    window.requestIronmongeryRefresh = requestIronmongeryRefresh;

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin) {
            return;
        }
        onIronmongeryUpdatedMessage(event.data);
    });

    // Halspan only. postMessage needs window.opener, which form target=_blank
    // does not always keep. localStorage and BroadcastChannel still reach this tab.
    if (preserveDoorState) {
        window.addEventListener('storage', function (event) {
            if (event.key !== 'halspanIronmongeryUpdated' || !event.newValue) {
                return;
            }
            try {
                onIronmongeryUpdatedMessage(JSON.parse(event.newValue));
            } catch (e) {}
        });

        if (typeof BroadcastChannel !== 'undefined') {
            var ironmongeryChannel = new BroadcastChannel('halspan-ironmongery');
            ironmongeryChannel.onmessage = function (event) {
                onIronmongeryUpdatedMessage(event.data);
            };
        }

        window.addEventListener('load', function () {
            setTimeout(restoreHalspanDoorDraft, 0);
        });
    }
})();
</script>
<script>
window.addEventListener('load', function () {
    if (window.__editSelectedIronmongeryBound) {
        return;
    }
    window.__editSelectedIronmongeryBound = true;

    if (typeof jQuery === 'undefined') {
        return;
    }

    jQuery(document).on('click', '.editSelectedIronmongery', function () {

        var selectedId = jQuery('#IronmongeryID').val();

        if (!selectedId) {
            alert('Please select an Ironmongery Set first.');
            return;
        }

        var $editForm = jQuery('#openIronmongeryEdit');

        if (!$editForm.length) {
            return;
        }

        // Selected Ironmongery ID
        jQuery('#selectedIronmongeryEditId').val(selectedId);

        // Capture the current page URL
        jQuery('#ironmongeryReturnUrl').val(window.location.href);

        // Halspan keeps a copy of the unsaved door form in case this tab is the
        // one that has to load the door page again.
        if ($editForm.find('input[name="preserve_door_state"]').val() === '1'
            && typeof window.__snapshotHalspanDoorForm === 'function') {
            window.__snapshotHalspanDoorForm();
        }

        $editForm.submit();
    });

    jQuery(document).on('click', '.refreshSelectedIronmongery', function () {
        var selectedId = jQuery('#IronmongeryID').val();

        if (!selectedId) {
            alert('Please select an Ironmongery Set first.');
            return;
        }

        if (typeof window.requestIronmongeryRefresh !== 'function') {
            return;
        }

        var $btn = jQuery(this);
        var originalText = $btn.text();
        $btn.prop('disabled', true).text('Refreshing...');

        var request = window.requestIronmongeryRefresh(selectedId, true);
        var restore = function () {
            $btn.prop('disabled', false).text(originalText);
        };

        if (request && typeof request.always === 'function') {
            request.always(restore);
        } else {
            restore();
        }
    });
});
</script>
@endonce
