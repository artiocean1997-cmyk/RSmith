(function () {
    var cat = document.getElementById('exp_category_id');
    var sub = document.getElementById('exp_subcategory_id');
    var user = document.getElementById('exp_user_id');
    var amount = document.getElementById('exp_amount');
    var kmWrap = document.getElementById('exp_km_wrap');
    var kmQty = document.getElementById('exp_km_qty');
    var amountHint = document.getElementById('exp_amount_hint');
    var subHint = document.getElementById('exp_sub_hint');
    var imageReq = document.getElementById('exp_image_req');
    var attachment = document.getElementById('exp_attachment');
    var form = document.getElementById('expenseForm');
    if (!cat || !sub) {
        return;
    }

    var allOptions = [];
    Array.prototype.forEach.call(sub.options, function (opt, idx) {
        if (idx === 0) {
            return;
        }
        allOptions.push({
            value: opt.value,
            text: opt.text,
            categoryId: (opt.getAttribute('data-category-id') || '').toString(),
            expenseType: (opt.getAttribute('data-expense-type') || 'general').toString(),
            minAmount: parseFloat(opt.getAttribute('data-min-amount') || '0') || 0,
            maxAmount: parseFloat(opt.getAttribute('data-max-amount') || '0') || 0,
            perKmRate: parseFloat(opt.getAttribute('data-per-km-rate') || '0') || 0,
            fixAmount: parseFloat(opt.getAttribute('data-fix-amount') || '0') || 0,
            imageRequired: (opt.getAttribute('data-image-required') || '0') === '1',
            employeeIds: (opt.getAttribute('data-employee-ids') || '')
                .split(',')
                .map(function (x) { return x.trim(); })
                .filter(function (x) { return x !== ''; })
        });
    });

    function money(n) {
        return '₹' + (Math.round(n * 100) / 100).toFixed(2);
    }

    function selectedUserId() {
        return (user && user.value ? user.value : '').toString();
    }

    function selectedMeta() {
        var val = (sub.value || '').toString();
        for (var i = 0; i < allOptions.length; i++) {
            if (allOptions[i].value === val) {
                return allOptions[i];
            }
        }
        return null;
    }

    function rebuildSubcategories(keepValue) {
        var cid = (cat.value || '').toString();
        var uid = selectedUserId();
        var selected = keepValue || '';
        var html = '<option value="">—</option>';
        var found = false;
        allOptions.forEach(function (o) {
            var matchCat = !cid || o.categoryId === cid;
            var matchEmp = !o.employeeIds.length || !uid || o.employeeIds.indexOf(uid) !== -1;
            if (!matchCat || !matchEmp) {
                return;
            }
            var sel = selected && selected === o.value ? ' selected' : '';
            if (sel) {
                found = true;
            }
            html += '<option value="' + o.value + '"'
                + ' data-category-id="' + o.categoryId + '"'
                + ' data-expense-type="' + o.expenseType + '"'
                + ' data-min-amount="' + o.minAmount + '"'
                + ' data-max-amount="' + o.maxAmount + '"'
                + ' data-per-km-rate="' + o.perKmRate + '"'
                + ' data-fix-amount="' + o.fixAmount + '"'
                + ' data-image-required="' + (o.imageRequired ? '1' : '0') + '"'
                + ' data-employee-ids="' + o.employeeIds.join(',') + '"'
                + sel + '>' + o.text + '</option>';
        });
        var $sub = window.jQuery ? window.jQuery(sub) : null;
        if ($sub && $sub.data('select2')) {
            $sub.select2('destroy');
        }
        sub.innerHTML = html;
        if (!found) {
            sub.value = '';
        }
        if ($sub && window.jQuery.fn && window.jQuery.fn.select2) {
            $sub.select2({ width: '100%', placeholder: '—', allowClear: true });
        }
        applySubcategoryRules();
    }

    function applySubcategoryRules() {
        var meta = selectedMeta();
        if (kmWrap) {
            kmWrap.style.display = 'none';
        }
        if (kmQty) {
            kmQty.removeAttribute('required');
        }
        if (amount) {
            amount.readOnly = false;
            amount.removeAttribute('max');
        }
        if (amountHint) {
            amountHint.textContent = '';
        }
        if (subHint) {
            subHint.textContent = '';
        }
        if (imageReq) {
            imageReq.style.display = 'none';
        }
        if (attachment) {
            attachment.removeAttribute('required');
        }
        if (!meta) {
            return;
        }

        if (meta.imageRequired) {
            if (imageReq) {
                imageReq.style.display = '';
            }
            if (attachment) {
                var hasExisting = !!(form && (
                    form.querySelector('a[href*="uploads/expense/"]')
                    || form.querySelector('a[href*="storage/attachments/expense/"]')
                ));
                if (!hasExisting) {
                    attachment.setAttribute('required', 'required');
                }
            }
        }

        if (meta.expenseType === 'general') {
            if (amountHint) {
                amountHint.textContent = 'Allowed: ' + money(meta.minAmount) + ' – ' + money(meta.maxAmount);
            }
            if (amount && meta.maxAmount > 0) {
                amount.setAttribute('max', String(meta.maxAmount));
            }
            if (amount) {
                amount.setAttribute('min', String(meta.minAmount || 0));
            }
        } else if (meta.expenseType === 'food') {
            if (amountHint) {
                amountHint.textContent = 'Max allowed: ' + money(meta.fixAmount);
            }
            if (amount) {
                if ((!amount.value || parseFloat(amount.value) === 0) && meta.fixAmount > 0) {
                    amount.value = meta.fixAmount.toFixed(2);
                }
                amount.setAttribute('max', String(meta.fixAmount));
                amount.setAttribute('min', '0');
            }
        } else if (meta.expenseType === 'kilometer') {
            if (kmWrap) {
                kmWrap.style.display = '';
            }
            if (kmQty) {
                kmQty.setAttribute('required', 'required');
            }
            if (subHint) {
                subHint.textContent = 'Rate: ' + money(meta.perKmRate) + ' / km';
            }
            recalcKmAmount();
        }
    }

    function recalcKmAmount() {
        var meta = selectedMeta();
        if (!meta || meta.expenseType !== 'kilometer' || !amount || !kmQty) {
            return;
        }
        var km = parseFloat(kmQty.value || '0') || 0;
        var calcAmount = Math.round(km * meta.perKmRate * 100) / 100;
        if (amountHint) {
            amountHint.textContent = km > 0
                ? ('Auto: ' + money(calcAmount) + ' (' + km.toFixed(2) + ' × ' + money(meta.perKmRate) + ')')
                : ('Rate: ' + money(meta.perKmRate) + ' / km');
        }
        amount.setAttribute('max', String(calcAmount > 0 ? calcAmount : ''));
        amount.setAttribute('min', '0');
        amount.value = calcAmount > 0 ? calcAmount.toFixed(2) : '';
        amount.readOnly = true;
    }

    function validateBeforeSubmit(e) {
        var meta = selectedMeta();
        if (!meta || !amount) {
            return;
        }
        var amt = parseFloat(amount.value || '0') || 0;
        var msg = '';
        if (meta.expenseType === 'general') {
            if (amt < meta.minAmount) {
                msg = 'Amount cannot be less than ' + money(meta.minAmount) + ' for this subcategory.';
            } else if (meta.maxAmount > 0 && amt > meta.maxAmount) {
                msg = 'Amount cannot be more than ' + money(meta.maxAmount) + ' for this subcategory.';
            }
        } else if (meta.expenseType === 'food') {
            if (meta.fixAmount > 0 && amt > meta.fixAmount) {
                msg = 'Amount cannot be more than ' + money(meta.fixAmount) + ' for this subcategory.';
            }
        } else if (meta.expenseType === 'kilometer') {
            var km = parseFloat((kmQty && kmQty.value) || '0') || 0;
            if (km <= 0) {
                msg = 'Kilometers is required for this subcategory.';
            } else {
                var maxAllowed = Math.round(km * meta.perKmRate * 100) / 100;
                if (amt > maxAllowed) {
                    msg = 'Amount cannot be more than ' + money(maxAllowed) + ' for this subcategory.';
                }
            }
        }
        if (!msg && meta.imageRequired && attachment) {
            var hasFile = attachment.files && attachment.files.length > 0;
            var hasExisting = !!(form && (
                form.querySelector('a[href*="uploads/expense/"]')
                || form.querySelector('a[href*="storage/attachments/expense/"]')
            ));
            if (!hasFile && !hasExisting) {
                msg = 'Image upload is required for this subcategory.';
            }
        }
        if (msg) {
            e.preventDefault();
            if (window.toastr && typeof window.toastr.error === 'function') {
                window.toastr.error(msg);
            } else {
                alert(msg);
            }
        }
    }

    function onCatOrUserChange() {
        rebuildSubcategories(sub.value);
    }

    cat.addEventListener('change', onCatOrUserChange);
    if (user) {
        user.addEventListener('change', onCatOrUserChange);
    }
    sub.addEventListener('change', applySubcategoryRules);
    if (kmQty) {
        kmQty.addEventListener('input', recalcKmAmount);
        kmQty.addEventListener('change', recalcKmAmount);
    }
    if (form) {
        form.addEventListener('submit', validateBeforeSubmit);
    }
    if (window.jQuery) {
        jQuery(cat).on('change select2:select select2:clear', onCatOrUserChange);
        if (user) {
            jQuery(user).on('change select2:select select2:clear', onCatOrUserChange);
        }
        jQuery(sub).on('change select2:select select2:clear', applySubcategoryRules);
    }

    rebuildSubcategories(sub.value);
})();
