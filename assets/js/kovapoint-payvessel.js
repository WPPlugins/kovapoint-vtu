/* KovaPoint VTU PayVessel Checkout Launcher */
(function () {
    'use strict';

    var cfg = window.kovapointPayVesselConfig || {};
    var el = document.getElementById('kp-pv-status');
    var btn = document.getElementById('kp-pv-launch-btn');
    var modalWrap = document.getElementById('kp-pv-modal-wrap');
    var frameEl = document.getElementById('kp-pv-frame');

    function launchPayVessel() {
        if (!cfg.hosted_url || !modalWrap || !frameEl) {
            if (el) el.textContent = 'Click "Open PayVessel Hosted Page" to continue.';
            return;
        }
        frameEl.src = cfg.hosted_url;
        modalWrap.style.display = 'flex';
        document.body.style.overflowY = 'hidden';
        if (el) el.textContent = 'Complete payment inside the PayVessel modal...';
    }

    function closeModal() {
        if (modalWrap) modalWrap.style.display = 'none';
        if (frameEl) frameEl.src = 'about:blank';
        document.body.style.overflowY = 'auto';
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin !== 'https://checkout.payvessel.com') return;
        var data = ev.data || {};
        if (data.event === 'payment_success') {
            closeModal();
            if (el) el.textContent = 'Verifying payment...';
            if (cfg.callback_url) window.location.href = cfg.callback_url;
        } else if (data.event === 'payment_closed') {
            closeModal();
            if (el) el.textContent = 'Modal closed. Tap above to reopen or verify payment.';
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        if (btn) btn.addEventListener('click', launchPayVessel);
        setTimeout(launchPayVessel, 250);
    });
})();
