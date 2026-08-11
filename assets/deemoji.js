/* Swaps the app's emoji icons for the minimalist SVG set.
 *
 * Why at runtime rather than editing the source: the emoji live inside
 * nine-language translation tables and are injected through a mix of
 * textContent and innerHTML. Rewriting 800+ string literals in place would
 * risk mangling Burmese, Shan, Kachin, Thai, Chinese and Vietnamese copy, and
 * any SVG markup baked into a string would render as literal text wherever the
 * app assigns it with textContent. Walking the rendered DOM sidesteps both
 * problems and catches dynamically built content too.
 *
 * Plain typographic arrows are deliberately NOT in the map. "→" and "←" are
 * punctuation in this app ("Pose Match (Doc → Ref1)", "Text→Img"), not icons;
 * replacing them would turn prose into a run of pictures.
 */
(function (global) {
    "use strict";

    var MAP = {
        /* status */
        "⚠": "alert",     /* warn      */
        "✓": "check",     /* check     */
        "✕": "x",         /* close     */
        "✖": "x",

        /* flow / actions */
        "🔁": "repeat",      "🔄": "refresh",
        "🔀": "repeat",      "↺": "refresh",
        "↗": "external",
        "➡": "arrow-right",       "➜": "arrow-right",
        "⬇": "arrow-down",        "⬆": "arrow-up",
        "📤": "upload",      "🗑": "trash",
        "🔍": "search",      "🔗": "link",

        /* objects */
        "🔑": "key",         "📁": "folder",
        "🗂": "folder",      "📚": "folder",
        "🔔": "bell",        "🌐": "globe",
        "🕘": "clock",       "🕰": "clock",
        "💻": "laptop",      "📱": "smartphone",

        /* ai / craft */
        "🧠": "chip",        "🤖": "chip",
        "✨": "sparkle",           "✦": "sparkle",
        "🪄": "wand",        "⚡": "bolt",
        "🚀": "bolt",

        /* rating */
        "⭐": "star",  "★": "star",  "☆": "star",
        "💎": "star",  "🎂": "star",  "💍": "star",
        "🍎": "star",

        /* imagery */
        "🖼": "image",  "📷": "image",  "🎞": "image",
        "🏞": "image",  "🌆": "image",  "📰": "image",
        "🎬": "image",  "🌤": "image",

        /* styling */
        "🎨": "palette", "🖌": "palette", "💄": "palette",
        "👗": "shirt",   "👰": "shirt",   "💃": "shirt",
        "🕺": "shirt",
        "💇": "user",    "🦰": "user",
        "🧑": "user",    "👋": "user",
        "👁": "eye",

        /* controls */
        "🎚": "sliders", "🎛": "sliders", "⚙": "sliders",
        "🛠": "sliders", "🧰": "sliders",

        /* writing */
        "📝": "edit", "✍": "edit", "🔤": "edit", "✂": "edit",
        "💡": "info",

        /* decorative */
        "🌺": "sparkle", "🌸": "sparkle", "💐": "sparkle",
        "🎠": "sparkle", "💧": "sparkle"
    };

    /* Built once: matches any mapped glyph, plus a trailing variation selector
       so "️" doesn't survive as a stray character. */
    var RE = new RegExp(
        "(" + Object.keys(MAP).map(function (k) {
            return k.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        }).join("|") + ")\\uFE0F?", "g"
    );

    var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, INPUT: 1, SELECT: 1, OPTION: 1, CODE: 1, SVG: 1 };

    function skippable(node) {
        for (var p = node.parentNode; p && p.nodeType === 1; p = p.parentNode) {
            if (SKIP[p.nodeName] || SKIP[p.nodeName.toUpperCase()]) { return true; }
            if (p.isContentEditable) { return true; }
            if (p.getAttribute && p.getAttribute("data-no-icon") !== null) { return true; }
        }
        return false;
    }

    function convert(root) {
        if (!root || !global.HNK || !global.HNK.icon) { return; }

        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: function (n) {
                if (!n.nodeValue || n.nodeValue.length > 4000) { return NodeFilter.FILTER_REJECT; }
                RE.lastIndex = 0;
                if (!RE.test(n.nodeValue)) { return NodeFilter.FILTER_REJECT; }
                return skippable(n) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
            }
        });

        var hits = [], n;
        while ((n = walker.nextNode())) { hits.push(n); }

        hits.forEach(function (node) {
            var frag = document.createDocumentFragment();
            var text = node.nodeValue;
            var last = 0, m;

            RE.lastIndex = 0;
            while ((m = RE.exec(text)) !== null) {
                if (m.index > last) {
                    frag.appendChild(document.createTextNode(text.slice(last, m.index)));
                }
                var span = document.createElement("span");
                span.className = "hnk-emoji-ic";
                span.innerHTML = global.HNK.icon(MAP[m[1]], { size: 16 });
                frag.appendChild(span);
                last = m.index + m[0].length;
            }
            if (last < text.length) {
                frag.appendChild(document.createTextNode(text.slice(last)));
            }
            if (node.parentNode) { node.parentNode.replaceChild(frag, node); }
        });
    }

    /**
     * <option> can only hold text, so an SVG is impossible there. Strip the
     * glyph (and the space it was padding) instead of leaving the one emoji
     * on screen that everything else replaced.
     */
    function stripOptions(root) {
        var opts = (root.querySelectorAll ? root : document).querySelectorAll("option, optgroup");
        for (var i = 0; i < opts.length; i++) {
            var el = opts[i];
            RE.lastIndex = 0;
            var next = el.textContent.replace(RE, "").replace(/\s{2,}/g, " ").trim();
            if (next !== el.textContent) { el.textContent = next; }
            if (el.label) {
                RE.lastIndex = 0;
                el.label = el.label.replace(RE, "").replace(/\s{2,}/g, " ").trim();
            }
        }
    }

    function injectStyle() {
        if (document.getElementById("hnk-emoji-ic-style")) { return; }
        var s = document.createElement("style");
        s.id = "hnk-emoji-ic-style";
        s.textContent =
            ".hnk-emoji-ic{display:inline-flex;align-items:center;vertical-align:-.2em}" +
            ".hnk-emoji-ic .hnk-ic{width:1.05em;height:1.05em}" +
            /* The tab rail sizes its glyph via .ic; keep the SVG proportional. */
            ".tabb .ic .hnk-emoji-ic .hnk-ic{width:1em;height:1em}";
        document.head.appendChild(s);
    }

    /* Dynamic content: the app rebuilds whole pages on navigation, so batch
       mutations into one pass per frame instead of converting per node. */
    var queued = false;
    function schedule(roots) {
        if (queued) { return; }
        queued = true;
        requestAnimationFrame(function () {
            queued = false;
            roots.splice(0).forEach(function (r) { convert(r); stripOptions(r); });
        });
    }

    function start() {
        injectStyle();
        convert(document.body);
        stripOptions(document);

        var pending = [];
        new MutationObserver(function (records) {
            for (var i = 0; i < records.length; i++) {
                var added = records[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    if (added[j].nodeType === 1 || added[j].nodeType === 3) {
                        pending.push(added[j].nodeType === 3 ? added[j].parentNode : added[j]);
                    }
                }
            }
            if (pending.length) { schedule(pending); }
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }

    global.HNK = global.HNK || {};
    global.HNK.deEmoji = convert;
})(window);
