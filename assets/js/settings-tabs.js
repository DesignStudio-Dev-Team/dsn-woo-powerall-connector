(function () {
    var form = document.querySelector('.dsnp-settings');
    if (!form) {
        return;
    }

    var tabs = form.querySelectorAll('.dsnp-tabs__tab');
    var panels = form.querySelectorAll('.dsnp-tabpanel');
    if (!tabs.length) {
        return;
    }

    function show(id) {
        var found = false;
        tabs.forEach(function (tab) {
            var active = tab.getAttribute('data-tab') === id;
            found = found || active;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (!found) {
            return show(tabs[0].getAttribute('data-tab'));
        }
        panels.forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-tab') !== id;
        });

        // Come back to the same tab after saving.
        var referer = form.querySelector('input[name="_wp_http_referer"]');
        if (referer) {
            referer.value = referer.value.split('#')[0] + '#' + id;
        }
    }

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function (event) {
            event.preventDefault();
            var id = tab.getAttribute('data-tab');
            history.replaceState(null, '', '#' + id);
            show(id);
        });
    });

    // Open the tab holding a field the browser flags as invalid on submit.
    form.addEventListener('invalid', function (event) {
        var panel = event.target.closest('.dsnp-tabpanel');
        if (panel && panel.hidden) {
            show(panel.getAttribute('data-tab'));
        }
    }, true);

    form.classList.add('has-tabs');
    show(window.location.hash.replace('#', ''));
})();
