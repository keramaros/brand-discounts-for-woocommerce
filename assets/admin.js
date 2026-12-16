/* global jQuery, kbdcAdmin */
(function ($) {
    'use strict';

    const D = window.kbdcAdmin;
    const S = D.i18n;
    const GROUPS = ['brands', 'categories', 'tags'];
    const LIST_KEYS = [];
    ['include', 'exclude'].forEach((p) => ['brands', 'categories', 'tags', 'products'].forEach((g) => LIST_KEYS.push(p + '_' + g)));

    let rules = (D.rules || []).map(normalize);
    let settings = Object.assign({mode: 'best', badge: false, max_discount: 0, rounding: '', rounding_mode: 'down', delete_data: false}, D.settings);
    const productNames = Object.assign({}, D.products);
    const termNames = {};
    GROUPS.forEach((g) => {
        termNames[g] = {};
        (D.terms[g] || []).forEach((t) => (termNames[g][t.id] = t.name));
    });

    let dirty = false;
    let editing = null; // { id, isNew }
    let lastFocus = null;

    const $tbody = $('#kbdc-rules');
    const $modal = $('#kbdc-editor');

    /* ------------------------------------------------------------------ helpers */

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    }

    function uid() {
        return 'r' + Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
    }

    function normalize(r) {
        const rule = Object.assign(
            {id: uid(), title: '', enabled: true, type: 'percent', amount: '', date_from: '', date_to: '', scope: 'filtered', stackable: false},
            r || {},
        );
        LIST_KEYS.forEach((k) => (rule[k] = (rule[k] || []).map(Number).filter(Boolean)));
        rule.enabled = !!rule.enabled;
        rule.stackable = !!rule.stackable;
        return rule;
    }

    function hasTargets(r) {
        return ['brands', 'categories', 'tags', 'products'].some((g) => r['include_' + g].length);
    }

    function status(r) {
        if (!r.enabled) return 'disabled';
        if (!(parseFloat(r.amount) > 0) || (r.scope === 'filtered' && !hasTargets(r))) return 'incomplete';
        if (r.date_from && D.today < r.date_from) return 'scheduled';
        if (r.date_to && D.today > r.date_to) return 'expired';
        return 'active';
    }

    function num(v) {
        const n = parseFloat(v);
        if (isNaN(n)) return '0';
        return String(Math.round(n * 100) / 100).replace('.', D.decimalSep);
    }

    function amountText(r) {
        if (r.type === 'percent') return '-' + num(r.amount) + '%';
        return '-' + D.priceFormat.replace('%1$s', D.currency).replace('%2$s', num(r.amount)).replace(/&nbsp;| /g, ' ');
    }

    function fmtDate(ymd) {
        const p = ymd.split('-').map(Number);
        try {
            return new Date(p[0], p[1] - 1, p[2]).toLocaleDateString(D.locale, {year: 'numeric', month: 'short', day: 'numeric'});
        } catch (e) {
            return ymd;
        }
    }

    function nameList(ids, map, max) {
        max = max || 3;
        const names = ids.map((id) => map[id] || '#' + id);
        return names.length > max ? names.slice(0, max).join(', ') + ' +' + (names.length - max) : names.join(', ');
    }

    function autoTitle(r) {
        const parts = [];
        if (r.scope === 'all') parts.push(S.allProducts);
        GROUPS.forEach((g) => r['include_' + g].length && parts.push(nameList(r['include_' + g], termNames[g], 2)));
        if (r.include_products.length) parts.push(nameList(r.include_products, productNames, 1));
        return amountText(r) + ' · ' + (parts.join(' + ') || S.untitled);
    }

    function setDirty(v) {
        dirty = v;
        $('.kbdc-savebar').toggleClass('is-dirty', v);
    }

    function notice(msg, type) {
        const $n = $('<div class="notice is-dismissible kbdc-notice"><p></p></div>').addClass('notice-' + type);
        $n.find('p').text(msg);
        $('#kbdc-notices').empty().append($n);
        if (type === 'success') setTimeout(() => $n.fadeOut(300, () => $n.remove()), 3000);
        $n.on('click', () => $n.remove());
    }

    /* ------------------------------------------------------------------ list */

    function chips(r) {
        const out = [];
        const labels = {brands: S.brand, categories: S.category, tags: S.tag};

        if (r.scope === 'all') {
            out.push('<span class="kbdc-chip is-all">' + esc(S.allProducts) + '</span>');
        } else {
            GROUPS.forEach((g) => {
                if (r['include_' + g].length) {
                    out.push('<span class="kbdc-chip is-' + g + '"><b>' + esc(labels[g]) + ':</b> ' + esc(nameList(r['include_' + g], termNames[g])) + '</span>');
                }
            });
            if (r.include_products.length) {
                out.push('<span class="kbdc-chip is-products"><b>' + esc(S.product) + ':</b> ' + esc(nameList(r.include_products, productNames, 2)) + '</span>');
            }
            if (!out.length) out.push('<span class="kbdc-chip is-empty">' + esc(S.noTargets) + '</span>');
        }

        const ex = [];
        GROUPS.forEach((g) => r['exclude_' + g].length && ex.push(nameList(r['exclude_' + g], termNames[g], 2)));
        if (r.exclude_products.length) ex.push(nameList(r.exclude_products, productNames, 1));
        if (ex.length) out.push('<span class="kbdc-chip is-exclude"><b>' + esc(S.except) + ':</b> ' + esc(ex.join(', ')) + '</span>');

        return out.join(' ');
    }

    function scheduleText(r) {
        if (!r.date_from && !r.date_to) return '<span class="kbdc-muted">' + esc(S.always) + '</span>';
        const p = [];
        if (r.date_from) p.push('<span class="kbdc-muted">' + esc(S.from) + '</span> ' + esc(fmtDate(r.date_from)));
        if (r.date_to) p.push('<span class="kbdc-muted">' + esc(S.until) + '</span> ' + esc(fmtDate(r.date_to)));
        return p.join('<br>');
    }

    function rowHtml(r, i) {
        const st = status(r);
        return (
            '<tr class="kbdc-row status-' + st + '" data-id="' + esc(r.id) + '">' +
            '<td class="col-handle"><span class="dashicons dashicons-menu kbdc-handle" aria-hidden="true"></span><span class="kbdc-prio">' + (i + 1) + '</span></td>' +
            '<td class="col-toggle"><label class="kbdc-switch"><input type="checkbox" class="kbdc-toggle"' + (r.enabled ? ' checked' : '') + ' aria-label="' + esc(S.status.active) + '"><span></span></label></td>' +
            '<td class="col-title"><a href="#" class="row-title kbdc-edit">' + esc(r.title || autoTitle(r)) + '</a></td>' +
            '<td class="col-discount"><span class="kbdc-amount' + (r.stackable ? ' is-stackable' : '') + '">' + esc(amountText(r)) + '</span>' +
            (r.stackable ? '<span class="kbdc-stack-tag" title="' + esc(S.stacksTitle) + '">' + esc(S.stacks) + '</span>' : '') + '</td>' +
            '<td class="col-target">' + chips(r) + '</td>' +
            '<td class="col-schedule">' + scheduleText(r) + '</td>' +
            '<td class="col-status"><span class="kbdc-pill is-' + st + '">' + esc(S.status[st]) + '</span></td>' +
            '<td class="col-actions">' +
            '<button type="button" class="kbdc-icon kbdc-up" title="Move up"><span class="dashicons dashicons-arrow-up-alt2"></span></button>' +
            '<button type="button" class="kbdc-icon kbdc-down" title="Move down"><span class="dashicons dashicons-arrow-down-alt2"></span></button>' +
            '<button type="button" class="kbdc-icon kbdc-edit" title="Edit"><span class="dashicons dashicons-edit"></span></button>' +
            '<button type="button" class="kbdc-icon kbdc-duplicate" title="Duplicate"><span class="dashicons dashicons-admin-page"></span></button>' +
            '<button type="button" class="kbdc-icon kbdc-delete is-danger" title="Delete"><span class="dashicons dashicons-trash"></span></button>' +
            '</td></tr>'
        );
    }

    function render() {
        $tbody.html(rules.map(rowHtml).join(''));
        const empty = !rules.length;
        $('.kbdc-table').prop('hidden', empty);
        $('.kbdc-empty').prop('hidden', !empty);
        $('.kbdc-mode-text').text(settings.mode === 'priority' ? S.modePriority : S.modeBest);
        $('.kbdc-wrap').toggleClass('mode-priority', settings.mode === 'priority');
    }

    function findIndex(id) {
        return rules.findIndex((r) => r.id === id);
    }

    function rowId(el) {
        return String($(el).closest('tr').data('id'));
    }

    function move(id, delta) {
        const i = findIndex(id);
        const j = i + delta;
        if (i < 0 || j < 0 || j >= rules.length) return;
        const tmp = rules[i];
        rules[i] = rules[j];
        rules[j] = tmp;
        render();
        setDirty(true);
        $tbody.find('tr[data-id="' + id + '"] ' + (delta < 0 ? '.kbdc-up' : '.kbdc-down')).trigger('focus');
    }

    $tbody.sortable({
        handle: '.kbdc-handle, .col-handle',
        axis: 'y',
        placeholder: 'kbdc-placeholder',
        helper(e, tr) {
            const $orig = tr.children();
            const $h = tr.clone();
            $h.children().each(function (i) {
                $(this).width($orig.eq(i).outerWidth());
            });
            return $h.addClass('kbdc-dragging');
        },
        start(e, ui) {
            ui.placeholder.html('<td colspan="8"></td>');
        },
        update() {
            const order = $tbody.children().map(function () {
                return String($(this).data('id'));
            }).get();
            rules.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
            render();
            setDirty(true);
        },
    });

    $tbody
        .on('change', '.kbdc-toggle', function () {
            const r = rules[findIndex(rowId(this))];
            r.enabled = this.checked;
            render();
            setDirty(true);
        })
        .on('click', '.kbdc-edit', function (e) {
            e.preventDefault();
            const r = rules[findIndex(rowId(this))];
            openEditor(r, false);
        })
        .on('click', '.kbdc-duplicate', function () {
            const i = findIndex(rowId(this));
            const copy = normalize(JSON.parse(JSON.stringify(rules[i])));
            copy.id = uid();
            copy.title = (rules[i].title || autoTitle(rules[i])) + ' ' + S.copy;
            copy.enabled = false;
            rules.splice(i + 1, 0, copy);
            render();
            setDirty(true);
            openEditor(copy, false);
        })
        .on('click', '.kbdc-delete', function () {
            if (!window.confirm(S.confirmDelete)) return;
            rules.splice(findIndex(rowId(this)), 1);
            render();
            setDirty(true);
        })
        .on('click', '.kbdc-up', function () {
            move(rowId(this), -1);
        })
        .on('click', '.kbdc-down', function () {
            move(rowId(this), 1);
        });

    /* ------------------------------------------------------------------ settings */

    $('input[name="kbdc-mode"][value="' + settings.mode + '"]').prop('checked', true);
    $('input[name="kbdc-badge"]').prop('checked', !!settings.badge);
    $('input[name="kbdc-delete-data"]').prop('checked', !!settings.delete_data);

    $('#kbdc-max-discount').val(parseFloat(settings.max_discount) > 0 ? settings.max_discount : '');
    $('#kbdc-rounding').val(settings.rounding || '');
    $('input[name="kbdc-rounding-mode"][value="' + (settings.rounding_mode || 'down') + '"]').prop('checked', true);

    // Mirrors KBDC_Engine::round_price() for the live example.
    function roundPrice(price, regular) {
        if (!settings.rounding) return price;
        const ending = parseFloat(settings.rounding);
        const eps = 0.00001;
        let down = Math.floor(price) + ending;
        if (down > price + eps) down -= 1;
        let up = down + 1;
        if (Math.abs(down - price) < eps) up = down;
        const order = settings.rounding_mode === 'nearest' && up - price < price - down ? [up, down] : [down, up];
        const hit = order.find((c) => c > 0 && c < regular);
        return hit === undefined ? price : hit;
    }

    function money(v) {
        return D.priceFormat.replace('%1$s', D.currency).replace('%2$s', v.toFixed(2).replace('.', D.decimalSep)).replace(/&nbsp;/g, ' ');
    }

    function updateRoundingUI() {
        const on = !!settings.rounding;
        $('.kbdc-rounding-mode').toggleClass('is-disabled', !on).find('input').prop('disabled', !on);
        const examples = [84.37, 84.62];
        $('.kbdc-rounding-example').text(
            on ? examples.map((p) => S.roundExample.replace('%1$s', money(p)).replace('%2$s', money(roundPrice(p, 100)))).join('  ·  ') : '',
        );
    }

    updateRoundingUI();

    $('#kbdc-max-discount').on('input change', function () {
        const v = parseFloat(this.value);
        settings.max_discount = v > 0 ? Math.min(100, v) : 0;
        setDirty(true);
    });
    $('#kbdc-rounding').on('change', function () {
        settings.rounding = this.value;
        updateRoundingUI();
        setDirty(true);
    });
    $('input[name="kbdc-rounding-mode"]').on('change', function () {
        settings.rounding_mode = this.value;
        updateRoundingUI();
        setDirty(true);
    });

    $('input[name="kbdc-mode"]').on('change', function () {
        settings.mode = this.value;
        render();
        setDirty(true);
    });
    $('input[name="kbdc-badge"]').on('change', function () {
        settings.badge = this.checked;
        setDirty(true);
    });
    $('input[name="kbdc-delete-data"]').on('change', function () {
        settings.delete_data = this.checked;
        setDirty(true);
    });

    /* ------------------------------------------------------------------ editor */

    // Fill term selects once.
    $modal.find('.kbdc-terms').each(function () {
        const g = $(this).data('group');
        const $sel = $(this);
        (D.terms[g] || []).forEach((t) => $sel.append(new Option(t.name, t.id)));
        if (!(D.terms[g] || []).length) $sel.prop('disabled', true);
        $sel.selectWoo({width: '100%'});
    });
    $(document.body).trigger('wc-enhanced-select-init');

    function field(name) {
        return $('#kbdc-f-' + name);
    }

    function updateTypeUI() {
        const type = $modal.find('input[name="kbdc-f-type"]:checked').val();
        field('amount').attr('max', type === 'percent' ? 100 : null).attr('step', type === 'percent' ? '1' : 'any');
        $modal.find('.kbdc-type-hint').text(
            type === 'percent' ? '' : D.priceFormat.replace('%1$s', D.currency).replace('%2$s', '…').replace(/&nbsp;/g, ' '),
        );
    }

    function updateScopeUI() {
        const all = $modal.find('input[name="kbdc-f-scope"]:checked').val() === 'all';
        $modal.find('.kbdc-include').toggleClass('is-disabled', all).find('select').prop('disabled', all);
    }

    function updateExcludeCount() {
        let n = 0;
        LIST_KEYS.filter((k) => k.indexOf('exclude_') === 0).forEach((k) => (n += (field(k).val() || []).length));
        $modal.find('.kbdc-exclude-count').text(n ? '(' + n + ')' : '');
    }

    function fill(r) {
        field('title').val(r.title).attr('placeholder', autoTitle(r));
        $modal.find('input[name="kbdc-f-type"][value="' + r.type + '"]').prop('checked', true);
        field('amount').val(r.amount === '' ? '' : r.amount);
        field('date_from').val(r.date_from);
        field('date_to').val(r.date_to);
        field('enabled').prop('checked', r.enabled);
        field('stackable').prop('checked', r.stackable);
        $modal.find('input[name="kbdc-f-scope"][value="' + r.scope + '"]').prop('checked', true);

        LIST_KEYS.forEach((k) => {
            const $sel = field(k);
            if ($sel.hasClass('kbdc-products')) {
                $sel.empty();
                r[k].forEach((id) => $sel.append(new Option(productNames[id] || '#' + id, id, true, true)));
            }
            $sel.val(r[k].map(String)).trigger('change');
        });

        updateTypeUI();
        updateScopeUI();
        updateExcludeCount();
        $modal.find('.kbdc-exclude').prop('open', LIST_KEYS.some((k) => k.indexOf('exclude_') === 0 && r[k].length));
        $modal.find('.kbdc-errors').prop('hidden', true).empty();
        $modal.find('.kbdc-preview').prop('hidden', true).empty();
    }

    function collect() {
        const r = normalize({
            id: editing.id,
            title: field('title').val().trim(),
            enabled: field('enabled').is(':checked'),
            stackable: field('stackable').is(':checked'),
            type: $modal.find('input[name="kbdc-f-type"]:checked').val(),
            amount: field('amount').val(),
            date_from: field('date_from').val(),
            date_to: field('date_to').val(),
            scope: $modal.find('input[name="kbdc-f-scope"]:checked').val(),
        });
        LIST_KEYS.forEach((k) => {
            const $sel = field(k);
            r[k] = ($sel.val() || []).map(Number).filter(Boolean);
            if ($sel.hasClass('kbdc-products')) {
                $sel.find('option:selected').each(function () {
                    productNames[this.value] = $(this).text();
                });
            }
        });
        return r;
    }

    function validate(r) {
        const errors = [];
        const amount = parseFloat(r.amount);
        if (!(amount > 0)) errors.push(S.errAmount);
        if (r.type === 'percent' && amount > 100) errors.push(S.errPercent);
        if (r.date_from && r.date_to && r.date_from > r.date_to) errors.push(S.errDates);
        if (r.scope === 'filtered' && !hasTargets(r)) errors.push(S.errTargets);
        return errors;
    }

    function openEditor(rule, isNew) {
        editing = {id: rule.id, isNew};
        lastFocus = document.activeElement;
        $('#kbdc-editor-title').text(isNew ? S.newRule : S.editRule);
        fill(rule);
        $modal.prop('hidden', false);
        $('body').addClass('kbdc-modal-open');
        setTimeout(() => field('amount').val() ? field('title').trigger('focus') : field('amount').trigger('focus'), 50);
    }

    function closeEditor() {
        $modal.find('select').each(function () {
            if ($(this).data('select2')) $(this).selectWoo('close');
        });
        $modal.prop('hidden', true);
        $('body').removeClass('kbdc-modal-open');
        editing = null;
        if (lastFocus) $(lastFocus).trigger('focus');
    }

    function applyEditor() {
        const r = collect();
        const errors = validate(r);
        if (errors.length) {
            $modal.find('.kbdc-errors').html('<p>' + errors.map(esc).join('<br>') + '</p>').prop('hidden', false);
            $modal.find('.kbdc-modal-body').scrollTop(0);
            return;
        }
        if (editing.isNew) {
            rules.push(r);
        } else {
            rules[findIndex(editing.id)] = r;
        }
        closeEditor();
        render();
        setDirty(true);
        $tbody.find('tr[data-id="' + r.id + '"]').addClass('kbdc-flash');
    }

    $('.kbdc-add').on('click', () => openEditor(normalize({id: uid()}), true));
    $modal.on('click', '.kbdc-modal-close, .kbdc-modal-cancel, .kbdc-modal-backdrop', closeEditor);
    $modal.on('click', '.kbdc-modal-apply', applyEditor);
    $modal.on('change', 'input[name="kbdc-f-type"]', updateTypeUI);
    $modal.on('change', 'input[name="kbdc-f-scope"]', updateScopeUI);
    $modal.on('change', '.kbdc-exclude select', updateExcludeCount);
    $modal.on('change input', 'input, select', function () {
        if (editing) field('title').attr('placeholder', autoTitle(collect()));
    });
    $modal.on('keydown', function (e) {
        if (e.key === 'Escape' && !$('.select2-container--open').length) closeEditor();
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) applyEditor();
    });

    /* ------------------------------------------------------------------ preview */

    $modal.on('click', '.kbdc-preview-btn', function () {
        const $btn = $(this);
        const $spin = $btn.siblings('.spinner');
        const $out = $modal.find('.kbdc-preview');
        $btn.prop('disabled', true);
        $spin.addClass('is-active');

        $.post(D.ajaxUrl, {action: 'kbdc_preview', nonce: D.nonce, rule: JSON.stringify(collect()), settings: JSON.stringify(settings)})
            .done((res) => {
                if (!res || !res.success) {
                    $out.html('<p class="kbdc-error">' + esc((res && res.data && res.data.message) || S.error) + '</p>');
                    return;
                }
                const d = res.data;
                if (!d.total) {
                    $out.html('<p class="kbdc-muted">' + esc(S.previewNone) + '</p>');
                    return;
                }
                let html = '<p class="kbdc-preview-count">' + esc(S.previewCount.replace('%d', d.total)) + '</p>' +
                    (rules.length > 1 ? '<p class="kbdc-muted kbdc-preview-note">' + esc(S.previewAlone) + '</p>' : '') + '<ul>';
                d.items.forEach((it) => {
                    html +=
                        '<li><a href="' + esc(it.link) + '" target="_blank">' + esc(it.name) + '</a>' +
                        '<span class="kbdc-preview-price">' +
                        (it.after ? '<del>' + it.before + '</del> <ins>' + it.after + '</ins>' : it.before) +
                        '</span>' +
                        (it.note ? '<small>' + esc(it.note) + '</small>' : '') +
                        '</li>';
                });
                html += '</ul>';
                if (d.more) html += '<p class="kbdc-muted">' + esc(S.previewMore.replace('%d', d.more)) + '</p>';
                $out.html(html);
            })
            .fail(() => $out.html('<p class="kbdc-error">' + esc(S.error) + '</p>'))
            .always(() => {
                $out.prop('hidden', false);
                $btn.prop('disabled', false);
                $spin.removeClass('is-active');
            });
    });

    /* ------------------------------------------------------------------ save */

    $('.kbdc-save').on('click', function () {
        const $btn = $(this);
        const $spin = $btn.siblings('.spinner');
        $btn.prop('disabled', true);
        $spin.addClass('is-active');

        $.post(D.ajaxUrl, {
            action: 'kbdc_save',
            nonce: D.nonce,
            rules: JSON.stringify(rules),
            settings: JSON.stringify(settings),
        })
            .done((res) => {
                if (res && res.success) {
                    rules = res.data.rules.map(normalize);
                    settings = res.data.settings;
                    render();
                    setDirty(false);
                    notice(S.saved, 'success');
                } else {
                    notice((res && res.data && res.data.message) || S.error, 'error');
                }
            })
            .fail((xhr) => {
                const msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                notice(msg || S.error, 'error');
            })
            .always(() => {
                $btn.prop('disabled', false);
                $spin.removeClass('is-active');
            });
    });

    $(document).on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 's' && !editing) {
            e.preventDefault();
            $('.kbdc-save').trigger('click');
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = S.unsavedLeave;
    });

    render();
})(jQuery);
