/**
 * Shared country → state → city → area cascade (AJAX, no full dataset embed).
 *
 * window.LOCATION_OPTIONS_URL must be set (api/location/options.php).
 */
(function (window, $) {
    if (!$) return;

    var cache = {};

    function cacheKey(type, parentId) {
        return String(type) + ':' + String(parentId || 0);
    }

    function fetchOptions(type, parentId) {
        parentId = parseInt(parentId, 10) || 0;
        if (!parentId) {
            return $.Deferred().resolve([]).promise();
        }
        var key = cacheKey(type, parentId);
        if (cache[key]) {
            return $.Deferred().resolve(cache[key]).promise();
        }
        var url = window.LOCATION_OPTIONS_URL || '';
        if (!url) {
            return $.Deferred().resolve([]).promise();
        }
        return $.ajax({
            url: url,
            method: 'GET',
            dataType: 'json',
            data: { type: type, parent_id: parentId }
        }).then(function (res) {
            var items = (res && res.ok && Array.isArray(res.items)) ? res.items : [];
            cache[key] = items;
            return items;
        }, function () {
            return [];
        });
    }

    function setOptions($el, items, selectedId, emptyLabel) {
        if (!$el || !$el.length) return;
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($el);
        }
        var html = '<option value="">' + $('<div/>').text(emptyLabel || 'Select').html() + '</option>';
        (items || []).forEach(function (it) {
            var s = String(it.id) === String(selectedId || '') ? ' selected' : '';
            html += '<option value="' + it.id + '"' + s + '>' + $('<div/>').text(it.name).html() + '</option>';
        });
        $el.html(html);
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($el);
        }
    }

    /**
     * @param {object} cfg
     *  country, state, city, area — jQuery selectors or elements
     *  selected — {state_id, city_id, area_id}
     *  emptyLabel — default option text (Select / All)
     *  filterMode — if true, changing parent clears children to empty "All"
     */
    function bind(cfg) {
        cfg = cfg || {};
        var $country = cfg.country ? $(cfg.country) : $();
        var $state = cfg.state ? $(cfg.state) : $();
        var $city = cfg.city ? $(cfg.city) : $();
        var $area = cfg.area ? $(cfg.area) : $();
        var sel = cfg.selected || {};
        var emptyLabel = cfg.emptyLabel || 'Select';
        var seq = 0;

        function refresh(from) {
            var my = ++seq;
            var countryId = $country.length ? ($country.val() || '') : '';
            var stateId = $state.length ? ($state.val() || '') : '';
            var cityId = $city.length ? ($city.val() || '') : '';
            var keep = from === 'init';

            var tasks = [];

            if (from === 'country' || from === 'init') {
                if (!keep) {
                    setOptions($state, [], '', emptyLabel);
                    setOptions($city, [], '', emptyLabel);
                    setOptions($area, [], '', emptyLabel);
                    stateId = '';
                    cityId = '';
                }
                tasks.push(
                    fetchOptions('states', countryId).then(function (items) {
                        if (my !== seq) return;
                        setOptions($state, items, keep ? (sel.state_id || stateId) : '', emptyLabel);
                        stateId = $state.val() || '';
                    })
                );
            }

            $.when.apply($, tasks).then(function () {
                if (my !== seq) return;
                stateId = $state.val() || (keep ? (sel.state_id || '') : '') || '';
                var next = [];

                if (from === 'country' || from === 'state' || from === 'init') {
                    if (!keep && from !== 'init') {
                        setOptions($city, [], '', emptyLabel);
                        setOptions($area, [], '', emptyLabel);
                        cityId = '';
                    }
                    next.push(
                        fetchOptions('cities', stateId).then(function (items) {
                            if (my !== seq) return;
                            setOptions($city, items, keep ? (sel.city_id || cityId) : '', emptyLabel);
                            cityId = $city.val() || '';
                        })
                    );
                }

                return $.when.apply($, next);
            }).then(function () {
                if (my !== seq) return;
                if (!$area.length) return;
                cityId = $city.val() || (keep ? (sel.city_id || '') : '') || '';
                if (from === 'country' || from === 'state' || from === 'city' || from === 'init') {
                    if (!keep && from !== 'init' && from !== 'city') {
                        setOptions($area, [], '', emptyLabel);
                    }
                    return fetchOptions('areas', cityId).then(function (items) {
                        if (my !== seq) return;
                        setOptions($area, items, keep ? (sel.area_id || '') : (from === 'city' ? '' : ''), emptyLabel);
                    });
                }
            });
        }

        $country.off('change.locCascade').on('change.locCascade', function () { refresh('country'); });
        $state.off('change.locCascade').on('change.locCascade', function () { refresh('state'); });
        $city.off('change.locCascade').on('change.locCascade', function () { refresh('city'); });

        refresh('init');

        return { refresh: refresh, fetchOptions: fetchOptions };
    }

    window.CrmLocationCascade = {
        fetchOptions: fetchOptions,
        setOptions: setOptions,
        bind: bind,
        clearCache: function () { cache = {}; }
    };
})(window, window.jQuery);
