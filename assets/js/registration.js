/*
 * registration.js
 * ----------------------------------------------------------------------------
 * Client-side glue for the registration form:
 *   - Add / remove child blocks (each with its own pricing plan). Field names
 *     are indexed (student_name[i], plan_id[i], ...) so parallel arrays stay
 *     aligned on the server even after a middle block is removed.
 *   - Show/hide the social-assistance funding source.
 *   - Copies the drawn signature into the hidden input on submit and performs
 *     a couple of friendly checks. Server-side validation in
 *     register_process.php remains the authoritative source of truth.
 */
(function () {
    const form = document.getElementById('registration-form');
    if (!form) return;

    /* ---------------- Add / remove children ---------------- */
    const container = document.getElementById('children');
    const template = document.getElementById('child-template');
    const addBtn = document.getElementById('add-child');
    const childLabel = form.dataset.childLabel || 'Child %N%';

    function renumber() {
        const blocks = container.querySelectorAll('.child-block');
        blocks.forEach(function (block, i) {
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

            const html = template.innerHTML
                .replace(/__INDEX__/g, index)
                .replace(/__N__/g, index + 1);
            const wrap = document.createElement('div');
            wrap.innerHTML = html.trim();
            const block = wrap.firstElementChild;
            container.appendChild(block);
            renumber();
        });

        container.addEventListener('click', function (event) {
            const btn = event.target.closest('.remove-child');
            if (!btn) return;
            const block = btn.closest('.child-block');
            if (block) block.remove();
            renumber();
        });
    }

    /* ---------------- Assistance funding toggle ---------------- */
    const assist = document.getElementById('assistance');
    const assistWrap = document.getElementById('assistance-source-wrap');
    function toggleAssist() {
        if (assistWrap) assistWrap.style.display = (assist && assist.checked) ? '' : 'none';
    }
    if (assist) {
        assist.addEventListener('change', toggleAssist);
        toggleAssist();
    }

    /* ---------------- Submit checks ---------------- */
    form.addEventListener('submit', function (event) {
        const pw = form.querySelector('input[name="password"]');
        const pw2 = form.querySelector('input[name="password_confirm"]');
        if (pw && pw2 && pw.value !== pw2.value) {
            event.preventDefault();
            alert(form.dataset.msgPw || 'Passwords do not match.');
            pw2.focus();
            return;
        }

        if (window.signaturePad && window.signaturePad.isEmpty()) {
            event.preventDefault();
            alert(form.dataset.msgSig || 'Please provide a signature.');
            return;
        }

        const hidden = document.getElementById('signature-data');
        if (hidden && window.signaturePad) {
            hidden.value = window.signaturePad.toDataURL();
        }
    });
})();
