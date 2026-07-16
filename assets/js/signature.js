/*
 * signature.js
 * ----------------------------------------------------------------------------
 * Lightweight HTML5 Canvas signature pad. Supports mouse and touch input,
 * handles high-DPI screens, and exposes helpers used by registration.js:
 *   - window.signaturePad.isEmpty()   -> boolean
 *   - window.signaturePad.toDataURL() -> base64 PNG (or '' if empty)
 *   - "clear" button wipes the canvas
 */
(function () {
    const canvas = document.getElementById('signature-pad');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    let drawing = false;
    let hasDrawn = false;

    // Scale the canvas for crisp lines on high-DPI (retina) displays while
    // keeping the CSS size defined by the layout.
    function setupCanvas() {
        const ratio = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width * ratio;
        canvas.height = rect.height * ratio;
        ctx.scale(ratio, ratio);
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#1a1a1a';
    }

    // Translate a mouse/touch event into canvas coordinates.
    function getPos(event) {
        const rect = canvas.getBoundingClientRect();
        const source = event.touches ? event.touches[0] : event;
        return {
            x: source.clientX - rect.left,
            y: source.clientY - rect.top,
        };
    }

    function start(event) {
        event.preventDefault();
        drawing = true;
        const pos = getPos(event);
        ctx.beginPath();
        ctx.moveTo(pos.x, pos.y);
    }

    function move(event) {
        if (!drawing) return;
        event.preventDefault();
        const pos = getPos(event);
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
        hasDrawn = true;
    }

    function end() {
        drawing = false;
    }

    // Mouse events
    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    window.addEventListener('mouseup', end);

    // Touch events
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', end);

    // Clear button
    const clearBtn = document.getElementById('clear-signature');
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            hasDrawn = false;
        });
    }

    // Recalculate on resize (keeps drawing area correct; clears content).
    window.addEventListener('resize', setupCanvas);
    setupCanvas();

    // Public API used by registration.js.
    window.signaturePad = {
        isEmpty: () => !hasDrawn,
        toDataURL: () => (hasDrawn ? canvas.toDataURL('image/png') : ''),
    };
})();
