(function ($) {
    'use strict';

    var cfg = window.TRK_CONFIG || {};
    var groups = cfg.groups || {};
    var REFRESH_MS = 60000;
    var ROUTE_COLOR = '#29b6f6';
    var MODE_LABELS = { last: 'LAST', route: 'ROUTE', visit: 'VISIT', attendance: 'ATTENDANCE' };
    var mapEl = document.getElementById('trkMap');

    var engine = null;
    var mode = 'route';
    var lastKey = '';
    var timer = null;

    function esc(s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    }

    var CONNECT_MIN_M = 3;

    /** Closest point on polyline `line` ([lat, lng] pairs) to `p`; planar approximation, fine at street scale. */
    function nearestOnLine(p, line) {
        var k = Math.cos(p[0] * Math.PI / 180);
        var best = null;
        var bestD = Infinity;
        for (var i = 0; i < line.length; i++) {
            var a = line[i];
            var b = line[i + 1] || a;
            var ax = (a[1] - p[1]) * k, ay = a[0] - p[0];
            var dx = (b[1] - a[1]) * k, dy = b[0] - a[0];
            var len = dx * dx + dy * dy;
            var t = len ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / len)) : 0;
            var x = ax + t * dx, y = ay + t * dy;
            var d = x * x + y * y;
            if (d < bestD) {
                bestD = d;
                best = [a[0] + t * (b[0] - a[0]), a[1] + t * (b[1] - a[1])];
            }
        }
        return { point: best, meters: Math.sqrt(bestD) * 111320 };
    }

    /** Road-snapped lines miss pins logged off the road; link each such pin to the line. */
    function connectorsFor(pins, line) {
        var out = [];
        pins.forEach(function (p) {
            var n = nearestOnLine(p, line);
            if (n.point && n.meters > CONNECT_MIN_M) {
                out.push([p, n.point]);
            }
        });
        return out;
    }

    var MOVE_MS = 300000;
    var HOLD_MS = 3000;
    var moveStart = 0;

    /**
     * Drives the sales person's avatar along the drawn route from start to end, holds at the end, then repeats.
     * `add(pts)` appends drawn route geometry in travel order; `onMove([lat, lng])` places the avatar.
     */
    function trackMover(onMove) {
        var track = [];
        var cum = [];
        var raf = 0;
        function frame(now) {
            if (track.length > 1) {
                var total = cum[cum.length - 1];
                var d = Math.min(1, ((now - moveStart) % (MOVE_MS + HOLD_MS)) / MOVE_MS) * total;
                var i = 1;
                while (i < cum.length - 1 && cum[i] < d) i++;
                var seg = cum[i] - cum[i - 1];
                var t = seg ? (d - cum[i - 1]) / seg : 1;
                var a = track[i - 1], b = track[i];
                onMove([a[0] + t * (b[0] - a[0]), a[1] + t * (b[1] - a[1])]);
            }
            raf = requestAnimationFrame(frame);
        }
        raf = requestAnimationFrame(frame);
        return {
            add: function (pts) {
                pts.forEach(function (p) {
                    var last = track[track.length - 1];
                    if (last && last[0] === p[0] && last[1] === p[1]) return;
                    cum.push(last ? cum[cum.length - 1] + distM(last, p) : 0);
                    track.push(p);
                });
            },
            stop: function () { cancelAnimationFrame(raf); }
        };
    }

    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    /** "21-12-2026 15:02:10" -> "21 Dec 03:02 PM" */
    function prettyTime(t) {
        var m = /^(\d{2})-(\d{2})-(\d{4}) (\d{2}):(\d{2})/.exec(t || '');
        if (!m) return t || '';
        var h = parseInt(m[4], 10);
        var ap = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return m[1] + ' ' + MONTHS[parseInt(m[2], 10) - 1] + ' ' + (h < 10 ? '0' : '') + h + ':' + m[5] + ' ' + ap;
    }

    function popupHtml(p, userName, title, color) {
        return '<div class="trk-pop">'
            + '<div class="trk-pop-title">' + esc(title) + ' ' + esc(prettyTime(p.time)) + '</div>'
            + (userName ? '<div class="trk-pop-row"><b>Sales Person:</b> ' + esc(userName) + '</div>' : '')
            + '<div class="trk-pop-row"><b>Type:</b> <span class="trk-pop-type" style="--pin:' + esc(color) + '">' + esc(p.label) + '</span></div>'
            + (p.address ? '<div class="trk-pop-addr"><i class="fa-solid fa-location-dot"></i> <b>Address:</b> ' + esc(p.address) + '</div>' : '')
            + '<div class="trk-pop-row"><b>GPS:</b> ' + esc(p.lat) + ', ' + esc(p.lng) + '</div>'
            + (p.image ? '<a href="' + esc(p.image) + '" target="_blank" rel="noopener"><img class="trk-pop-img" src="' + esc(p.image) + '" alt=""></a>' : '')
            + '</div>';
    }

    function avatarHtml(user) {
        var inner = user && user.image
            ? '<img src="' + esc(user.image) + '" alt="">'
            : '<span>' + esc((user && user.name ? user.name : '?').charAt(0).toUpperCase()) + '</span>';
        return '<div class="trk-last-pin" title="' + esc(user && user.name ? user.name : '') + '">'
            + '<div class="trk-last-pin-face">' + inner + '</div>'
            + '<span class="trk-last-pin-badge"><i class="fa-solid fa-motorcycle"></i></span></div>';
    }

    /**
     * Turns API data into what to draw: pin items, the route line path,
     * and in route mode `current` = the latest point shown as the sales person's photo.
     */
    function buildPlan(data) {
        var pts = data.points || [];
        var users = data.users || {};
        var colorOf = function (p) { return (groups[p.group] || {}).color || '#6b7280'; };
        var lastPt = pts[pts.length - 1];
        var isPunch = function (p) { return [3, 4, 5].indexOf(p.type) !== -1; };
        if (lastPt && data.checkin_image && !isPunch(lastPt) && (data.mode === 'route' || data.mode === 'last')) {
            lastPt = $.extend({}, lastPt, { image: data.checkin_image });
            pts = pts.slice(0, -1).concat([lastPt]);
        }
        // Pins with identical coordinates would hide each other, so they share one pin listing every entry.
        var items = [];
        pts.forEach(function (p, i) {
            var user = users[p.user_id] || {};
            var color = colorOf(p);
            var html = popupHtml(p, user.name || '', (i + 1) + ')', color);
            var same = items.filter(function (it) { return it.lat === p.lat && it.lng === p.lng; })[0];
            if (same) {
                same.color = color;
                same.count++;
                same.popup += '<hr class="trk-pop-sep">' + html;
                return;
            }
            items.push({ lat: p.lat, lng: p.lng, color: color, count: 1, popup: html });
        });
        var current = null;
        // An attendance punch already shows its own pin there, so no extra avatar on it.
        if (data.mode === 'route' && lastPt && !isPunch(lastPt)) {
            var lastUser = users[lastPt.user_id] || {};
            current = {
                lat: lastPt.lat,
                lng: lastPt.lng,
                avatar: avatarHtml($.extend({}, lastUser, { image: data.checkin_image || lastUser.image }))
            };
        }
        var paths = [];
        if (data.mode === 'route') {
            paths = attendanceSessions(pts).map(routePath).filter(function (path) { return path.length > 1; });
        }
        return { items: items, paths: paths, current: current };
    }

    var MIN_STEP_M = 15;
    var JUMP_M = 300;
    var MAX_SPEED_MS = 35;
    var BACKGROUND_TYPES = [24, 25, 26];

    /** "21-12-2026 15:02:10" -> epoch ms (0 when unparsable). */
    function timeMs(t) {
        var m = /^(\d{2})-(\d{2})-(\d{4}) (\d{2}):(\d{2}):(\d{2})/.exec(t || '');
        return m ? new Date(+m[3], m[2] - 1, +m[1], +m[4], +m[5], +m[6]).getTime() : 0;
    }
    // Fixes closer than DIRECT_M are joined as recorded, keeping the side of the road the person used.
    var DIRECT_M = 150;
    // A wider gap is road-routed, unless the road between is this close to straight.
    var STRAIGHT_RATIO = 1.15;
    // A road route this much longer than the gap is a detour (one-way / U-turn loop), not the path travelled.
    var DETOUR_RATIO = 2;

    function distM(a, b) {
        var k = Math.cos(a[0] * Math.PI / 180);
        var dx = (b[1] - a[1]) * k, dy = b[0] - a[0];
        return Math.sqrt(dx * dx + dy * dy) * 111320;
    }

    function lineLength(line) {
        var m = 0;
        for (var i = 1; i < line.length; i++) m += distM(line[i - 1], line[i]);
        return m;
    }

    /**
     * Drops GPS noise from the line: a background fix that jumps away and straight back faster than
     * MAX_SPEED_MS allows,
     * and background fixes within MIN_STEP_M of the previous kept one (standing at a visit).
     * Event fixes (visit, attendance, ...) are always kept so the line passes through their pins.
     */
    function routePath(session) {
        var raw = session.filter(function (p, i) {
            var a = session[i - 1], c = session[i + 1];
            if (!a || !c || BACKGROUND_TYPES.indexOf(p.type) === -1) return true;
            var b = [p.lat, p.lng];
            var ab = distM([a.lat, a.lng], b), bc = distM(b, [c.lat, c.lng]);
            var outAndBack = ab > JUMP_M && bc > JUMP_M && distM([a.lat, a.lng], [c.lat, c.lng]) < 0.5 * Math.min(ab, bc);
            var secs = (timeMs(c.time) - timeMs(a.time)) / 1000;
            return !(outAndBack && (ab + bc) > MAX_SPEED_MS * Math.max(secs, 0));
        });

        var path = [];
        raw.forEach(function (p, i) {
            var pt = [p.lat, p.lng];
            var prev = path[path.length - 1];
            var isEvent = BACKGROUND_TYPES.indexOf(p.type) === -1;
            if (prev && prev[0] === pt[0] && prev[1] === pt[1]) return;
            if (!prev || isEvent || i === raw.length - 1 || distM(prev, pt) >= MIN_STEP_M) {
                path.push(pt);
            }
        });
        return path;
    }

    /**
     * Route line runs Attendance In -> Attendance Out (or auto out); an open session runs to the latest point.
     * Several punch sessions in a day give several lines. Days without any Attendance In keep one full-day line.
     */
    function attendanceSessions(pts) {
        var hasIn = pts.some(function (p) { return p.type === 3; });
        if (!hasIn) {
            return [pts];
        }
        var sessions = [];
        var cur = null;
        pts.forEach(function (p) {
            if (p.type === 3 && !cur) {
                cur = [];
                sessions.push(cur);
            }
            if (!cur) return;
            cur.push(p);
            if (p.type === 4 || p.type === 5) {
                cur = null;
            }
        });
        return sessions;
    }

    var pairCache = {};

    /**
     * Draws `path` ([lat, lng] pairs) as the recorded GPS trail. Gaps wider than DIRECT_M go through
     * `routePair(a, b)` (resolves a road line of [lat, lng] pairs, or null) so they follow the road.
     * `out` = { alive(), line(pts), segment(pair, roadLine) }.
     */
    function drawTrail(path, routePair, out) {
        var runs = [];
        for (var i = 0; i < path.length - 1; i++) {
            var a = path[i], b = path[i + 1];
            var direct = distM(a, b) <= DIRECT_M;
            var last = runs[runs.length - 1];
            if (direct && last && last.direct) {
                last.pts.push(b);
            } else {
                runs.push({ direct: direct, pts: [a, b] });
            }
        }
        return runs.reduce(function (p, run) {
            return p.then(function () {
                if (!out.alive()) return;
                if (run.direct) {
                    out.line(run.pts);
                    return;
                }
                var a = run.pts[0], b = run.pts[1];
                var key = a.join(',') + '>' + b.join(',');
                var get = pairCache[key] ? Promise.resolve(pairCache[key]) : routePair(a, b);
                return get.then(function (seg) {
                    if (seg) pairCache[key] = seg;
                    if (!out.alive()) return;
                    var gap = distM(a, b);
                    var roadLen = seg && seg.length > 1 ? lineLength(seg) : 0;
                    if (!roadLen || roadLen <= STRAIGHT_RATIO * gap || roadLen > DETOUR_RATIO * gap) {
                        out.line(run.pts);
                        return;
                    }
                    out.segment(run.pts, seg);
                });
            });
        }, Promise.resolve());
    }

    /* ---------- Google Maps (hybrid tiles, route snapped to roads) ---------- */

    function googleEngine() {
        var g = window.google.maps;
        var map = new g.Map(mapEl, {
            center: { lat: 22.3, lng: 72.6 },
            zoom: 6,
            mapTypeId: 'hybrid',
            streetViewControl: false,
            mapTypeControl: true,
            fullscreenControl: true
        });
        var info = new g.InfoWindow();
        var directions = new g.DirectionsService();
        var markers = [];
        var overlays = [];
        var lines = [];
        var drawToken = 0;
        var mover = null;

        function AvatarPin(pos, html, lift) {
            this.pos = pos;
            this.html = html;
            this.lift = lift || 0;
        }
        AvatarPin.prototype = new g.OverlayView();
        AvatarPin.prototype.onAdd = function () {
            this.div = document.createElement('div');
            this.div.className = 'trk-gm-last';
            this.div.innerHTML = this.html;
            this.getPanes().overlayLayer.appendChild(this.div);
        };
        AvatarPin.prototype.draw = function () {
            var pt = this.getProjection().fromLatLngToDivPixel(this.pos);
            if (pt && this.div) {
                this.div.style.left = (pt.x - 23) + 'px';
                this.div.style.top = (pt.y - 58 - this.lift) + 'px';
            }
        };
        AvatarPin.prototype.setPosition = function (pos) {
            this.pos = pos;
            if (this.getProjection()) this.draw();
        };
        AvatarPin.prototype.onRemove = function () {
            if (this.div && this.div.parentNode) {
                this.div.parentNode.removeChild(this.div);
            }
            this.div = null;
        };

        function pinIcon(color) {
            var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="36" viewBox="0 0 24 36">'
                + '<path d="M12 0C5.4 0 0 5.4 0 12c0 9 12 24 12 24s12-15 12-24C24 5.4 18.6 0 12 0z" fill="' + color + '" stroke="#333" stroke-width="1"/>'
                + '<circle cx="12" cy="12" r="4.5" fill="#1f2937"/></svg>';
            return {
                url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
                scaledSize: new g.Size(22, 33),
                anchor: new g.Point(11, 33),
                labelOrigin: new g.Point(11, 11)
            };
        }

        function clearAll() {
            drawToken++;
            if (mover) mover.stop();
            mover = null;
            markers.concat(overlays, lines).forEach(function (o) { o.setMap(null); });
            markers = [];
            overlays = [];
            lines = [];
        }

        function toLatLng(p) { return new g.LatLng(p[0], p[1]); }

        function addLine(path) {
            lines.push(new g.Polyline({
                path: path.map(toLatLng),
                strokeColor: ROUTE_COLOR,
                strokeOpacity: 0.95,
                strokeWeight: 5,
                map: map
            }));
        }

        function addSegment(pair, seg) {
            addLine(seg);
            connectorsFor(pair, seg).forEach(function (c) {
                lines.push(new g.Polyline({
                    path: c.map(toLatLng),
                    strokeOpacity: 0,
                    icons: [{
                        icon: { path: 'M 0,-1 0,1', strokeColor: ROUTE_COLOR, strokeOpacity: 1, strokeWeight: 3, scale: 3 },
                        offset: '0',
                        repeat: '10px'
                    }],
                    map: map
                }));
            });
        }

        function routePair(a, b) {
            return new Promise(function (resolve) {
                directions.route({
                    origin: toLatLng(a),
                    destination: toLatLng(b),
                    // DRIVING obeys divided roads, so a fix on the other carriageway adds a U-turn loop.
                    travelMode: g.TravelMode.WALKING
                }, function (res, status) {
                    var r = status === 'OK' && res.routes && res.routes[0];
                    resolve(r ? r.overview_path.map(function (ll) { return [ll.lat(), ll.lng()]; }) : null);
                });
            });
        }

        function drawRoute(path, track) {
            var token = drawToken;
            drawTrail(path, routePair, {
                alive: function () { return token === drawToken; },
                line: function (pts) { addLine(pts); if (track) track.add(pts); },
                segment: function (pair, seg) { addSegment(pair, seg); if (track) track.add(seg); }
            });
        }

        function openInfo(html, pos, anchor) {
            info.setContent(html);
            if (anchor) {
                info.open({ map: map, anchor: anchor });
            } else {
                info.setPosition(pos);
                info.open({ map: map });
            }
        }

        return {
            render: function (plan, fit) {
                clearAll();
                var b = new g.LatLngBounds();
                plan.items.forEach(function (it) {
                    var pos = new g.LatLng(it.lat, it.lng);
                    b.extend(pos);
                    var m = new g.Marker({
                        position: pos,
                        icon: pinIcon(it.color),
                        label: it.count > 1 ? { text: String(it.count), color: '#fff', fontSize: '10px', fontWeight: '700' } : null,
                        map: map
                    });
                    m.addListener('click', function () { openInfo(it.popup, pos, m); });
                    markers.push(m);
                });
                if (fit || !moveStart) moveStart = performance.now();
                if (plan.current) {
                    var cur = plan.current;
                    var ov = new AvatarPin(new g.LatLng(cur.lat, cur.lng), cur.avatar, 0);
                    ov.setMap(map);
                    overlays.push(ov);
                    mover = trackMover(function (p) { ov.setPosition(toLatLng(p)); });
                }
                plan.paths.forEach(function (path, i) {
                    drawRoute(path, i === plan.paths.length - 1 ? mover : null);
                });
                if (fit && plan.items.length) {
                    map.fitBounds(b, 40);
                    if (plan.items.length === 1) map.setZoom(16);
                }
            }
        };
    }

    /* ---------- Leaflet fallback (Google hybrid tiles, route snapped to roads via OSRM) ---------- */

    // Foot profile for the same reason as WALKING in the Google engine.
    var OSRM_URL = 'https://routing.openstreetmap.de/routed-foot/route/v1/driving/';

    function leafletEngine() {
        var map = L.map(mapEl, { zoomControl: true, maxZoom: 20 }).setView([22.3, 72.6], 6);
        var gTiles = function (lyrs) {
            return L.tileLayer('https://mt{s}.google.com/vt/lyrs=' + lyrs + '&hl=en&x={x}&y={y}&z={z}', {
                subdomains: ['0', '1', '2', '3'],
                maxZoom: 20,
                attribution: 'Map data &copy; Google'
            });
        };
        var hybrid = gTiles('y').addTo(map);
        var street = gTiles('m');
        L.control.layers({ 'Satellite': hybrid, 'Street': street }, null, { position: 'bottomleft' }).addTo(map);

        var routeLayer = L.layerGroup().addTo(map);
        var pinLayer = L.layerGroup().addTo(map);
        var drawToken = 0;

        if (window.ResizeObserver) {
            new ResizeObserver(function () { map.invalidateSize(); }).observe(mapEl);
        }

        function icon(html, size, anchor) {
            return L.divIcon({ className: 'trk-div-icon', html: html, iconSize: size, iconAnchor: anchor, popupAnchor: [0, -anchor[1] + 4] });
        }

        function addLine(path) {
            L.polyline(path, { color: ROUTE_COLOR, weight: 5, opacity: 0.95 }).addTo(routeLayer);
        }

        function addSegment(pair, seg) {
            addLine(seg);
            connectorsFor(pair, seg).forEach(function (c) {
                L.polyline(c, { color: ROUTE_COLOR, weight: 3, opacity: 0.95, dashArray: '6 6' }).addTo(routeLayer);
            });
        }

        function routePair(a, b) {
            return new Promise(function (resolve) {
                $.getJSON(OSRM_URL + a[1] + ',' + a[0] + ';' + b[1] + ',' + b[0], { overview: 'full', geometries: 'geojson' })
                    .done(function (res) {
                        var r = res && res.code === 'Ok' && res.routes && res.routes[0];
                        resolve(r ? r.geometry.coordinates.map(function (c) { return [c[1], c[0]]; }) : null);
                    })
                    .fail(function () { resolve(null); });
            });
        }

        function drawRoute(path, track) {
            var token = drawToken;
            drawTrail(path, routePair, {
                alive: function () { return token === drawToken; },
                line: function (pts) { addLine(pts); if (track) track.add(pts); },
                segment: function (pair, seg) { addSegment(pair, seg); if (track) track.add(seg); }
            });
        }

        var mover = null;

        return {
            render: function (plan, fit) {
                drawToken++;
                if (mover) mover.stop();
                mover = null;
                if (fit || !moveStart) moveStart = performance.now();
                routeLayer.clearLayers();
                pinLayer.clearLayers();
                plan.items.forEach(function (it) {
                    L.marker([it.lat, it.lng], {
                        icon: icon('<i class="trk-pin" style="--pin:' + it.color + '"></i>'
                            + (it.count > 1 ? '<b class="trk-pin-count">' + it.count + '</b>' : ''), [22, 30], [11, 29])
                    }).bindPopup(it.popup).addTo(pinLayer);
                });
                if (plan.current) {
                    var avatar = L.marker([plan.current.lat, plan.current.lng], {
                        icon: icon(plan.current.avatar, [46, 58], [23, 58]),
                        zIndexOffset: 10000,
                        interactive: false
                    }).addTo(pinLayer);
                    mover = trackMover(function (p) { avatar.setLatLng(p); });
                }
                plan.paths.forEach(function (path, i) {
                    drawRoute(path, i === plan.paths.length - 1 ? mover : null);
                });
                if (fit && plan.items.length) {
                    map.fitBounds(L.latLngBounds(plan.items.map(function (it) { return [it.lat, it.lng]; })).pad(0.15), { maxZoom: 16 });
                }
            }
        };
    }

    /* ---------- Visit table ---------- */

    var visitView = 'table';
    var lastPlan = null;

    function imgCell(url) {
        return url
            ? '<a href="' + esc(url) + '" target="_blank" rel="noopener"><img class="trk-visit-img" src="' + esc(url) + '" alt=""></a>'
            : '';
    }

    var REPORTS = {
        visit: {
            title: 'Visit',
            cols: ['No.', 'Company Name', 'Customer Name', 'Mobile No.', 'Date and Time', 'Visit Start Address',
                'Visit Start Image', 'Visit Start Time', 'Visit Stop Address', 'Visit Stop Image', 'Visit Stop Time'],
            empty: 'No visits found for this date.',
            unit: ' visit(s)'
        },
        attendance: {
            title: 'Attendance',
            cols: ['Time', 'In / Out', 'Address', 'Image'],
            empty: 'No attendance found for this date.',
            unit: ' punch(es)'
        }
    };

    function visitRowsHtml(rows) {
        return (rows || []).map(function (v) {
            var customer = v.customer_url && v.customer
                ? '<a href="' + esc(v.customer_url) + '" target="_blank" rel="noopener">' + esc(v.customer) + '</a>'
                : esc(v.customer);
            return '<tr class="crm-dt-row">'
                + '<td>' + esc(v.id) + '</td>'
                + '<td class="crm-col-wrap">' + esc(v.company) + '</td>'
                + '<td class="crm-col-wrap">' + customer + '</td>'
                + '<td>' + esc(v.mobile) + '</td>'
                + '<td>' + esc(v.created) + '</td>'
                + '<td class="crm-col-wrap trk-visit-addr">' + esc(v.start_address) + '</td>'
                + '<td>' + imgCell(v.start_image) + '</td>'
                + '<td>' + esc(v.start_time) + '</td>'
                + '<td class="crm-col-wrap trk-visit-addr">' + esc(v.stop_address) + '</td>'
                + '<td>' + imgCell(v.stop_image) + '</td>'
                + '<td>' + esc(v.stop_time) + '</td>'
                + '</tr>';
        }).join('');
    }

    function attendanceRowsHtml(rows) {
        return (rows || []).map(function (a) {
            return '<tr class="crm-dt-row">'
                + '<td class="trk-att-time">' + esc(a.time) + '</td>'
                + '<td class="trk-att-type">' + esc(a.type) + '</td>'
                + '<td class="crm-col-wrap trk-visit-addr">' + esc(a.address) + '</td>'
                + '<td class="trk-att-img">' + imgCell(a.image) + '</td>'
                + '</tr>';
        }).join('');
    }

    function renderReport(res) {
        var rep = REPORTS[res.mode];
        var rows = (res.mode === 'visit' ? res.visits : res.attendance) || [];
        var html = res.mode === 'visit' ? visitRowsHtml(rows) : attendanceRowsHtml(rows);
        $('#trkReportTitle').text(rep.title);
        $('#trkReportThead').html('<tr>' + rep.cols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr>');
        $('#trkVisitBody').html(html || '<tr><td colspan="' + rep.cols.length + '" class="trk-visit-empty">' + esc(rep.empty) + '</td></tr>');
        $('#trkVisitMeta').text(rep.title + '    Sales Person: ' + $('#trkUser option:selected').text().trim() + '    Date: ' + ($('#trkDate').val() || cfg.today));
        $('#trkCount').text(rows.length ? rows.length + rep.unit : '');
    }

    function applyView() {
        var isReport = !!REPORTS[mode];
        var showTable = isReport && visitView === 'table';
        $('#trkReportTitle').text(isReport ? REPORTS[mode].title : '');
        $('#trkViewToggle').prop('hidden', !isReport);
        $('#trkViewToggle [data-view]').removeClass('is-active').filter('[data-view="' + visitView + '"]').addClass('is-active');
        $('#trkVisitHead, #trkVisit').prop('hidden', !showTable);
        $('#trkMapWrap').toggle(!showTable);
    }

    /* ---------- Data + controls ---------- */

    function load(fit) {
        var userId = $('#trkUser').val() || '';
        var date = $('#trkDate').val() || cfg.today;
        var key = mode + '|' + userId + '|' + date;
        if (key !== lastKey) {
            fit = true;
            lastKey = key;
        }
        clearTimeout(timer);
        $.getJSON(cfg.ajaxUrl, { mode: mode, user_id: userId, date: date })
            .done(function (res) {
                if (!res || !res.success) {
                    if (window.toastr) toastr.error((res && res.message) || 'Unable to load tracking.');
                    res = { mode: mode, points: [] };
                }
                var pts = res.points || [];
                $('#trkLastUpdate').text(res.last_update || '-');
                $('#trkEmpty').prop('hidden', pts.length > 0);
                if (REPORTS[res.mode]) {
                    renderReport(res);
                } else {
                    $('#trkCount').text(pts.length ? pts.length + ' location(s)' : '');
                }
                lastPlan = buildPlan(res);
                engine.render(lastPlan, fit, key);
            })
            .fail(function () {
                if (window.toastr) toastr.error('Unable to load tracking.');
            });
        if (date === cfg.today) {
            timer = setTimeout(function () { load(false); }, REFRESH_MS);
        }
    }

    function setMode(next) {
        mode = MODE_LABELS[next] ? next : 'route';
        $('#trkModeLabel').text(MODE_LABELS[mode]);
        $('#trkModeMenu [data-mode]').removeClass('is-active').filter('[data-mode="' + mode + '"]').addClass('is-active');
        if (mode === 'last') {
            var dateEl = document.getElementById('trkDate');
            if (dateEl._flatpickr) {
                dateEl._flatpickr.setDate(cfg.today, false);
            } else {
                dateEl.value = cfg.today;
            }
        }
        $('#trkDate').prop('disabled', mode === 'last');
        visitView = 'table';
        applyView();
        load(true);
    }

    function start(eng) {
        engine = eng;
        $('#trkUser, #trkDate').on('change', function () { load(false); });
        $('#trkModeBtn').on('click', function (e) {
            e.stopPropagation();
            var open = $('#trkModeMenu').prop('hidden');
            $('#trkModeMenu').prop('hidden', !open);
            $(this).attr('aria-expanded', open ? 'true' : 'false');
        });
        $('#trkModeMenu').on('click', '[data-mode]', function () {
            $('#trkModeMenu').prop('hidden', true);
            $('#trkModeBtn').attr('aria-expanded', 'false');
            setMode($(this).data('mode'));
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#trkMode').length) {
                $('#trkModeMenu').prop('hidden', true);
                $('#trkModeBtn').attr('aria-expanded', 'false');
            }
        });
        $('#trkLegendBtn').on('click', function () {
            $('#trkLegend').toggleClass('is-hidden');
        });
        $('#trkViewToggle').on('click', '[data-view]', function () {
            visitView = visitView === 'map' ? 'table' : 'map';
            applyView();
            if (visitView === 'map' && lastPlan) {
                engine.render(lastPlan, true, lastKey);
            }
        });
        $('#trkPrintBtn').on('click', function () { window.print(); });
        applyView();
        load(true);
    }

    if (cfg.googleKey) {
        window.trkGoogleReady = function () { start(googleEngine()); };
        window.gm_authFailure = function () {
            if (window.toastr) toastr.error('Google Maps API key is invalid or not enabled for Maps JavaScript API.');
        };
        var s = document.createElement('script');
        s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(cfg.googleKey) + '&callback=trkGoogleReady';
        s.async = true;
        s.onerror = function () { start(leafletEngine()); };
        document.head.appendChild(s);
    } else {
        start(leafletEngine());
    }
})(window.jQuery);
