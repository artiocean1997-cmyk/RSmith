/**
 * Shared CRM DataTable defaults — consistent toolbar / search / footer / SR column
 * Auto-applies to every DataTable on the page once this script loads after DataTables.
 * Optional helper: window.CrmDt.init('#myTable', { ajax: {...}, columnDefs: [...] })
 */
(function (window, $) {
    if (!($ && $.fn && $.fn.DataTable)) {
        return;
    }

    var DEFAULT_DOM =
        '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>';

    var DEFAULT_LANGUAGE = {
        search: '',
        searchPlaceholder: 'Search...',
        lengthMenu: '_MENU_ per page',
        info: 'Showing _START_–_END_ of _TOTAL_',
        infoEmpty: 'No records to show',
        infoFiltered: '(filtered from _MAX_)',
        zeroRecords: 'No matching records found',
        emptyTable: 'No data available',
        paginate: {
            previous: '<i class="fa-solid fa-chevron-left"></i>',
            next: '<i class="fa-solid fa-chevron-right"></i>'
        }
    };

    function styleSearch(api, placeholder) {
        var $input = $(api.table().container()).find('.dataTables_filter input');
        if (!$input.length) {
            return;
        }
        var ph = placeholder || 'Search...';
        $input
            .attr('placeholder', ph)
            .addClass('crm-dt-search')
            .attr('aria-label', ph);
    }

    function findSrColumnIndex(api) {
        var idx = -1;
        api.columns().header().each(function (th, i) {
            if (idx >= 0) return;
            var label = ($(th).text() || '').replace(/\s+/g, ' ').trim();
            if (/^sr\.?$/i.test(label)) {
                idx = i;
            }
        });
        return idx;
    }

    function renumberSr(api) {
        var colIdx = findSrColumnIndex(api);
        if (colIdx < 0) {
            return;
        }
        var info = api.page.info();
        api.column(colIdx, { page: 'current' }).nodes().each(function (cell, i) {
            if (!cell) return;
            var $cell = $(cell);
            // Never rewrite checkbox / action cells
            if ($cell.find('input[type="checkbox"]').length) {
                return;
            }
            var $wrap = $cell.find('.crm-sr-cell');
            var id = $wrap.attr('data-id') || $cell.closest('tr').attr('data-id') || '';
            var n = info.start + i + 1;
            if ($cell.find('.crm-drag-handle').length || $wrap.length) {
                var handle = $cell.find('.crm-drag-handle').length
                    ? '<i class="fa-solid fa-arrows-up-down-left-right crm-drag-handle" title="Drag to reorder" aria-hidden="true"></i>'
                    : '';
                $cell.html(
                    '<span class="crm-sr-cell"' + (id ? ' data-id="' + id + '"' : '') + '>' +
                    handle +
                    '<span class="crm-sr">' + n + '</span></span>'
                );
            } else {
                $cell.html('<span class="crm-sr">' + n + '</span>');
            }
        });
    }

    function polishTable($table) {
        $table.addClass('crm-dt-table display data-table w-full');
        var $card = $table.closest('.data-card');
        if ($card.length) {
            $card.addClass('crm-dt-shell');
        }
        if (!$table.parent().hasClass('crm-dt-wrap') && !$table.parent().hasClass('table-wrap')) {
            $table.wrap('<div class="table-wrap crm-dt-wrap"></div>');
        }
    }

    // Global defaults so bare DataTable({}) calls get CRM chrome
    // scrollX off: CSS .crm-dt-wrap overflow-x handles wide tables (avoids double header row)
    $.extend(true, $.fn.dataTable.defaults, {
        processing: false,
        serverSide: false,
        autoWidth: true,
        scrollX: false,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        deferRender: true,
        dom: DEFAULT_DOM,
        language: DEFAULT_LANGUAGE
    });

    /** Merge filter fields into DataTables ajax `d` (keeps draw/start/length/search). */
    function mergeAjaxData(d, filters) {
        if (!d || !filters) return d;
        Object.keys(filters).forEach(function (k) {
            d[k] = filters[k];
        });
        return d;
    }

    /** Standard server-side ajax block for CRM list pages. */
    function serverAjax(url, filterFn) {
        return {
            url: url,
            type: 'POST',
            data: function (d) {
                var extra = typeof filterFn === 'function' ? filterFn(d) : (filterFn || {});
                mergeAjaxData(d, extra || {});
            },
            dataSrc: 'data'
        };
    }

    $(document).on('preInit.dt', function (e, settings) {
        if (e.namespace !== 'dt') return;
        var $table = $(settings.nTable);
        polishTable($table);
    });

    function adjustScroll(api) {
        if (!api || !api.settings || !api.settings()[0]) return;
        try {
            if (api.settings()[0].oScroll && api.settings()[0].oScroll.sX !== '') {
                api.columns.adjust();
            }
        } catch (err) { /* ignore */ }
    }

    $(document).on('init.dt', function (e, settings) {
        if (e.namespace !== 'dt') return;
        var api = new $.fn.dataTable.Api(settings);
        var lang = settings.oLanguage || {};
        var placeholder = (lang.sSearchPlaceholder) || (lang.searchPlaceholder) || 'Search...';
        styleSearch(api, placeholder);
        $(api.table().body()).closest('tbody').find('tr').addClass('crm-dt-row');
        window.setTimeout(function () { adjustScroll(api); }, 0);
    });

    $(document).on('draw.dt', function (e, settings) {
        if (e.namespace !== 'dt') return;
        var api = new $.fn.dataTable.Api(settings);
        var lang = settings.oLanguage || {};
        var placeholder = (lang.sSearchPlaceholder) || (lang.searchPlaceholder) || 'Search...';
        styleSearch(api, placeholder);
        renumberSr(api);
        api.rows({ page: 'current' }).nodes().to$().addClass('crm-dt-row');
        adjustScroll(api);
    });

    var resizeTimer = null;
    $(window).on('resize.crmDtScroll', function () {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(function () {
            if (!$.fn.dataTable) return;
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }, 120);
    });

    function init(selector, options) {
        options = options || {};
        var $table = $(selector);
        if (!$table.length) {
            return null;
        }
        polishTable($table);

        var userDraw = options.drawCallback;
        var placeholder = (options.language && options.language.searchPlaceholder)
            || options.searchPlaceholder
            || 'Search...';

        // Ajax lists default to server-side paging unless explicitly disabled
        if (options.ajax && options.serverSide !== false) {
            options.serverSide = true;
            if (options.processing === undefined) {
                options.processing = true;
            }
            if (!options.lengthMenu) {
                options.lengthMenu = [[10, 25, 50, 100], [10, 25, 50, 100]];
            }
        }

        var merged = $.extend(true, {}, {
            autoWidth: true,
            scrollX: false,
            createdRow: function (row) {
                $(row).addClass('crm-dt-row');
            }
        }, options);
        // Default off — wide tables use CSS overflow-x on .crm-dt-wrap (no cloned thead)
        if (options.scrollX === true) {
            merged.scrollX = true;
        } else {
            merged.scrollX = false;
        }

        merged.language = $.extend({}, DEFAULT_LANGUAGE, options.language || {});
        if (merged.language.search === undefined || merged.language.search === null) {
            merged.language.search = '';
        }
        if (!merged.language.searchPlaceholder) {
            merged.language.searchPlaceholder = placeholder;
        }
        if (!merged.dom) {
            merged.dom = DEFAULT_DOM;
        }

        merged.drawCallback = function () {
            var api = this.api();
            styleSearch(api, merged.language.searchPlaceholder);
            renumberSr(api);
            if (typeof userDraw === 'function') {
                userDraw.apply(this, arguments);
            }
        };

        return $table.DataTable(merged);
    }

    window.CrmDt = {
        init: init,
        mergeAjaxData: mergeAjaxData,
        serverAjax: serverAjax,
        defaults: {
            dom: DEFAULT_DOM,
            language: DEFAULT_LANGUAGE
        },
        styleSearch: styleSearch,
        renumberSr: renumberSr
    };

    if ($) {
        $(document).on('mouseenter mouseover click mousedown contextmenu', 'table.dataTable tbody tr td:first-child, .crm-sr-cell, .crm-drag-handle', function (e) {
            e.stopPropagation();
        });
    }
})(window, window.jQuery);
