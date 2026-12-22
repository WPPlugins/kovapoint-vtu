/* KovaPoint VTU Storefront UI Scripts */
(function () {
    'use strict';

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    onReady(function () {
        // 1. Remove anti-autofill readonly attribute cleanly on focus
        document.querySelectorAll('[data-kovapoint-unreadonly="1"]').forEach(function (el) {
            el.addEventListener('focus', function () {
                el.removeAttribute('readonly');
            });
        });

        // 2. Password visibility eye toggles
        document.querySelectorAll('.kp-pw-toggle').forEach(function (btn) {
            if (btn.dataset.kovapointBound) return;
            btn.dataset.kovapointBound = '1';
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-pw-target');
                var inp = id ? document.getElementById(id) : null;
                if (!inp) return;
                var show = inp.type === 'password';
                inp.type = show ? 'text' : 'password';
                var eyeOpen = btn.querySelector('.kp-eye-open');
                var eyeOff = btn.querySelector('.kp-eye-off');
                if (eyeOpen) eyeOpen.style.display = show ? 'none' : 'block';
                if (eyeOff) eyeOff.style.display = show ? 'block' : 'none';
            });
        });

        // 3. Two-step registration wizard
        var regForm = document.getElementById('kp-reg-form');
        if (regForm) {
            var s1 = document.getElementById('kp-reg-step-1');
            var s2 = document.getElementById('kp-reg-step-2');
            var i1 = document.getElementById('kp-reg-ind-1');
            var i2 = document.getElementById('kp-reg-ind-2');
            var errBox = document.getElementById('kp-reg-client-err');
            var nextBtn = document.getElementById('kp-reg-next-btn');
            var backBtn = document.getElementById('kp-reg-back-btn');

            function setRegErr(msg) {
                if (!errBox) return;
                if (!msg) {
                    errBox.style.display = 'none';
                    errBox.textContent = '';
                    return;
                }
                errBox.textContent = msg;
                errBox.style.display = 'block';
            }

            if (nextBtn && s1 && s2) {
                nextBtn.addEventListener('click', function () {
                    setRegErr('');
                    var reqIds = ['kovapoint_reg_name', 'kovapoint_reg_user', 'kovapoint_reg_phone', 'kovapoint_reg_email', 'kovapoint_reg_pass', 'kovapoint_reg_pass2'];
                    for (var idx = 0; idx < reqIds.length; idx++) {
                        var el = document.getElementById(reqIds[idx]);
                        if (el && !el.value.trim()) {
                            setRegErr('Please complete all required account fields before continuing.');
                            el.focus();
                            return;
                        }
                    }
                    var p1 = (document.getElementById('kovapoint_reg_pass') || {}).value || '';
                    var p2 = (document.getElementById('kovapoint_reg_pass2') || {}).value || '';
                    if (p1.length < 6) {
                        setRegErr('Password must be at least 6 characters long.');
                        return;
                    }
                    if (p1 !== p2) {
                        setRegErr('Password and Confirm Password do not match.');
                        return;
                    }
                    s1.style.display = 'none';
                    s2.style.display = '';
                    if (i1) i1.style.color = '#94a3b8';
                    if (i2) i2.style.color = '#0f7640';
                    var pinEl = document.getElementById('kovapoint_reg_pin');
                    var pin2El = document.getElementById('kovapoint_reg_pin2');
                    if (pinEl) {
                        pinEl.required = true;
                        pinEl.focus();
                    }
                    if (pin2El) pin2El.required = true;
                });
            }

            regForm.addEventListener('submit', function (e) {
                if (s1 && s1.style.display !== 'none') {
                    e.preventDefault();
                    if (nextBtn) nextBtn.click();
                }
            });

            if (backBtn && s1 && s2) {
                backBtn.addEventListener('click', function () {
                    setRegErr('');
                    s2.style.display = 'none';
                    s1.style.display = '';
                    if (i1) i1.style.color = '#0f7640';
                    if (i2) i2.style.color = '#94a3b8';
                    var pinEl = document.getElementById('kovapoint_reg_pin');
                    var pin2El = document.getElementById('kovapoint_reg_pin2');
                    if (pinEl) pinEl.required = false;
                    if (pin2El) pin2El.required = false;
                });
            }
        }

        // 4. Broadcast Dashboard Popups & Inline Banners
        document.querySelectorAll('.kpd-popup-overlay').forEach(function (el) {
            var id = el.getAttribute('data-popup-id');
            try {
                if (id && localStorage.getItem('kovapoint_bc_dismiss_' + id) === '1') {
                    return;
                }
            } catch (e) {}
            el.style.display = 'flex';
            el.querySelectorAll('.kpd-popup-dismiss').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    el.style.display = 'none';
                    try { if (id) localStorage.setItem('kovapoint_bc_dismiss_' + id, '1'); } catch (e) {}
                });
            });
            el.addEventListener('click', function (ev) {
                if (ev.target === el) {
                    el.style.display = 'none';
                    try { if (id) localStorage.setItem('kovapoint_bc_dismiss_' + id, '1'); } catch (e) {}
                }
            });
        });

        document.querySelectorAll('.kp-ent-broadcast-banner').forEach(function (el) {
            var id = el.getAttribute('data-broadcast-id');
            try {
                if (id && localStorage.getItem('kovapoint_bc_dismiss_' + id) === '1') {
                    el.style.display = 'none';
                    return;
                }
            } catch (e) {}
            var btn = el.querySelector('.kp-ent-dismiss-bc');
            if (btn) {
                btn.addEventListener('click', function () {
                    el.style.display = 'none';
                    try { if (id) localStorage.setItem('kovapoint_bc_dismiss_' + id, '1'); } catch (e) {}
                });
            }
        });

        // 5. User Dashboard Drawer, Alerts Modal, Balance Mask & Copy Pills
        var sidebar = document.getElementById('kpd-sidebar');
        var overlay = document.getElementById('kpd-overlay');
        var openBtn = document.getElementById('kpd-menu-btn');
        var mobMenuBtn = document.getElementById('kpd-mob-menu-btn');
        var mobileMenuTab = document.getElementById('kpd-mobile-menu-tab');
        var closeBtn = document.getElementById('kpd-side-close');
        if (sidebar || overlay || openBtn || mobMenuBtn || mobileMenuTab || closeBtn) {
            var toggleSide = function (show) {
                if (sidebar) sidebar.classList.toggle('open', show);
                if (overlay) overlay.classList.toggle('open', show);
            };
            if (openBtn) openBtn.addEventListener('click', function () { toggleSide(true); });
            if (mobMenuBtn) mobMenuBtn.addEventListener('click', function () { toggleSide(true); });
            if (mobileMenuTab) mobileMenuTab.addEventListener('click', function () { toggleSide(true); });
            if (closeBtn) closeBtn.addEventListener('click', function () { toggleSide(false); });
            if (overlay) overlay.addEventListener('click', function () { toggleSide(false); });
        }

        var alertsBtn = document.getElementById('kpd-mob-alerts-btn');
        var alertsModal = document.getElementById('kpd-alerts-modal');
        var alertsClose = document.getElementById('kpd-alerts-close');
        var alertsBackdrop = document.getElementById('kpd-alerts-backdrop');
        if (alertsBtn && alertsModal) {
            var toggleAlerts = function (show) {
                alertsModal.classList.toggle('open', show);
            };
            alertsBtn.addEventListener('click', function () { toggleAlerts(true); });
            if (alertsClose) alertsClose.addEventListener('click', function () { toggleAlerts(false); });
            if (alertsBackdrop) alertsBackdrop.addEventListener('click', function () { toggleAlerts(false); });
        }

        // 5b. Dashboard Dark Mode Toggle (Synced with kovapoint_theme_mode across desktop & mobile)
        var dashShell = document.getElementById('kp-dashboard-shell');
        var themeToggles = [document.getElementById('kpd-theme-toggle'), document.getElementById('kpd-mob-theme-toggle')].filter(Boolean);
        if (dashShell) {
            var applyWpTheme = function (isDark) {
                dashShell.classList.toggle('kpd-dark', isDark);
                document.documentElement.classList.toggle('kpd-dark', isDark);
                themeToggles.forEach(function (btn) {
                    var moon = btn.querySelector('.kpd-ico-moon');
                    var sun = btn.querySelector('.kpd-ico-sun');
                    if (moon) moon.style.display = isDark ? 'none' : 'block';
                    if (sun) sun.style.display = isDark ? 'block' : 'none';
                });
            };
            var initDark = false;
            try { initDark = localStorage.getItem('kovapoint_theme_mode') === 'dark'; } catch (e) {}
            applyWpTheme(initDark);
            themeToggles.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var next = !dashShell.classList.contains('kpd-dark');
                    try { localStorage.setItem('kovapoint_theme_mode', next ? 'dark' : 'light'); } catch (e) {}
                    applyWpTheme(next);
                });
            });
        }

        var eyeBtns = [document.getElementById('kpd-eye-btn'), document.getElementById('kpd-mob-eye-btn')].filter(Boolean);
        var balEls = [document.getElementById('kpd-balance-fig'), document.getElementById('kpd-mob-balance-fig')].filter(Boolean);
        if (balEls.length) {
            var hidden = false;
            try { hidden = localStorage.getItem('kovapoint_hide_bal') === '1'; } catch (e) {}
            var renderBal = function () {
                balEls.forEach(function (el) {
                    el.textContent = hidden ? '₦••••••' : (el.getAttribute('data-real') || '₦0.00');
                });
            };
            renderBal();
            eyeBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    hidden = !hidden;
                    try { localStorage.setItem('kovapoint_hide_bal', hidden ? '1' : '0'); } catch (e) {}
                    renderBal();
                });
            });
        }

        document.querySelectorAll('[data-kpd-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var val = btn.getAttribute('data-kpd-copy') || '';
                if (navigator.clipboard && val) {
                    navigator.clipboard.writeText(val);
                    var orig = btn.textContent;
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = orig; }, 1400);
                }
            });
        });

        // 6. Customer Profile Form
        var profForm = document.getElementById('kp-profile-form');
        if (profForm) {
            var profNotice = document.getElementById('kp-profile-notice');
            var profBtn = document.getElementById('kp-prof-save-btn');
            var profAjax = profForm.getAttribute('data-ajax-url') || '';
            var profNonce = profForm.getAttribute('data-nonce') || '';

            function showProfMsg(msg, ok) {
                if (!profNotice) return;
                profNotice.textContent = msg;
                profNotice.className = 'kp-notice ' + (ok ? 'kp-notice-success' : 'kp-notice-error');
                profNotice.style.display = 'block';
            }

            profForm.addEventListener('submit', function (e) {
                e.preventDefault();
                if (profBtn) { profBtn.disabled = true; profBtn.textContent = 'Saving...'; }
                var fd = new FormData();
                fd.append('action', 'kovapoint_update_profile');
                fd.append('nonce', profNonce);
                fd.append('first_name', (document.getElementById('kp-prof-first') || {}).value ? document.getElementById('kp-prof-first').value.trim() : '');
                fd.append('last_name', (document.getElementById('kp-prof-last') || {}).value ? document.getElementById('kp-prof-last').value.trim() : '');
                fd.append('display_name', (document.getElementById('kp-prof-display') || {}).value ? document.getElementById('kp-prof-display').value.trim() : '');
                fd.append('user_email', (document.getElementById('kp-prof-email') || {}).value ? document.getElementById('kp-prof-email').value.trim() : '');
                fd.append('phone', (document.getElementById('kp-prof-phone') || {}).value ? document.getElementById('kp-prof-phone').value.trim() : '');
                fd.append('current_password', (document.getElementById('kp-prof-curpw') || {}).value || '');
                fd.append('new_password', (document.getElementById('kp-prof-newpw') || {}).value || '');
                fd.append('confirm_password', (document.getElementById('kp-prof-cfmpw') || {}).value || '');

                fetch(profAjax, { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (r) {
                        if (profBtn) { profBtn.disabled = false; profBtn.textContent = 'Save Profile Changes'; }
                        if (r.success) {
                            showProfMsg((r.data && r.data.message) ? r.data.message : 'Saved!', true);
                            var cur = document.getElementById('kp-prof-curpw');
                            var nw = document.getElementById('kp-prof-newpw');
                            var cfm = document.getElementById('kp-prof-cfmpw');
                            if (cur) cur.value = '';
                            if (nw) nw.value = '';
                            if (cfm) cfm.value = '';
                        } else {
                            showProfMsg((r.data && r.data.message) ? r.data.message : 'Unable to save profile.', false);
                        }
                    })
                    .catch(function () {
                        if (profBtn) { profBtn.disabled = false; profBtn.textContent = 'Save Profile Changes'; }
                        showProfMsg('Network error saving profile.', false);
                    });
            });
        }

        // 7. Customer Security 2FA Challenge & Toggle
        var secWrap = document.getElementById('kp-security-wrap');
        if (secWrap) {
            var secAjax = secWrap.getAttribute('data-ajax-url') || '';
            var secNonce = secWrap.getAttribute('data-nonce') || '';
            var sendBtn = document.getElementById('kp-2fa-send-btn');
            var confirmForm = document.getElementById('kp-2fa-confirm-form');
            var confirmBtn = document.getElementById('kp-2fa-confirm-btn');
            var codeInput = document.getElementById('kp-2fa-code');
            var notice = document.getElementById('kp-2fa-notice');
            var badge = document.getElementById('kp-2fa-status-badge');

            function showSecMsg(msg, ok) {
                if (!notice) return;
                notice.textContent = msg;
                notice.className = 'kp-notice ' + (ok ? 'kp-notice-success' : 'kp-notice-error');
                notice.style.display = 'block';
            }

            if (sendBtn) {
                sendBtn.addEventListener('click', function () {
                    sendBtn.disabled = true;
                    var orig = sendBtn.textContent;
                    sendBtn.textContent = 'Sending OTP...';
                    var fd = new FormData();
                    fd.append('action', 'kovapoint_2fa_send_code');
                    fd.append('nonce', secNonce);
                    fetch(secAjax, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (r) {
                            sendBtn.disabled = false;
                            sendBtn.textContent = orig;
                            if (r.success) {
                                showSecMsg(r.data.message || 'Verification code sent.', true);
                                if (confirmForm) confirmForm.style.display = 'grid';
                                if (codeInput) codeInput.focus();
                            } else {
                                showSecMsg((r.data && r.data.message) ? r.data.message : 'Unable to dispatch OTP.', false);
                            }
                        })
                        .catch(function () {
                            sendBtn.disabled = false;
                            sendBtn.textContent = orig;
                            showSecMsg('Network error sending verification code.', false);
                        });
                });
            }

            if (confirmForm && codeInput) {
                confirmForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var code = codeInput.value.replace(/\D/g, '').trim();
                    if (code.length !== 6) {
                        showSecMsg('Enter the full 6-digit verification code.', false);
                        return;
                    }
                    if (confirmBtn) confirmBtn.disabled = true;
                    var fd = new FormData();
                    fd.append('action', 'kovapoint_2fa_confirm');
                    fd.append('code', code);
                    fd.append('nonce', secNonce);
                    fetch(secAjax, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (r) {
                            if (confirmBtn) confirmBtn.disabled = false;
                            if (r.success) {
                                var on = !!(r.data && r.data.enabled);
                                showSecMsg(r.data.message || 'Updated.', true);
                                confirmForm.style.display = 'none';
                                confirmForm.reset();
                                if (badge) {
                                    badge.textContent = on ? '2FA Active' : 'Disabled';
                                    badge.className = 'kp-status-badge ' + (on ? 'success' : 'pending');
                                }
                                if (sendBtn) {
                                    sendBtn.style.background = on ? '#b91c1c' : '#0f7640';
                                    sendBtn.textContent = on ? 'Send Code to Disable Email 2FA' : 'Send Code to Enable Email 2FA';
                                }
                            } else {
                                showSecMsg((r.data && r.data.message) ? r.data.message : 'Verification failed.', false);
                            }
                        })
                        .catch(function () {
                            if (confirmBtn) confirmBtn.disabled = false;
                            showSecMsg('Network error verifying 2FA code.', false);
                        });
                });
            }
        }

        // 8. Own a VTU Portal Checkout Wizard
        var opApp = document.getElementById('kp-own-portal-app');
        if (opApp && opApp.getAttribute('data-config')) {
            var opCfg = {};
            try { opCfg = JSON.parse(opApp.getAttribute('data-config') || '{}'); } catch (e) {}
            var opAjaxUrl = opCfg.ajaxUrl || '';
            var opNonce = opCfg.nonce || '';
            var opRetUrl = opCfg.retUrl || '';
            var state = {
                step: 1,
                planId: Number(opCfg.planId || 0),
                planName: opCfg.planName || '',
                planPrice: Number(opCfg.planPrice || 0),
                ext: opCfg.ext || '.com.ng',
                isFreeDomain: !!opCfg.isFreeDomain,
                domainPrice: Number(opCfg.domainPrice || 0),
                domainAvailable: false,
                subdomain: '',
                timer: null
            };
            var bizInput = document.getElementById('kp-op-biz-name');
            var checkBtn = document.getElementById('kp-op-check-btn');
            var statusEl = document.getElementById('kp-op-domain-status');
            var suggRow = document.getElementById('kp-op-domain-suggestions');
            var step1Hint = document.getElementById('kp-op-step1-hint');
            var toStep2Btn = document.getElementById('kp-op-to-step-2');
            var toStep3Btn = document.getElementById('kp-op-to-step-3');
            var back1Btn = document.getElementById('kp-op-back-1');
            var back2Btn = document.getElementById('kp-op-back-2');
            var editDomBtn = document.getElementById('kp-op-edit-domain-btn');
            var editPlnBtn = document.getElementById('kp-op-edit-plan-btn');
            var editDom3 = document.getElementById('kp-op-edit-dom3-btn');
            var s2Badge = document.getElementById('kp-op-step2-domain-badge');
            var sumPlan = document.getElementById('kp-op-sum-plan');
            var sumDom = document.getElementById('kp-op-sum-domain');
            var sumTot = document.getElementById('kp-op-sum-total');
            var formEl = document.getElementById('kp-op-checkout-form');
            var noticeEl = document.getElementById('kp-op-checkout-notice');
            var payBtn = document.getElementById('kp-op-pay-btn');

            function slugify(val) {
                return (val || '').toLowerCase().replace(/[^a-z0-9-]/g, '').replace(/^-+|-+$/g, '');
            }
            function fmtNaira(num) {
                return '₦' + Number(num || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            function setOpStatus(cls, txt) {
                if (!statusEl) return;
                statusEl.className = 'kp-op-status ' + cls;
                statusEl.textContent = txt;
            }
            function refreshWizardNav() {
                var canStep2 = state.domainAvailable;
                var canStep3 = canStep2 && state.planId > 0;
                if (toStep2Btn) toStep2Btn.disabled = !canStep2;
                if (toStep3Btn) toStep3Btn.disabled = !canStep3;
                if (step1Hint) {
                    step1Hint.textContent = canStep2
                        ? 'Domain verified! Continue to pick your package.'
                        : 'Confirm an available domain to proceed to packages.';
                }
                document.querySelectorAll('.kp-op-step-tab').forEach(function (tab) {
                    var n = Number(tab.getAttribute('data-step') || 1);
                    var done = (n === 1 && canStep2 && state.step > 1) || (n === 2 && canStep3 && state.step > 2);
                    var unlocked = (n === 1) || (n === 2 && canStep2) || (n === 3 && canStep3);
                    tab.classList.toggle('active', n === state.step);
                    tab.classList.toggle('done', done);
                    tab.classList.toggle('locked', !unlocked && n !== state.step);
                    var numEl = document.getElementById('kp-op-snum-' + n);
                    if (numEl) numEl.textContent = done ? '✓' : String(n);
                });
            }
            function updateSummary() {
                if (sumPlan) sumPlan.textContent = state.planName + ' (' + fmtNaira(state.planPrice) + ')';
                var sub = slugify(bizInput ? bizInput.value : '');
                state.subdomain = sub;
                var domLabel = sub ? (sub + state.ext + (state.isFreeDomain ? ' (FREE)' : ' (+' + fmtNaira(state.domainPrice) + ')')) : 'Enter business name in Step 1';
                if (sumDom) sumDom.textContent = domLabel;
                if (s2Badge) s2Badge.textContent = sub ? (sub + state.ext + (state.isFreeDomain ? ' — FREE' : ' (+' + fmtNaira(state.domainPrice) + ')')) : '—';
                var domFee = state.isFreeDomain ? 0 : Number(state.domainPrice || 0);
                if (sumTot) sumTot.textContent = fmtNaira(Number(state.planPrice || 0) + domFee);
                refreshWizardNav();
            }
            function goToStep(stepNum) {
                if (stepNum === 2 && !state.domainAvailable) {
                    setOpStatus('bad', 'Please check and confirm an available domain name first.');
                    if (bizInput) bizInput.focus();
                    return;
                }
                if (stepNum === 3 && (!state.domainAvailable || !state.planId)) {
                    return;
                }
                state.step = stepNum;
                [1, 2, 3].forEach(function (n) {
                    var panel = document.getElementById('kp-op-step-' + n);
                    if (panel) panel.classList.toggle('active', n === stepNum);
                });
                refreshWizardNav();
                if (typeof opApp.scrollIntoView === 'function') {
                    opApp.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
            function renderSuggestions(list) {
                if (!suggRow) return;
                suggRow.textContent = '';
                if (!Array.isArray(list) || !list.length) {
                    suggRow.style.display = 'none';
                    return;
                }
                var lbl = document.createElement('span');
                lbl.style.cssText = 'font-size:12px;font-weight:700;color:#475569;';
                lbl.textContent = 'Available suggestions:';
                suggRow.appendChild(lbl);
                list.slice(0, 5).forEach(function (item) {
                    var raw = typeof item === 'string' ? item : (item && (item.domain || item.name) ? (item.domain || item.name) : '');
                    if (!raw) return;
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'kp-op-sugg-chip';
                    btn.textContent = raw;
                    btn.addEventListener('click', function () {
                        var slug = raw.split('.')[0];
                        if (bizInput) bizInput.value = slug;
                        runDomainCheck();
                    });
                    suggRow.appendChild(btn);
                });
                suggRow.style.display = 'flex';
            }
            function runDomainCheck() {
                var sub = slugify(bizInput ? bizInput.value : '');
                state.subdomain = sub;
                renderSuggestions([]);
                updateSummary();
                if (sub.length < 3) {
                    state.domainAvailable = false;
                    setOpStatus('wait', 'Enter at least 3 letters/numbers to check domain availability.');
                    refreshWizardNav();
                    return;
                }
                state.domainAvailable = false;
                setOpStatus('wait', 'Checking availability for ' + sub + state.ext + '...');
                refreshWizardNav();
                var fd = new FormData();
                fd.append('action', 'kovapoint_portal_check_domain');
                fd.append('nonce', opNonce);
                fd.append('name', sub);
                fd.append('extension', state.ext);
                fetch(opAjaxUrl, { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success && res.data) {
                            var d = res.data;
                            if (d.available) {
                                state.domainAvailable = true;
                                state.isFreeDomain = !!d.is_free;
                                state.domainPrice = Number(d.purchase_price || 0);
                                setOpStatus('ok', '✓ ' + (d.domain || (sub + state.ext)) + ' is available! ' + (d.is_free ? '(Included FREE in your package)' : '(+' + fmtNaira(d.purchase_price) + ' domain fee)'));
                            } else {
                                state.domainAvailable = false;
                                setOpStatus('bad', d.reason || ((d.domain || (sub + state.ext)) + ' is already taken. Try another name.'));
                                if (Array.isArray(d.suggestions) && d.suggestions.length) {
                                    renderSuggestions(d.suggestions);
                                }
                            }
                        } else {
                            state.domainAvailable = false;
                            setOpStatus('bad', (res && res.data && res.data.message) ? res.data.message : 'Unable to check domain availability.');
                        }
                        updateSummary();
                    })
                    .catch(function () {
                        state.domainAvailable = false;
                        setOpStatus('bad', 'Network error while verifying domain availability.');
                        refreshWizardNav();
                    });
            }
            if (bizInput) {
                bizInput.addEventListener('input', function () {
                    clearTimeout(state.timer);
                    state.domainAvailable = false;
                    updateSummary();
                    state.timer = setTimeout(runDomainCheck, 450);
                });
            }
            if (checkBtn) checkBtn.addEventListener('click', runDomainCheck);
            document.querySelectorAll('.kp-op-ext-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.querySelectorAll('.kp-op-ext-btn').forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    state.ext = btn.getAttribute('data-ext') || '.com.ng';
                    state.isFreeDomain = btn.getAttribute('data-free') === '1';
                    state.domainPrice = Number(btn.getAttribute('data-price') || 0);
                    state.domainAvailable = false;
                    updateSummary();
                    if (slugify(bizInput ? bizInput.value : '').length >= 3) {
                        runDomainCheck();
                    }
                });
            });
            document.querySelectorAll('.kp-op-plan').forEach(function (card) {
                card.addEventListener('click', function () {
                    document.querySelectorAll('.kp-op-plan').forEach(function (c) {
                        c.classList.remove('active');
                        var b = c.querySelector('.kp-op-select-plan-btn');
                        if (b) b.textContent = 'Select Package';
                    });
                    card.classList.add('active');
                    var b = card.querySelector('.kp-op-select-plan-btn');
                    if (b) b.textContent = 'Selected Package ✓';
                    state.planId = Number(card.getAttribute('data-plan-id') || 0);
                    state.planName = card.getAttribute('data-plan-name') || '';
                    state.planPrice = Number(card.getAttribute('data-plan-price') || 0);
                    updateSummary();
                });
            });
            document.querySelectorAll('.kp-op-step-tab').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    var targetStep = Number(tab.getAttribute('data-step') || 1);
                    if (targetStep === 1 || (targetStep === 2 && state.domainAvailable) || (targetStep === 3 && state.domainAvailable && state.planId > 0)) {
                        goToStep(targetStep);
                    }
                });
            });
            if (toStep2Btn) toStep2Btn.addEventListener('click', function () { goToStep(2); });
            if (toStep3Btn) toStep3Btn.addEventListener('click', function () { goToStep(3); });
            if (back1Btn) back1Btn.addEventListener('click', function () { goToStep(1); });
            if (back2Btn) back2Btn.addEventListener('click', function () { goToStep(2); });
            if (editDomBtn) editDomBtn.addEventListener('click', function () { goToStep(1); });
            if (editDom3) editDom3.addEventListener('click', function () { goToStep(1); });
            if (editPlnBtn) editPlnBtn.addEventListener('click', function () { goToStep(2); });

            function showCheckoutNotice(msg, ok) {
                if (!noticeEl) return;
                noticeEl.textContent = msg;
                noticeEl.className = 'kp-notice ' + (ok ? 'kp-notice-success' : 'kp-notice-error');
                noticeEl.style.display = 'block';
            }

            if (formEl) {
                formEl.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var bizName = (bizInput ? bizInput.value : '').trim();
                    var sub = slugify(bizName);
                    if (bizName.length < 3 || sub.length < 3) {
                        goToStep(1);
                        setOpStatus('bad', 'Please enter a valid portal business name (minimum 3 characters).');
                        if (bizInput) bizInput.focus();
                        return;
                    }
                    if (!state.domainAvailable) {
                        goToStep(1);
                        setOpStatus('bad', 'Please check and confirm an available domain name before paying.');
                        return;
                    }
                    var cName = (document.getElementById('kp-op-cust-name').value || '').trim();
                    var cEmail = (document.getElementById('kp-op-cust-email').value || '').trim();
                    var cPhone = (document.getElementById('kp-op-cust-phone').value || '').trim();
                    var gw = (document.getElementById('kp-op-gateway').value || '');
                    if (payBtn) {
                        payBtn.disabled = true;
                        payBtn.textContent = 'Preparing Secure Checkout...';
                    }
                    var fd = new FormData();
                    fd.append('action', 'kovapoint_portal_checkout');
                    fd.append('nonce', opNonce);
                    fd.append('plan_id', String(state.planId));
                    fd.append('business_name', bizName);
                    fd.append('subdomain', sub);
                    fd.append('domain_extension', state.ext);
                    fd.append('customer_name', cName);
                    fd.append('customer_email', cEmail);
                    fd.append('customer_phone', cPhone);
                    fd.append('gateway', gw);
                    fd.append('return_url', opRetUrl);
                    fetch(opAjaxUrl, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            if (res && res.success && res.data && res.data.checkout_url) {
                                showCheckoutNotice('Redirecting to secure payment checkout...', true);
                                window.location.href = res.data.checkout_url;
                            } else {
                                if (payBtn) {
                                    payBtn.disabled = false;
                                    payBtn.textContent = 'Pay & Launch My Portal →';
                                }
                                showCheckoutNotice((res && res.data && res.data.message) ? res.data.message : 'Unable to start payment checkout.', false);
                            }
                        })
                        .catch(function () {
                            if (payBtn) {
                                payBtn.disabled = false;
                                payBtn.textContent = 'Pay & Launch My Portal →';
                            }
                            showCheckoutNotice('Network error while connecting to secure checkout.', false);
                        });
                });
            }
            updateSummary();
        }

        // 9. Public Pricing Table Shortcode (supports multiple instances per page)
        document.querySelectorAll('.kp-public-pricing-table').forEach(function (root) {
            var curType = 'all';
            var curSym = root.getAttribute('data-curr-sym') || '₦';
            var rows = root.querySelectorAll('.kp-pt-row');
            var emptyEl = root.querySelector('.kp-pt-empty');
            var search = root.querySelector('.kp-pt-search');
            var pkgSel = root.querySelector('.kp-pt-pkg-select');

            function fmtPrice(n) {
                return curSym + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function filterPtRows() {
                var q = search ? search.value.trim().toLowerCase() : '';
                var vis = 0;
                rows.forEach(function (r) {
                    var okType = (curType === 'all' || r.dataset.type === curType);
                    var okQ = (!q || (r.dataset.search || '').indexOf(q) !== -1);
                    r.style.display = (okType && okQ) ? '' : 'none';
                    if (okType && okQ) vis++;
                });
                if (emptyEl) emptyEl.style.display = (vis === 0 && rows.length > 0) ? '' : 'none';
            }

            root.querySelectorAll('.kp-pt-tab').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    curType = btn.dataset.type || 'all';
                    root.querySelectorAll('.kp-pt-tab').forEach(function (b) {
                        var on = (b === btn);
                        b.style.background = on ? '#0f7640' : '#ffffff';
                        b.style.color = on ? '#ffffff' : '#334155';
                        b.style.borderColor = on ? '#0f7640' : '#cbd5e1';
                    });
                    filterPtRows();
                });
            });

            if (search) {
                search.addEventListener('input', filterPtRows);
            }

            if (pkgSel) {
                pkgSel.addEventListener('change', function () {
                    var pkg = pkgSel.value || 'standard';
                    rows.forEach(function (r) {
                        try {
                            var map = JSON.parse(r.dataset.prices || '{}');
                            var p = (pkg in map) ? Number(map[pkg]) : Number(map.standard || 0);
                            var s = Number(map.standard || p);
                            var pEl = r.querySelector('.kp-pt-price');
                            var sEl = r.querySelector('.kp-pt-std');
                            if (pEl) pEl.textContent = fmtPrice(p);
                            if (sEl) {
                                sEl.textContent = fmtPrice(s);
                                sEl.style.display = (p < s - 0.01) ? 'inline' : 'none';
                            }
                        } catch (e) {}
                    });
                });
            }
        });
    });
})();
