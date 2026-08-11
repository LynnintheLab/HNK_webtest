/* Shared chrome for the account/billing/admin pages.
 *
 * Renders the topbar and the navigation once, so the three pages can't drift
 * apart. On laptop the sidebar is permanent; below 1024px it collapses behind
 * the menu button and opens as an overlay.
 */
(function (global) {
    "use strict";

    var HNK = global.HNK = global.HNK || {};

    /**
     * Where the admin panel lives. It runs on its own subdomain so the admin
     * session is a separate origin from the customer site.
     *
     * EDIT THIS if your admin subdomain is named differently. Set it to an
     * empty string to serve the admin panel from the main site instead, in
     * which case remove the admin host rules from .htaccess too.
     */
    var ADMIN_URL = "https://adminhnk.lynninthelab.space/";

    /** True when the page is being served by the admin host itself. */
    function onAdminHost() {
        if (!ADMIN_URL) { return false; }
        try {
            return new URL(ADMIN_URL).hostname.toLowerCase() === location.hostname.toLowerCase();
        } catch (e) {
            return false;
        }
    }

    var NAV = [
        { href: "app/",                  icon: "sparkle", label: "Studio",      key: "studio" },
        { href: "account/",              icon: "user",    label: "Account",     key: "account" },
        { href: "account/premium.html",  icon: "crown",   label: "Buy Premium", key: "premium" },
        { href: "account/orders.html",   icon: "receipt", label: "My Orders",   key: "orders" },
        { href: "admin/",                icon: "shield",  label: "Admin",       key: "admin", adminOnly: true }
    ];

    /**
     * @param {object} opts
     *   current  key of the active nav item
     *   user     the signed-in user (for role gating and the sign-out button)
     */
    HNK.renderShell = function (opts) {
        var user    = opts.user || {};
        var current = opts.current;

        // The admin host serves only the approval queue, so offering Studio and
        // billing links there would point at a customer site on the wrong
        // origin — a separate session the admin is not signed into.
        var adminHost = onAdminHost();

        var items = adminHost
            ? [{ href: "admin/", icon: "shield", label: "Payment approvals", key: "admin" }]
            : NAV.filter(function (n) { return !n.adminOnly || user.role === "admin"; });

        var links = items.map(function (n) {
            // The admin entry jumps hosts; everything else stays relative.
            var href = (n.key === "admin" && ADMIN_URL && !adminHost)
                ? ADMIN_URL
                : HNK.pathTo(n.href);
            return '<a class="navlink" href="' + HNK.esc(href) + '"'
                 + (n.key === current ? ' aria-current="page"' : "") + ">"
                 + HNK.icon(n.icon, { size: 18 })
                 + "<span>" + HNK.esc(n.label) + "</span></a>";
        }).join("");

        var topbar = document.createElement("header");
        topbar.className = "topbar";
        topbar.innerHTML =
              '<button class="navtoggle" id="navToggle" aria-label="Open menu" aria-expanded="false">'
            + HNK.icon("menu", { size: 20 }) + "</button>"
            + '<span class="brand">' + HNK.icon("sparkle", { size: 16 }) + " HNK Studio</span>"
            + '<span class="spacer"></span>'
            + '<button class="btn btn-ghost" id="signOut" style="min-height:38px;padding:0 var(--sp-3)">'
            + HNK.icon("log-out", { size: 18 })
            + '<span class="signout-label">Sign out</span></button>';

        var scrim = document.createElement("div");
        scrim.className = "scrim";
        scrim.id = "scrim";

        var sidebar = document.createElement("nav");
        sidebar.className = "sidebar";
        sidebar.id = "sidebar";
        sidebar.setAttribute("aria-label", "Sections");
        sidebar.innerHTML =
              '<div style="margin-bottom:var(--sp-4);padding:0 var(--sp-3)">'
            + '<div style="font-weight:600">' + HNK.esc(user.name || "") + "</div>"
            + '<div style="color:var(--muted);font-size:var(--fs-sm);word-break:break-all">'
            + HNK.esc(user.email || "") + "</div></div>"
            + links;

        var shell = document.querySelector(".shell");
        shell.insertBefore(sidebar, shell.firstChild);
        document.body.insertBefore(scrim, document.body.firstChild);
        document.body.insertBefore(topbar, document.body.firstChild);

        /* ---------------------------------------------------- interactions */

        var toggle = document.getElementById("navToggle");

        function setMenu(open) {
            sidebar.classList.toggle("open", open);
            scrim.classList.toggle("show", open);
            toggle.setAttribute("aria-expanded", String(open));
        }

        toggle.addEventListener("click", function () {
            setMenu(!sidebar.classList.contains("open"));
        });
        scrim.addEventListener("click", function () { setMenu(false); });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") { setMenu(false); }
        });

        /* Crossing into the laptop breakpoint makes the sidebar permanent, so
           drop the overlay state or the scrim would linger over the page. */
        var wide = global.matchMedia("(min-width: 1024px)");
        (wide.addEventListener ? wide.addEventListener.bind(wide, "change") : wide.addListener.bind(wide))(
            function (e) { if (e.matches) { setMenu(false); } }
        );

        document.getElementById("signOut").addEventListener("click", function () {
            HNK.api.logout().then(function () {
                location.replace(HNK.pathTo("auth/login.html"));
            });
        });
    };

    /** Small helper: a labelled row for the account information list. */
    HNK.kv = function (label, value) {
        return '<div class="kv"><dt>' + HNK.esc(label) + "</dt><dd>" + value + "</dd></div>";
    };
})(window);
