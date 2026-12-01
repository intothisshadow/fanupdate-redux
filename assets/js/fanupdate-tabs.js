/**
 * FanUpdate — fanupdate-tabs.js
 *
 * Tab behaviour for [data-fu-tabs] containers: a [role="tablist"] of
 * [role="tab"] buttons, each controlling a panel named by aria-controls.
 * The tab marked aria-selected="true" in the markup opens first. Without
 * this script the tab list stays hidden and every panel shows.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 */

(function () {
    'use strict';

    document.querySelectorAll('[data-fu-tabs]').forEach(function (root) {
        const list = root.querySelector('[role="tablist"]');
        const tabs = list ? Array.from(list.querySelectorAll('[role="tab"]')) : [];
        if (tabs.length === 0) { return; }

        function select(selected) {
            tabs.forEach(function (tab) {
                const active = tab === selected;
                const panel  = document.getElementById(tab.getAttribute('aria-controls'));

                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.tabIndex = active ? 0 : -1;
                if (panel) { panel.hidden = !active; }
            });
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { select(tab); });

            tab.addEventListener('keydown', function (event) {
                const targets = {
                    ArrowLeft:  (index - 1 + tabs.length) % tabs.length,
                    ArrowRight: (index + 1) % tabs.length,
                    Home:       0,
                    End:        tabs.length - 1
                };
                if (!(event.key in targets) || event.altKey || event.ctrlKey || event.metaKey) { return; }

                event.preventDefault();
                select(tabs[targets[event.key]]);
                tabs[targets[event.key]].focus();
            });
        });

        list.hidden = false;
        select(tabs.find(function (tab) { return tab.getAttribute('aria-selected') === 'true'; }) || tabs[0]);
    });
}());
