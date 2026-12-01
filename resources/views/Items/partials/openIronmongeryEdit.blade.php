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
</form>
<script>
// Receives 'ironmongery-updated' from the Ironmongery edit tab and refreshes ONLY the
// ironmongery data via AJAX (the door form is never reloaded, submitted or reset).
(function () {
    if (window.__ironmongeryUpdateListenerBound) {
        return;
    }
    window.__ironmongeryUpdateListenerBound = true;

    var refreshUrlBase = @json(url('/refresh-ironmongery'));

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
    }

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin) {
            return;
        }
        var data = event.data;
        if (!data || data.type !== 'ironmongery-updated' || !data.ironmongeryId) {
            return;
        }

        jQuery.ajax({
            url: refreshUrlBase + '/' + encodeURIComponent(data.ironmongeryId),
            type: 'GET',
            dataType: 'json',
            success: function (response) {
                if (response && response.status && response.ironmongery) {
                    applyIronmongeryUpdate(response.ironmongery);
                    // Redraw only if a set is already chosen & it is the one that changed.
                    if (String(jQuery('#IronmongeryID').val()) === String(data.ironmongeryId)) {
                        jQuery('#IronmongeryID').trigger('change');
                    }
                }
            },
            error: function (xhr) {
                console.error('Unable to refresh Ironmongery data', xhr.responseText);
            }
        });
    });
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

        $editForm.submit();
    });
});
</script>
@endonce
