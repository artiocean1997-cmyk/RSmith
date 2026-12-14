/**
 * Transport By → Transporter Detail dependent dropdown (quotation / sales order / inward).
 */
(function () {
    if (!window.jQuery) return;
    var $ = window.jQuery;

    function cacheOptions($sel) {
        var cached = $sel.data('transportCascadeCache');
        if (cached) return cached;
        var list = [];
        $sel.find('option').each(function () {
            var $o = $(this);
            var val = String($o.attr('value') == null ? '' : $o.attr('value'));
            list.push({
                value: val,
                text: $o.text(),
                transportById: parseInt($o.attr('data-transport-by-id'), 10) || 0,
                selected: !!$o.prop('selected')
            });
        });
        $sel.data('transportCascadeCache', list);
        return list;
    }

    function selectedTransportById($transportBy) {
        var $opt = $transportBy.find('option:selected');
        var id = parseInt($opt.attr('data-id'), 10) || 0;
        if (id > 0) return id;
        // Custom typed tag: try match by name against options with data-id
        var name = String($transportBy.val() || '').trim().toLowerCase();
        if (name === '') return 0;
        $transportBy.find('option').each(function () {
            var $o = $(this);
            var oid = parseInt($o.attr('data-id'), 10) || 0;
            if (oid > 0 && String($o.attr('value') || '').trim().toLowerCase() === name) {
                id = oid;
                return false;
            }
        });
        return id;
    }

    function rebuildDetail($transportBy, $detail, keepValue) {
        var all = cacheOptions($detail);
        var tid = selectedTransportById($transportBy);
        var prev = keepValue != null ? String(keepValue) : String($detail.val() || '');
        var html = '';
        var seen = {};
        all.forEach(function (o) {
            if (o.value === '') {
                if (!seen['']) {
                    html += '<option value="">' + $('<div>').text(o.text || 'Select…').html() + '</option>';
                    seen[''] = true;
                }
                return;
            }
            // Only matching transport_by; keep current value even if orphaned
            var match = tid > 0 ? (o.transportById === tid) : false;
            var keep = prev !== '' && o.value === prev;
            if (!match && !keep) return;
            if (seen[o.value]) return;
            seen[o.value] = true;
            html += '<option value="' + $('<div>').text(o.value).html()
                + '" data-transport-by-id="' + (o.transportById || 0) + '"'
                + (o.value === prev ? ' selected' : '') + '>'
                + $('<div>').text(o.text).html() + '</option>';
        });
        // Custom previous value not in master list
        if (prev !== '' && !seen[prev]) {
            html += '<option value="' + $('<div>').text(prev).html() + '" selected>'
                + $('<div>').text(prev).html() + '</option>';
        }
        $detail.html(html);
        if (prev !== '' && $detail.find('option').filter(function () {
            return String(this.value) === prev;
        }).length) {
            $detail.val(prev);
        } else if (tid <= 0) {
            $detail.val('');
        } else if (!$detail.find('option:selected').val()) {
            $detail.val('');
        }
        if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($detail);
        } else if ($detail.data('select2')) {
            $detail.trigger('change.select2');
        }
    }

    function bindPair($transportBy, $detail) {
        if (!$transportBy.length || !$detail.length) return;
        cacheOptions($detail);
        var initial = String($detail.val() || '');
        rebuildDetail($transportBy, $detail, initial);
        $transportBy.on('change select2:select select2:clear', function () {
            rebuildDetail($transportBy, $detail, '');
        });
    }

    function boot() {
        bindPair($('#transport_by'), $('#transporter_detail'));
    }

    $(boot);
    window.CrmTransportCascade = { bind: bindPair, refresh: boot };
})();
