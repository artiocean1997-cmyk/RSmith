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
            + '<div class="trk-last-pin-face">' + inner + '</div></div>';
    }

    /**
     * Turns API data into what to draw: pin items, the route line path,
     * and in route mode `current` = the latest point shown as the sales person's photo.
     */
    function buildPlan(data) {
        var pts = data.points || [];
        var users = data.users || {};
        var colorOf = function (p) { return (groups[p.group] || {}).color || '#6b7280'; };
        var items = pts.map(function (p, i) {
            var user = users[p.user_id] || {};
            var color = colorOf(p);
            return {
                lat: p.lat,
                lng: p.lng,
                color: color,
                popup: popupHtml(p, user.name || '', (i + 1) + ')', color)
            };
        });
        var current = null;
        var lastPt = pts[pts.length - 1];
        // An attendance punch already shows its own pin there, so no extra avatar on it.
        if (data.mode === 'route' && lastPt && [3, 4, 5].indexOf(lastPt.type) === -1) {
            var lastUser = users[lastPt.user_id] || {};
            current = {
                lat: lastPt.lat,
                lng: lastPt.lng,
                popup: popupHtml(lastPt, lastUser.name || '', 'Current Location:', colorOf(lastPt)),
                avatar: avatarHtml(lastUser)
            };
        }
        var paths = [];
        if (data.mode === 'route') {
            paths = attendanceSessions(pts).map(function (session) {
                var path = [];
                session.forEach(function (p) {
                    var prev = path[path.length - 1];
                    if (!prev || prev[0] !== p.lat || prev[1] !== p.lng) {
                        path.push([p.lat, p.lng]);
                    }
                });
                return path;
            }).filter(function (path) { return path.length > 1; });
        }
        return { items: items, paths: paths, current: current };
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
        var routeCache = {};
        var drawToken = 0;

        function AvatarPin(pos, html, onClick, lift) {
            this.pos = pos;
            this.html = html;
            this.onClick = onClick;
            this.lift = lift || 0;
        }
        AvatarPin.prototype = new g.OverlayView();
        AvatarPin.prototype.onAdd = function () {
            this.div = document.createElement('div');
            this.div.className = 'trk-gm-last';
            this.div.innerHTML = this.html;
            this.div.addEventListener('click', this.onClick);
            this.getPanes().overlayMouseTarget.appendChild(this.div);
        };
        AvatarPin.prototype.draw = function () {
            var pt = this.getProjection().fromLatLngToDivPixel(this.pos);
            if (pt && this.div) {
                this.div.style.left = (pt.x - 23) + 'px';
                this.div.style.top = (pt.y - 58 - this.lift) + 'px';
            }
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
                anchor: new g.Point(11, 33)
            };
        }

        function clearAll() {
            drawToken++;
            markers.concat(overlays, lines).forEach(function (o) { o.setMap(null); });
            markers = [];
            overlays = [];
            lines = [];
        }

        function addLine(path) {
            lines.push(new g.Polyline({
                path: path,
                strokeColor: ROUTE_COLOR,
                strokeOpacity: 0.95,
                strokeWeight: 5,
                map: map
            }));
        }

        function toPair(ll) { return [ll.lat(), ll.lng()]; }

        function addSegment(chunk, seg) {
            addLine(seg);
            connectorsFor(chunk.map(toPair), seg.map(toPair)).forEach(function (c) {
                lines.push(new g.Polyline({
                    path: c.map(function (p) { return new g.LatLng(p[0], p[1]); }),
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

        // Directions allows origin + 23 waypoints + destination per request; consecutive chunks share an endpoint.
        function chunks(path) {
            var out = [];
            for (var i = 0; i < path.length - 1; i += 24) {
                out.push(path.slice(i, Math.min(i + 25, path.length)));
            }
            return out;
        }

        function routeChunk(chunk) {
            return new Promise(function (resolve) {
                directions.route({
                    origin: chunk[0],
                    destination: chunk[chunk.length - 1],
                    waypoints: chunk.slice(1, -1).map(function (ll) { return { location: ll, stopover: false }; }),
                    travelMode: g.TravelMode.DRIVING
                }, function (res, status) {
                    resolve(status === 'OK' && res.routes && res.routes[0] ? res.routes[0].overview_path : chunk);
                });
            });
        }

        function drawRoute(path, cacheKey) {
            var token = drawToken;
            if (routeCache[cacheKey]) {
                routeCache[cacheKey].forEach(function (d) { addSegment(d.chunk, d.seg); });
                return;
            }
            var done = [];
            chunks(path).reduce(function (p, chunk) {
                return p.then(function () {
                    return routeChunk(chunk).then(function (seg) {
                        if (token !== drawToken) return;
                        done.push({ chunk: chunk, seg: seg });
                        addSegment(chunk, seg);
                    });
                });
            }, Promise.resolve()).then(function () {
                if (token === drawToken) {
                    routeCache[cacheKey] = done;
                }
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
            render: function (plan, fit, cacheKey) {
                clearAll();
                var b = new g.LatLngBounds();
                plan.items.forEach(function (it) {
                    var pos = new g.LatLng(it.lat, it.lng);
                    b.extend(pos);
                    var m = new g.Marker({ position: pos, icon: pinIcon(it.color), map: map });
                    m.addListener('click', function () { openInfo(it.popup, pos, m); });
                    markers.push(m);
                });
                if (plan.current) {
                    var cur = plan.current;
                    var curPos = new g.LatLng(cur.lat, cur.lng);
                    var ov = new AvatarPin(curPos, cur.avatar, function () { openInfo(cur.popup, curPos); }, 31);
                    ov.setMap(map);
                    overlays.push(ov);
                }
                plan.paths.forEach(function (path, i) {
                    drawRoute(path.map(function (p) { return new g.LatLng(p[0], p[1]); }), cacheKey + '|' + i + '|' + path.length);
                });
                if (fit && plan.items.length) {
                    map.fitBounds(b, 40);
                    if (plan.items.length === 1) map.setZoom(16);
                }
            }
        };
    }

    /* ---------- Leaflet fallback (Google hybrid tiles, route snapped to roads via OSRM) ---------- */

    var OSRM_URL = 'https://router.project-osrm.org/route/v1/driving/';
    var OSRM_CHUNK = 80;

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
        var routeCache = {};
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

        function addSegment(chunk, seg) {
            addLine(seg);
            connectorsFor(chunk, seg).forEach(function (c) {
                L.polyline(c, { color: ROUTE_COLOR, weight: 3, opacity: 0.95, dashArray: '6 6' }).addTo(routeLayer);
            });
        }

        // Consecutive chunks share an endpoint so the snapped line stays continuous.
        function routeChunk(chunk) {
            var coords = chunk.map(function (p) { return p[1] + ',' + p[0]; }).join(';');
            return $.getJSON(OSRM_URL + coords, { overview: 'full', geometries: 'geojson' })
                .then(function (res) {
                    var r = res && res.code === 'Ok' && res.routes && res.routes[0];
                    return r ? r.geometry.coordinates.map(function (c) { return [c[1], c[0]]; }) : chunk;
                }, function () {
                    return $.Deferred().resolve(chunk).promise();
                });
        }

        function drawRoute(path, cacheKey) {
            var token = drawToken;
            if (routeCache[cacheKey]) {
                routeCache[cacheKey].forEach(function (d) { addSegment(d.chunk, d.seg); });
                return;
            }
            var chunks = [];
            for (var i = 0; i < path.length - 1; i += OSRM_CHUNK - 1) {
                chunks.push(path.slice(i, Math.min(i + OSRM_CHUNK, path.length)));
            }
            var done = [];
            chunks.reduce(function (p, chunk) {
                return p.then(function () {
                    return routeChunk(chunk).then(function (seg) {
                        if (token !== drawToken) return;
                        done.push({ chunk: chunk, seg: seg });
                        addSegment(chunk, seg);
                    });
                });
            }, $.Deferred().resolve().promise()).then(function () {
                if (token === drawToken) {
                    routeCache[cacheKey] = done;
                }
            });
        }

        return {
            render: function (plan, fit, cacheKey) {
                drawToken++;
                routeLayer.clearLayers();
                pinLayer.clearLayers();
                plan.paths.forEach(function (path, i) {
                    drawRoute(path, cacheKey + '|' + i + '|' + path.length);
                });
                plan.items.forEach(function (it) {
                    L.marker([it.lat, it.lng], {
                        icon: icon('<i class="trk-pin" style="--pin:' + it.color + '"></i>', [22, 30], [11, 29])
                    }).bindPopup(it.popup).addTo(pinLayer);
                });
                if (plan.current) {
                    L.marker([plan.current.lat, plan.current.lng], {
                        icon: icon(plan.current.avatar, [46, 58], [23, 58 + 28]),
                        zIndexOffset: 10000
                    }).bindPopup(plan.current.popup).addTo(pinLayer);
                }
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
            return '<tr>'
                + '<td>' + esc(v.id) + '</td>'
                + '<td>' + esc(v.company) + '</td>'
                + '<td>' + customer + '</td>'
                + '<td>' + esc(v.mobile) + '</td>'
                + '<td>' + esc(v.created) + '</td>'
                + '<td class="trk-visit-addr">' + esc(v.start_address) + '</td>'
                + '<td>' + imgCell(v.start_image) + '</td>'
                + '<td>' + esc(v.start_time) + '</td>'
                + '<td class="trk-visit-addr">' + esc(v.stop_address) + '</td>'
                + '<td>' + imgCell(v.stop_image) + '</td>'
                + '<td>' + esc(v.stop_time) + '</td>'
                + '</tr>';
        }).join('');
    }

    function attendanceRowsHtml(rows) {
        return (rows || []).map(function (a) {
            return '<tr>'
                + '<td class="trk-att-time">' + esc(a.time) + '</td>'
                + '<td class="trk-att-type">' + esc(a.type) + '</td>'
                + '<td>' + esc(a.address) + '</td>'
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
