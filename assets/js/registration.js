/*
 * registration.js
 * ----------------------------------------------------------------------------
 * Enhances the registration form with:
 *   - a multi-step wizard (progress bar + Back/Next/Submit),
 *   - inline per-field validation (messages shown under each field),
 *   - a live cost summary (updates as plans are chosen; shows family discount),
 *   - add / remove child blocks,
 *   - the social-assistance funding toggle,
 *   - copying the drawn signature into a hidden input on submit.
 *
 * Prices shown here are only a preview; register_process.php recomputes the
 * authoritative amounts on the server.
 */
(function () {
    const form = document.getElementById('registration-form');
    if (!form) return;

    const d = form.dataset;
    const currency = d.currency || '€';
    const discountPct = parseFloat(d.discount || '0') || 0;

    /* =====================================================================
     * Money formatting (matches PHP money(): 1.234,56 €)
     * ===================================================================== */
    function formatMoney(n) {
        const fixed = (Math.round(n * 100) / 100).toFixed(2);
        let [intPart, dec] = fixed.split('.');
        intPart = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return intPart + ',' + dec + ' ' + currency;
    }

    /* =====================================================================
     * Inline validation
     * ===================================================================== */
    function fieldWrap(field) {
        return field.closest('label') || field.parentElement;
    }

    function showError(field, msg) {
        const wrap = fieldWrap(field);
        if (!wrap) return;
        wrap.classList.add('invalid');
        wrap.classList.remove('valid');
        let el = wrap.querySelector(':scope > .err-msg');
        if (!el) {
            el = document.createElement('small');
            el.className = 'err-msg';
            wrap.appendChild(el);
        }
        el.textContent = msg;
    }

    function clearError(field) {
        const wrap = fieldWrap(field);
        if (!wrap) return;
        wrap.classList.remove('invalid');
        const el = wrap.querySelector(':scope > .err-msg');
        if (el) el.remove();
    }

    function markValid(field) {
        const wrap = fieldWrap(field);
        if (wrap) wrap.classList.add('valid');
    }

    function validateField(field) {
        if (field.disabled || field.type === 'hidden' || field.type === 'radio') return true;
        if (field.type === 'checkbox') {
            if (field.required && !field.checked) { showError(field, d.msgRequired || 'Required'); return false; }
            clearError(field);
            return true;
        }
        if (!field.checkValidity()) {
            const msg = field.value.trim() === '' ? (d.msgRequired || 'Required') : (d.msgInvalid || 'Invalid');
            showError(field, msg);
            return false;
        }
        clearError(field);
        if (field.value.trim() !== '') markValid(field);
        return true;
    }

    function validateStep(stepEl) {
        let firstInvalid = null;

        stepEl.querySelectorAll('input, select, textarea').forEach(function (field) {
            if (!validateField(field) && !firstInvalid) firstInvalid = field;
        });

        // Password confirmation (step 1).
        const pw = stepEl.querySelector('input[name="password"]');
        const pw2 = stepEl.querySelector('input[name="password_confirm"]');
        if (pw && pw2 && pw.value && pw2.value && pw.value !== pw2.value) {
            showError(pw2, d.msgPw || 'Passwords do not match.');
            if (!firstInvalid) firstInvalid = pw2;
        }

        // Each child must have a plan selected (step 2).
        stepEl.querySelectorAll('.child-block').forEach(function (block) {
            const chosen = block.querySelector('input[name^="plan_id"]:checked');
            const grid = block.querySelector('.plan-grid');
            if (!chosen && grid) {
                grid.classList.add('invalid');
                let el = grid.parentElement.querySelector('.plan-err');
                if (!el) {
                    el = document.createElement('small');
                    el.className = 'err-msg plan-err';
                    grid.parentElement.appendChild(el);
                }
                el.textContent = d.msgPlan || 'Please choose a plan';
                if (!firstInvalid) firstInvalid = grid;
            } else if (grid) {
                grid.classList.remove('invalid');
                const el = grid.parentElement.querySelector('.plan-err');
                if (el) el.remove();
            }
        });

        // Signature (step 4).
        const sigCanvas = stepEl.querySelector('#signature-pad');
        if (sigCanvas && window.signaturePad && window.signaturePad.isEmpty()) {
            const block = sigCanvas.closest('.signature-block');
            let el = block.querySelector('.sig-err');
            if (!el) {
                el = document.createElement('small');
                el.className = 'err-msg sig-err';
                block.appendChild(el);
            }
            el.textContent = d.msgSig || 'Please provide a signature.';
            if (!firstInvalid) firstInvalid = sigCanvas;
        } else if (sigCanvas) {
            const el = sigCanvas.closest('.signature-block').querySelector('.sig-err');
            if (el) el.remove();
        }

        if (firstInvalid) {
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (typeof firstInvalid.focus === 'function') { try { firstInvalid.focus({ preventScroll: true }); } catch (e) { firstInvalid.focus(); } }
            return false;
        }
        return true;
    }

    // Clear a field's error as soon as the user fixes it.
    form.addEventListener('input', function (e) {
        const f = e.target;
        if (f.matches('input, select, textarea') && fieldWrap(f).classList.contains('invalid')) {
            validateField(f);
        }
    });

    /* =====================================================================
     * Wizard navigation
     * ===================================================================== */
    const steps = Array.prototype.slice.call(form.querySelectorAll('.wizard-step'));
    const progress = document.getElementById('wizard-progress');
    const backBtn = document.getElementById('wizard-back');
    const nextBtn = document.getElementById('wizard-next');
    const submitBtn = document.getElementById('wizard-submit');
    const countEl = document.getElementById('wizard-count');
    const total = steps.length;
    let current = 1;

    function showStep(n) {
        current = Math.max(1, Math.min(total, n));
        steps.forEach(function (s) {
            s.classList.toggle('active', parseInt(s.dataset.step, 10) === current);
        });
        if (progress) {
            progress.querySelectorAll('li').forEach(function (li) {
                const step = parseInt(li.dataset.step, 10);
                li.classList.toggle('active', step === current);
                li.classList.toggle('done', step < current);
            });
        }
        if (backBtn) backBtn.hidden = current === 1;
        if (nextBtn) nextBtn.hidden = current === total;
        if (submitBtn) submitBtn.hidden = current !== total;
        if (countEl) countEl.textContent = current + ' / ' + total;
        if (progress) progress.scrollIntoView({ behavior: 'smooth', block: 'start' });
        refreshSummary();
    }

    if (nextBtn) nextBtn.addEventListener('click', function () {
        const stepEl = steps[current - 1];
        if (validateStep(stepEl)) showStep(current + 1);
    });
    if (backBtn) backBtn.addEventListener('click', function () { showStep(current - 1); });

    // Progress bar: allow jumping back to a visited step.
    if (progress) progress.addEventListener('click', function (e) {
        const li = e.target.closest('li');
        if (!li) return;
        const target = parseInt(li.dataset.step, 10);
        if (target < current) showStep(target);
    });

    /* =====================================================================
     * Live cost summary
     * ===================================================================== */
    const summaries = Array.prototype.slice.call(form.querySelectorAll('[data-summary]'));

    function refreshSummary() {
        if (!summaries.length) return;
        const blocks = form.querySelectorAll('#children .child-block');
        const lines = [];
        let totalBefore = 0;
        blocks.forEach(function (block, i) {
            const chosen = block.querySelector('input[name^="plan_id"]:checked');
            if (!chosen) return;
            const monthly = parseFloat(chosen.dataset.monthly || '0') || 0;
            totalBefore += monthly;
            lines.push({
                label: (d.psChild || 'Child %N%').replace('%N%', i + 1) + ': ' + (chosen.dataset.planLabel || ''),
                monthly: monthly
            });
        });

        const applyDiscount = lines.length >= 2 && discountPct > 0;
        const totalAfter = applyDiscount ? totalBefore * (1 - discountPct / 100) : totalBefore;
        const discountAmount = totalBefore - totalAfter;

        summaries.forEach(function (box) {
            const ul = box.querySelector('.ps-lines');
            const discEl = box.querySelector('.ps-discount');
            const totalElm = box.querySelector('.ps-total');

            if (!lines.length) {
                ul.innerHTML = '<li class="ps-empty">' + (d.psNone || '') + '</li>';
                discEl.hidden = true;
                totalElm.textContent = '';
                return;
            }

            ul.innerHTML = lines.map(function (l) {
                return '<li><span class="ps-name">' + l.label + '</span>' +
                    '<span class="ps-amount">' + formatMoney(l.monthly) + '</span></li>';
            }).join('');

            if (applyDiscount) {
                discEl.hidden = false;
                const pctStr = (discountPct % 1 === 0) ? discountPct.toString() : discountPct.toFixed(2);
                discEl.innerHTML = '<span class="ps-name">' + (d.psDiscount || 'Discount') + ' (' + pctStr + '%)</span>' +
                    '<span class="ps-amount">−' + formatMoney(discountAmount) + '</span>';
            } else {
                discEl.hidden = true;
            }

            totalElm.innerHTML = '<span class="ps-name">' + (d.psTotal || 'Total') + '</span>' +
                '<span class="ps-amount">' + formatMoney(totalAfter) + '</span>';
        });
    }

    form.addEventListener('change', function (e) {
        if (e.target.matches('input[name^="plan_id"]')) refreshSummary();
    });

    /* =====================================================================
     * Add / remove children
     * ===================================================================== */
    const container = document.getElementById('children');
    const template = document.getElementById('child-template');
    const addBtn = document.getElementById('add-child');
    const childLabel = d.childLabel || 'Child %N%';

    function renumber() {
        container.querySelectorAll('.child-block').forEach(function (block, i) {
            const title = block.querySelector('.child-title');
            if (title) title.textContent = childLabel.replace('%N%', i + 1);
        });
    }

    if (addBtn && template && container) {
        addBtn.addEventListener('click', function () {
            const max = parseInt((document.getElementById('max-children') || {}).value || '10', 10);
            if (container.querySelectorAll('.child-block').length >= max) return;
            const index = parseInt(container.dataset.nextIndex || '1', 10);
            container.dataset.nextIndex = index + 1;
            const html = template.innerHTML.replace(/__INDEX__/g, index).replace(/__N__/g, index + 1);
            const wrap = document.createElement('div');
            wrap.innerHTML = html.trim();
            container.appendChild(wrap.firstElementChild);
            renumber();
            refreshSummary();
        });

        container.addEventListener('click', function (event) {
            const btn = event.target.closest('.remove-child');
            if (!btn) return;
            const block = btn.closest('.child-block');
            if (block) block.remove();
            renumber();
            refreshSummary();
        });
    }

    /* =====================================================================
     * Assistance funding toggle
     * ===================================================================== */
    const assist = document.getElementById('assistance');
    const assistWrap = document.getElementById('assistance-source-wrap');
    function toggleAssist() {
        if (assistWrap) assistWrap.style.display = (assist && assist.checked) ? '' : 'none';
    }
    if (assist) { assist.addEventListener('change', toggleAssist); toggleAssist(); }

    /* =====================================================================
     * Submit
     * ===================================================================== */
    form.addEventListener('submit', function (event) {
        // Validate the final step first (checkboxes + signature).
        if (!validateStep(steps[current - 1])) {
            event.preventDefault();
            return;
        }
        const hidden = document.getElementById('signature-data');
        if (hidden && window.signaturePad) hidden.value = window.signaturePad.toDataURL();
    });

    /* Init */
    showStep(1);
})();
