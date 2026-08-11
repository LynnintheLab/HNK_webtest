/* HNK icon set — minimalist 24x24 stroke icons, no emoji.
 *
 * Every glyph is a single-weight outline on a 24x24 grid, drawn in
 * currentColor so an icon inherits the colour of the text beside it.
 *
 *   HNK.icon("key")            -> "<svg ...>...</svg>"
 *   HNK.icon("key", {size:20}) -> same at 20px
 *   HNK.iconEl("key")          -> a live <svg> element
 *
 * Adding one: drop a path into PATHS keyed by name. Keep the 24x24 viewBox
 * and rely on stroke, not fill, so weights stay consistent.
 */
(function (global) {
    "use strict";

    var PATHS = {
        /* status */
        check:      '<path d="M20 6L9 17l-5-5"/>',
        "check-circle": '<circle cx="12" cy="12" r="9"/><path d="M8.5 12.5l2.5 2.5 4.5-5"/>',
        x:          '<path d="M18 6L6 18M6 6l12 12"/>',
        "x-circle": '<circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/>',
        alert:      '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        info:       '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        clock:      '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        hourglass:  '<path d="M7 3h10M7 21h10M17 3v4a5 5 0 0 1-5 5 5 5 0 0 1-5-5V3M7 21v-4a5 5 0 0 1 5-5 5 5 0 0 1 5 5v4"/>',

        /* account */
        user:       '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        users:      '<path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        mail:       '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
        lock:       '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        key:        '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2M17.5 5.5l3 3M14.5 8.5l3 3"/>',
        shield:     '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        "log-out":  '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        "log-in":   '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        "user-plus":'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',

        /* billing */
        card:       '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        crown:      '<path d="M3 7l4.5 4L12 4l4.5 7L21 7v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>',
        receipt:    '<path d="M5 3v18l2.5-1.5L10 21l2-1.5L14 21l2.5-1.5L19 21V3z"/><path d="M9 8h6M9 12h6"/>',
        calendar:   '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        tag:        '<path d="M20.6 13.4L12 22l-9-9V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><path d="M7.5 7.5h.01"/>',

        /* devices */
        monitor:    '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        smartphone: '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
        tablet:     '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M12 18h.01"/>',
        laptop:     '<path d="M4 5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v11H4z"/><path d="M2 20h20"/>',

        /* actions */
        upload:     '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5M12 3v12"/>',
        download:   '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5M12 15V3"/>',
        refresh:    '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/>',
        repeat:     '<path d="M17 2l4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/>',
        trash:      '<path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
        plus:       '<path d="M12 5v14M5 12h14"/>',
        minus:      '<path d="M5 12h14"/>',
        search:     '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        edit:       '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        copy:       '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        eye:        '<path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/>',
        "eye-off":  '<path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10.5 7 10.5 7a18 18 0 0 1-3.3 4.2M6.6 6.6A18 18 0 0 0 1.5 11s4 7 10.5 7a10 10 0 0 0 4.4-1"/><path d="M2 2l20 20"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',

        /* content */
        image:      '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
        folder:     '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        link:       '<path d="M10 13a5 5 0 0 0 7.5.5l3-3A5 5 0 0 0 13.5 3.5l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3A5 5 0 0 0 10.5 20.5l1.7-1.7"/>',
        star:       '<path d="M12 2.5l2.9 5.9 6.6 1-4.8 4.6 1.2 6.5-5.9-3.1-5.9 3.1 1.2-6.5L2.5 9.4l6.6-1z"/>',
        bell:       '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        globe:      '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18z"/>',
        shirt:      '<path d="M16 3l4 2-2 4-2-1v13H8V8L6 9 4 5l4-2a4 4 0 0 0 8 0z"/>',
        palette:    '<path d="M12 3a9 9 0 1 0 0 18 1.6 1.6 0 0 0 1.6-1.6c0-.4-.2-.8-.4-1.1a1.6 1.6 0 0 1 1.2-2.7H16a5 5 0 0 0 5-5c0-4.1-4-7.6-9-7.6z"/><circle cx="7.5" cy="11.5" r="1"/><circle cx="10.5" cy="7.5" r="1"/><circle cx="15" cy="8.5" r="1"/>',

        /* ai / craft */
        sparkle:    '<path d="M12 3l1.8 4.9 4.9 1.8-4.9 1.8L12 16.4l-1.8-4.9L5.3 9.7l4.9-1.8z"/><path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z"/>',
        wand:       '<path d="M3 21L14 10"/><path d="M15 3.5V2M15 9V7.5M11.5 5.5H10M20 5.5h-1.5M17.7 8.2l1 1M17.7 2.8l1-1"/>',
        chip:       '<rect x="5" y="5" width="14" height="14" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
        bolt:       '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        layers:     '<path d="M12 2L2 7l10 5 10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>',
        sliders:    '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3"/><path d="M1 14h6M9 8h6M17 16h6"/>',

        /* navigation */
        home:       '<path d="M3 10l9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        menu:       '<path d="M3 6h18M3 12h18M3 18h18"/>',
        "chevron-right": '<path d="M9 18l6-6-6-6"/>',
        "chevron-left":  '<path d="M15 18l-6-6 6-6"/>',
        "chevron-down":  '<path d="M6 9l6 6 6-6"/>',
        "arrow-right":   '<path d="M5 12h14M12 5l7 7-7 7"/>',
        "arrow-left":    '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        "arrow-up":      '<path d="M12 19V5M5 12l7-7 7 7"/>',
        "arrow-down":    '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        external:   '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14L21 3"/>'
    };

    function svg(name, opts) {
        opts = opts || {};
        var body = PATHS[name];
        if (!body) {
            // Unknown name renders nothing rather than a broken glyph, and says
            // so in the console so the typo is findable.
            if (global.console) { console.warn("HNK.icon: unknown icon — " + name); }
            return "";
        }
        var size = opts.size || 20;
        var cls  = "hnk-ic" + (opts.cls ? " " + opts.cls : "");
        return '<svg class="' + cls + '" width="' + size + '" height="' + size + '"'
             + ' viewBox="0 0 24 24" fill="none" stroke="currentColor"'
             + ' stroke-width="' + (opts.weight || 1.6) + '"'
             + ' stroke-linecap="round" stroke-linejoin="round"'
             + ' aria-hidden="true" focusable="false">' + body + "</svg>";
    }

    function iconEl(name, opts) {
        var wrap = document.createElement("span");
        wrap.innerHTML = svg(name, opts);
        return wrap.firstChild;
    }

    /**
     * Replaces <i data-icon="key"></i> placeholders anywhere under root.
     * Lets static HTML declare icons without inlining SVG by hand.
     */
    function hydrate(root) {
        var nodes = (root || document).querySelectorAll("[data-icon]");
        for (var i = 0; i < nodes.length; i++) {
            var n = nodes[i];
            if (n.getAttribute("data-icon-done")) { continue; }
            n.innerHTML = svg(n.getAttribute("data-icon"), {
                size:   parseInt(n.getAttribute("data-icon-size"), 10) || 20,
                weight: parseFloat(n.getAttribute("data-icon-weight")) || 1.6
            });
            n.setAttribute("data-icon-done", "1");
        }
    }

    global.HNK = global.HNK || {};
    global.HNK.icon    = svg;
    global.HNK.iconEl  = iconEl;
    global.HNK.icons   = PATHS;
    global.HNK.hydrateIcons = hydrate;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () { hydrate(document); });
    } else {
        hydrate(document);
    }
})(window);
