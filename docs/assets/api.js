/* HNK API client — thin wrapper over the PHP endpoints.
 *
 * Handles the three things every page would otherwise repeat: attaching the
 * CSRF header, carrying the device id, and turning an error payload into a
 * message a user can act on.
 */
(function (global) {
    "use strict";

    var HNK = global.HNK = global.HNK || {};

    /* Resolve /api/ regardless of how deep the current page sits. */
    var BASE = (function () {
        var p = location.pathname;
        var i = p.indexOf("/account/");
        if (i < 0) { i = p.indexOf("/admin/"); }
        if (i < 0) { i = p.indexOf("/auth/"); }
        if (i < 0) { i = p.indexOf("/app/"); }
        return (i >= 0 ? p.slice(0, i) : p.replace(/\/[^/]*$/, "")) + "/api/";
    })();

    var DEVICE_KEY = "hnk_device_id";

    /**
     * A random per-browser id, kept in localStorage. This names the seat; the
     * server counts seats. Clearing it looks like a new device, which is why
     * the limit is enforced server-side against the devices table.
     */
    function deviceId() {
        var id = null;
        try { id = localStorage.getItem(DEVICE_KEY); } catch (e) { /* private mode */ }
        if (!id || !/^[a-f0-9]{32}$/.test(id)) {
            var bytes = new Uint8Array(16);
            (global.crypto || global.msCrypto).getRandomValues(bytes);
            id = Array.prototype.map.call(bytes, function (b) {
                return ("0" + b.toString(16)).slice(-2);
            }).join("");
            try { localStorage.setItem(DEVICE_KEY, id); } catch (e) { /* ignore */ }
        }
        return id;
    }

    function cookie(name) {
        var m = document.cookie.match("(^|;)\\s*" + name + "\\s*=\\s*([^;]+)");
        return m ? m.pop() : "";
    }

    function request(endpoint, action, opts) {
        opts = opts || {};
        var url = BASE + endpoint + "?action=" + encodeURIComponent(action);
        if (opts.query) {
            Object.keys(opts.query).forEach(function (k) {
                url += "&" + encodeURIComponent(k) + "=" + encodeURIComponent(opts.query[k]);
            });
        }
        var init = { method: opts.method || "GET", credentials: "same-origin", headers: {} };

        if (init.method !== "GET") {
            init.headers["X-CSRF-Token"] = cookie("hnk_csrf");
        }
        if (opts.body instanceof FormData) {
            opts.body.append("device_id", deviceId());
            init.body = opts.body; // let the browser set the multipart boundary
        } else if (opts.body) {
            var payload = Object.assign({ device_id: deviceId() }, opts.body);
            init.headers["Content-Type"] = "application/json";
            init.body = JSON.stringify(payload);
        }

        return fetch(url, init).then(function (res) {
            return res.json().catch(function () {
                // A non-JSON body means PHP died before our handler ran, or the
                // host returned an error page. Say so plainly.
                throw errorOf("server_error",
                    "The server returned an unexpected response (HTTP " + res.status + ").");
            }).then(function (data) {
                if (!res.ok || data.error) {
                    throw errorOf(data.error || "server_error",
                        data.message || "Something went wrong. Please try again.");
                }
                return data;
            });
        }, function () {
            throw errorOf("network", "Can't reach the server. Check your connection and try again.");
        });
    }

    function errorOf(code, message) {
        var e = new Error(message);
        e.code = code;
        return e;
    }

    HNK.api = {
        deviceId: deviceId,

        me:     function ()  { return request("auth.php", "me"); },
        signup: function (b) { return request("auth.php", "signup", { method: "POST", body: b }); },
        login:  function (b) { return request("auth.php", "login",  { method: "POST", body: b }); },
        logout: function ()  { return request("auth.php", "logout", { method: "POST", body: {} }); },

        profile:        function ()  { return request("account.php", "profile"); },
        changePassword: function (b) { return request("account.php", "change_password", { method: "POST", body: b }); },
        devices:        function ()  { return request("account.php", "devices"); },
        revokeDevice:   function (id){ return request("account.php", "revoke_device", { method: "POST", body: { id: id } }); },

        plans:    function ()   { return request("purchase.php", "plans"); },
        submit:   function (fd) { return request("purchase.php", "submit", { method: "POST", body: fd }); },
        myOrders: function ()   { return request("purchase.php", "mine"); },

        adminStats:    function ()       { return request("admin.php", "stats"); },
        adminRequests: function (status) {
            return request("admin.php", "requests", { query: { status: status || "pending" } });
        },
        approve: function (id, note) { return request("admin.php", "approve", { method: "POST", body: { id: id, note: note || "" } }); },
        reject:  function (id, note) { return request("admin.php", "reject",  { method: "POST", body: { id: id, note: note || "" } }); },

        receiptUrl: function (id) { return BASE + "receipt.php?id=" + encodeURIComponent(id); },
        base: BASE
    };

    /* ------------------------------------------------------------ guards -- */

    function pathTo(rel) {
        return BASE.replace(/api\/$/, "") + rel;
    }

    /** Bounces to login when signed out. Resolves with the user otherwise. */
    HNK.requireUser = function () {
        return HNK.api.me().then(function (d) {
            if (!d.user) {
                location.replace(pathTo("auth/login.html?next=") + encodeURIComponent(location.pathname));
                return new Promise(function () {}); // never settles; page is navigating
            }
            return d.user;
        });
    };

    HNK.requireAdmin = function () {
        return HNK.requireUser().then(function (u) {
            if (u.role !== "admin") {
                location.replace(pathTo("account/"));
                return new Promise(function () {});
            }
            return u;
        });
    };

    HNK.pathTo = pathTo;

    /* ------------------------------------------------------------ format -- */

    HNK.fmt = {
        mmk: function (n) {
            return new Intl.NumberFormat("en-US").format(n) + " MMK";
        },
        date: function (s) {
            if (!s) { return "—"; }
            var d = new Date(String(s).replace(" ", "T") + "Z");
            return isNaN(d) ? String(s) : d.toLocaleDateString(undefined,
                { year: "numeric", month: "short", day: "numeric" });
        },
        dateTime: function (s) {
            if (!s) { return "—"; }
            var d = new Date(String(s).replace(" ", "T") + "Z");
            return isNaN(d) ? String(s) : d.toLocaleString(undefined,
                { year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" });
        },
        days: function (n) {
            return n + (n === 1 ? " day" : " days");
        }
    };

    /** Escapes text before it goes anywhere near innerHTML. */
    HNK.esc = function (s) {
        return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    };

    /** Shows a message in a .notice element and scrolls it into view. */
    HNK.notify = function (el, kind, message) {
        if (!el) { return; }
        el.className = "notice notice-" + kind;
        el.innerHTML = HNK.icon(kind === "err" ? "alert" : kind === "ok" ? "check-circle" : "info", { size: 16 })
            + "<span>" + HNK.esc(message) + "</span>";
        el.hidden = false;
        if (typeof el.scrollIntoView === "function") {
            el.scrollIntoView({ block: "nearest", behavior: "smooth" });
        }
    };

    HNK.clearNotice = function (el) { if (el) { el.hidden = true; } };

    /** Disables a button and swaps its label for a spinner while work is in flight. */
    HNK.busy = function (btn, on, labelWhenIdle) {
        if (!btn) { return; }
        if (on) {
            btn.dataset.label = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spin"></span>';
        } else {
            btn.disabled = false;
            btn.innerHTML = labelWhenIdle || btn.dataset.label || btn.innerHTML;
        }
    };
})(window);
