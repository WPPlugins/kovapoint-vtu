/* KovaPoint VTU Admin Scripts */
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
        // 1. Generic confirmation forms & modal close triggers
        document.querySelectorAll('form[data-kovapoint-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                var msg = form.getAttribute('data-kovapoint-confirm') || 'Are you sure?';
                if (!window.confirm(msg)) {
                    e.preventDefault();
                }
            });
        });

        document.querySelectorAll('button[data-kovapoint-confirm], a[data-kovapoint-confirm]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                var msg = btn.getAttribute('data-kovapoint-confirm') || 'Are you sure?';
                if (!window.confirm(msg)) {
                    e.preventDefault();
                }
            });
        });

        document.querySelectorAll('[data-kovapoint-close]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = document.getElementById(btn.getAttribute('data-kovapoint-close') || '');
                if (target) {
                    target.style.display = 'none';
                }
            });
        });

        // 2. Storefront Theme Recommendation Notice Dismissal
        var themeNotice = document.getElementById('kp-storefront-theme-notice');
        if (themeNotice) {
            themeNotice.addEventListener('click', function (e) {
                if (e.target && e.target.closest('.notice-dismiss')) {
                    var fd = new FormData();
                    fd.append('action', 'kovapoint_dismiss_theme_notice');
                    fd.append('nonce', themeNotice.getAttribute('data-nonce') || '');
                    var ajaxEndpoint = themeNotice.getAttribute('data-ajax-url') || (typeof window.ajaxurl !== 'undefined' ? window.ajaxurl : '');
                    if (ajaxEndpoint) {
                        fetch(ajaxEndpoint, { method: 'POST', body: fd });
                    }
                }
            });
        }

        // 3. Plugin Deactivation Purge Modal (Plugins screen)
        var deactModal = document.getElementById('kp-deact-modal');
        if (deactModal) {
            var slug = deactModal.getAttribute('data-slug') || '';
            var purgeBase = deactModal.getAttribute('data-purge-base') || '';
            var link = document.querySelector('tr[data-plugin="' + slug + '"] .deactivate a, a[href*="action=deactivate"][href*="kovapoint-vtu"]');
            var cancelBtn = document.getElementById('kp-deact-cancel');
            var confirmBtn = document.getElementById('kp-deact-confirm');
            var purgeCb = document.getElementById('kp-deact-purge-cb');
            var uninstallCb = document.getElementById('kp-deact-uninstall-cb');
            if (link) {
                var origHref = link.getAttribute('href');
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (purgeCb) purgeCb.checked = false;
                    if (uninstallCb) uninstallCb.checked = false;
                    deactModal.style.display = 'flex';
                });
                if (cancelBtn) {
                    cancelBtn.addEventListener('click', function () {
                        deactModal.style.display = 'none';
                    });
                }
                if (confirmBtn) {
                    confirmBtn.addEventListener('click', function () {
                        if ((purgeCb && purgeCb.checked) || (uninstallCb && uninstallCb.checked)) {
                            var target = purgeBase;
                            if (purgeCb && purgeCb.checked) target += '&purge_data=1';
                            if (uninstallCb && uninstallCb.checked) target += '&remember_uninstall=1';
                            window.location.href = target;
                        } else {
                            window.location.href = origHref;
                        }
                    });
                }
            }
        }

        // 4. Add-on License Activation Modal (Dashboard / Settings)
        var addonModal = document.getElementById('kp-addon-activate-modal');
        if (addonModal) {
            var addonTitleEl = document.getElementById('kp-addon-modal-title');
            var addonTargetEl = document.getElementById('kp-addon-target');
            var addonKeyInput = document.getElementById('kp-addon-license-input');
            var addonStatusEl = document.getElementById('kp-addon-status');
            var addonForm = document.getElementById('kp-addon-activate-form');
            var addonSubmitBtn = document.getElementById('kp-addon-submit-btn');
            var addonCloseBtn = document.getElementById('kp-addon-modal-close');
            var addonCancelBtn = document.getElementById('kp-addon-cancel-btn');
            var addonNonce = addonModal.getAttribute('data-nonce') || '';
            var addonSubmitLabel = addonModal.getAttribute('data-submit-label') || 'Verify & Activate License';

            function openAddonModal(addon, heading) {
                if (!addonTargetEl || !addonTitleEl || !addonKeyInput) return;
                var target = addon || 'pro';
                addonTargetEl.value = target;
                addonTitleEl.textContent = heading || 'Activate Add-on License';
                addonKeyInput.value = '';
                addonKeyInput.placeholder = (target === 'enterprise') ? 'KP-WP-E**********' : 'KP-WP-P**********';
                if (addonStatusEl) addonStatusEl.style.display = 'none';
                if (addonSubmitBtn) {
                    addonSubmitBtn.disabled = false;
                    addonSubmitBtn.textContent = addonSubmitLabel;
                }
                addonModal.style.display = 'flex';
                addonKeyInput.focus();
            }

            document.querySelectorAll('.kp-open-addon-modal').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    openAddonModal(btn.getAttribute('data-addon'), btn.getAttribute('data-title'));
                });
            });
            if (addonCloseBtn) addonCloseBtn.addEventListener('click', function () { addonModal.style.display = 'none'; });
            if (addonCancelBtn) addonCancelBtn.addEventListener('click', function () { addonModal.style.display = 'none'; });

            if (addonForm) {
                addonForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var key = addonKeyInput ? addonKeyInput.value.trim() : '';
                    if (!key) return;

                    if (addonSubmitBtn) {
                        addonSubmitBtn.disabled = true;
                        addonSubmitBtn.textContent = 'Verifying...';
                    }
                    if (addonStatusEl) {
                        addonStatusEl.style.display = 'block';
                        addonStatusEl.style.background = '#eff6ff';
                        addonStatusEl.style.color = '#1e40af';
                        addonStatusEl.textContent = 'Connecting to server, verifying single-site license, and checking add-on...';
                    }

                    var fd = new FormData();
                    fd.append('action', 'kovapoint_activate_addon');
                    fd.append('nonce', addonNonce);
                    fd.append('addon', addonTargetEl ? addonTargetEl.value : 'pro');
                    fd.append('license_key', key);

                    fetch(window.ajaxurl, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (r) {
                            if (r.success && r.data) {
                                if (addonStatusEl) {
                                    addonStatusEl.style.background = '#ecfdf5';
                                    addonStatusEl.style.color = '#065f46';
                                    addonStatusEl.textContent = r.data.message || 'Add-on activated! Reloading...';
                                }
                                setTimeout(function () {
                                    var url = new URL(window.location.href);
                                    url.searchParams.delete('activate_addon');
                                    window.location.href = url.toString();
                                }, 1000);
                            } else {
                                if (addonSubmitBtn) {
                                    addonSubmitBtn.disabled = false;
                                    addonSubmitBtn.textContent = addonSubmitLabel;
                                }
                                if (addonStatusEl) {
                                    addonStatusEl.style.background = '#fef2f2';
                                    addonStatusEl.style.color = '#b91c1c';
                                    addonStatusEl.textContent = (r.data && r.data.message) ? r.data.message : 'Activation failed.';
                                }
                            }
                        })
                        .catch(function () {
                            if (addonSubmitBtn) {
                                addonSubmitBtn.disabled = false;
                                addonSubmitBtn.textContent = addonSubmitLabel;
                            }
                            if (addonStatusEl) {
                                addonStatusEl.style.background = '#fef2f2';
                                addonStatusEl.style.color = '#b91c1c';
                                addonStatusEl.textContent = 'Network error while activating add-on.';
                            }
                        });
                });
            }

            var preopen = addonModal.getAttribute('data-preopen') || '';
            if (preopen === 'pro' || preopen === 'enterprise') {
                openAddonModal(preopen, preopen === 'enterprise' ? 'Activate KovaPoint Enterprise Add-on' : 'Activate KovaPoint Pro Add-on');
            }
        }

        // 5. Settings: Copy Webhook URLs
        var copyWhBtn = document.getElementById('kp-copy-all-webhooks');
        if (copyWhBtn) {
            copyWhBtn.addEventListener('click', function () {
                var txt = copyWhBtn.getAttribute('data-urls') || '';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(txt).then(function () {
                        copyWhBtn.textContent = 'Copied!';
                        setTimeout(function () { copyWhBtn.textContent = 'Copy All Webhook URLs'; }, 1800);
                    });
                }
            });
        }

        // 6. Settings: Manual Bank Accounts Repeater
        var bankWrap = document.getElementById('kp-manual-banks-list');
        var addBankBtn = document.getElementById('kp-add-bank-row');
        if (bankWrap && addBankBtn) {
            var nextBankIdx = parseInt(bankWrap.getAttribute('data-next-idx') || '1', 10) || 1;
            addBankBtn.addEventListener('click', function () {
                var row = document.createElement('div');
                row.className = 'kp-bank-row';
                row.style.cssText = 'display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:10px;align-items:center;';
                var fields = [
                    { key: 'bank_name', ph: 'Bank Name', mono: false },
                    { key: 'account_number', ph: 'Account Number', mono: true },
                    { key: 'account_name', ph: 'Account Name', mono: false }
                ];
                fields.forEach(function (f) {
                    var inp = document.createElement('input');
                    inp.type = 'text';
                    inp.name = 'kovapoint_manual_banks[' + nextBankIdx + '][' + f.key + ']';
                    inp.placeholder = f.ph;
                    inp.className = 'regular-text';
                    inp.style.width = '100%';
                    if (f.mono) inp.style.fontFamily = 'monospace';
                    row.appendChild(inp);
                });
                var rmBtn = document.createElement('button');
                rmBtn.type = 'button';
                rmBtn.className = 'button kp-remove-bank-row';
                rmBtn.style.color = '#b91c1c';
                rmBtn.textContent = '×';
                row.appendChild(rmBtn);
                bankWrap.appendChild(row);
                nextBankIdx++;
            });
            bankWrap.addEventListener('click', function (e) {
                if (e.target && e.target.classList.contains('kp-remove-bank-row')) {
                    var row = e.target.closest('.kp-bank-row');
                    if (!row) return;
                    if (bankWrap.querySelectorAll('.kp-bank-row').length > 1) {
                        row.remove();
                    } else {
                        row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                    }
                }
            });
        }

        // 7. Analytics Chart Tooltip
        var analyticsTip = document.getElementById('kp-analytics-tip');
        if (analyticsTip) {
            document.querySelectorAll('#kp-analytics-svg .kp-chart-col').forEach(function (col) {
                col.addEventListener('mouseenter', function () {
                    analyticsTip.textContent = '';
                    var bDate = document.createElement('strong');
                    bDate.textContent = col.getAttribute('data-date') || '';
                    analyticsTip.appendChild(bDate);
                    analyticsTip.appendChild(document.createTextNode(' (' + (col.getAttribute('data-orders') || '0') + ' orders)'));
                    analyticsTip.appendChild(document.createElement('br'));

                    var items = [
                        { label: 'Sales: ', attr: 'data-sales', color: '#86efac', sep: ' • ' },
                        { label: 'Profit: ', attr: 'data-profit', color: '#fde68a', sep: ' • ' },
                        { label: 'Deposits: ', attr: 'data-deposits', color: '#93c5fd', sep: '' }
                    ];
                    items.forEach(function (it) {
                        analyticsTip.appendChild(document.createTextNode(it.label));
                        var st = document.createElement('strong');
                        st.style.color = it.color;
                        st.textContent = col.getAttribute(it.attr) || '';
                        analyticsTip.appendChild(st);
                        if (it.sep) analyticsTip.appendChild(document.createTextNode(it.sep));
                    });
                    analyticsTip.style.display = 'block';
                });
                col.addEventListener('mouseleave', function () {
                    analyticsTip.style.display = 'none';
                });
            });
        }

        // 8. Customers Edit Modal
        var custModal = document.getElementById('kp-cust-modal');
        if (custModal) {
            var custClose = document.getElementById('kp-cust-modal-close');
            var custCancel = document.getElementById('kp-cust-modal-cancel');
            document.querySelectorAll('.kp-cust-edit-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var u = {};
                    try { u = JSON.parse(btn.getAttribute('data-user') || '{}'); } catch (e) {}
                    var t = document.getElementById('kp-cust-modal-title');
                    var idEl = document.getElementById('kp-edit-uid');
                    var nEl = document.getElementById('kp-edit-name');
                    var emEl = document.getElementById('kp-edit-email');
                    var phEl = document.getElementById('kp-edit-phone');
                    var balEl = document.getElementById('kp-edit-cur-bal');
                    var tierEl = document.getElementById('kp-edit-tier');
                    var wmEl = document.getElementById('kp-edit-wmode');
                    var waEl = document.getElementById('kp-edit-wamt');
                    if (t) t.textContent = 'Manage @' + (u.login || '');
                    if (idEl) idEl.value = u.id || '';
                    if (nEl) nEl.value = u.display_name || '';
                    if (emEl) emEl.value = u.email || '';
                    if (phEl) phEl.value = u.phone || '';
                    if (balEl) balEl.textContent = 'Current: ₦' + (u.balance || '0.00');
                    if (tierEl) tierEl.value = u.tier || '';
                    if (wmEl) wmEl.value = 'none';
                    if (waEl) waEl.value = '';
                    custModal.style.display = 'flex';
                });
            });
            var hideCustModal = function () { custModal.style.display = 'none'; };
            if (custClose) custClose.addEventListener('click', hideCustModal);
            if (custCancel) custCancel.addEventListener('click', hideCustModal);
            custModal.addEventListener('click', function (ev) { if (ev.target === custModal) hideCustModal(); });
        }

        // 9. Broadcasts Edit Modal
        var bcModal = document.getElementById('kp-bc-edit-modal');
        if (bcModal) {
            var bcClose = document.getElementById('kp-bc-edit-close');
            var bcCancel = document.getElementById('kp-bc-edit-cancel');
            document.querySelectorAll('.kp-bc-edit-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var bc = {};
                    try { bc = JSON.parse(btn.getAttribute('data-bc') || '{}'); } catch (e) {}
                    var fields = {
                        'kp-bc-edit-id': bc.id || '',
                        'kp-bc-edit-title': bc.title || '',
                        'kp-bc-edit-type': bc.display_type || 'banner',
                        'kp-bc-edit-style': bc.style || 'info',
                        'kp-bc-edit-audience': bc.audience || 'all',
                        'kp-bc-edit-msg': bc.message || '',
                        'kp-bc-edit-ctalbl': bc.cta_label || '',
                        'kp-bc-edit-ctaurl': bc.cta_url || ''
                    };
                    Object.keys(fields).forEach(function (id) {
                        var el = document.getElementById(id);
                        if (el) el.value = fields[id];
                    });
                    bcModal.style.display = 'flex';
                });
            });
            var hideBcModal = function () { bcModal.style.display = 'none'; };
            if (bcClose) bcClose.addEventListener('click', hideBcModal);
            if (bcCancel) bcCancel.addEventListener('click', hideBcModal);
            bcModal.addEventListener('click', function (ev) { if (ev.target === bcModal) hideBcModal(); });
        }

        // 10. Homepage CMS Repeaters (<template>)
        var cmsRowsExist = document.querySelector('.kp-add-row, .kp-remove-row');
        if (cmsRowsExist) {
            var cmsNextIdx = 100;
            document.addEventListener('click', function (e) {
                var addBtn = e.target.closest('.kp-add-row');
                if (addBtn) {
                    var container = document.getElementById(addBtn.getAttribute('data-target') || '');
                    var tpl = document.getElementById(addBtn.getAttribute('data-template') || '');
                    var maxRows = parseInt(addBtn.getAttribute('data-max') || '8', 10);
                    if (!container || !tpl) return;
                    if (container.querySelectorAll('.kp-repeater-row').length >= maxRows) return;
                    var html = tpl.innerHTML.replace(/__IDX__/g, String(cmsNextIdx++));
                    container.insertAdjacentHTML('beforeend', html);
                    return;
                }
                var remBtn = e.target.closest('.kp-remove-row');
                if (remBtn) {
                    var row = remBtn.closest('.kp-repeater-row');
                    if (row) row.remove();
                }
            });
        }

        // 11. Knowledgebase Filter & Player Modal
        var kbSearch = document.getElementById('kp-kb-search');
        var kbModal = document.getElementById('kp-kb-modal');
        if (kbSearch || kbModal) {
            var kbCatBtns = document.querySelectorAll('.kp-kb-cat-btn');
            var kbCards = document.querySelectorAll('.kp-kb-card');
            var kbActiveCat = 'all';

            function applyKbFilter() {
                var q = (kbSearch ? kbSearch.value : '').trim().toLowerCase();
                kbCards.forEach(function (c) {
                    var matchCat = (kbActiveCat === 'all') || (c.getAttribute('data-cat') === kbActiveCat);
                    var matchTxt = (!q) || ((c.getAttribute('data-search') || '').indexOf(q) !== -1);
                    c.style.display = (matchCat && matchTxt) ? 'flex' : 'none';
                });
            }

            if (kbSearch) kbSearch.addEventListener('input', applyKbFilter);
            kbCatBtns.forEach(function (b) {
                b.addEventListener('click', function () {
                    kbActiveCat = b.getAttribute('data-cat') || 'all';
                    kbCatBtns.forEach(function (x) { x.classList.remove('button-primary'); });
                    b.classList.add('button-primary');
                    applyKbFilter();
                });
            });

            var kbWrap = document.getElementById('kp-kb-player-wrap');
            var kbTitle = document.getElementById('kp-kb-modal-title');
            var kbDesc = document.getElementById('kp-kb-modal-desc');
            var kbClose = document.getElementById('kp-kb-modal-close');

            function closeKbModal() {
                if (!kbModal) return;
                kbModal.style.display = 'none';
                if (kbWrap) kbWrap.textContent = '';
            }

            document.querySelectorAll('.kp-kb-play-trigger').forEach(function (el) {
                el.addEventListener('click', function () {
                    var type = el.getAttribute('data-type') || 'youtube';
                    var src = el.getAttribute('data-src') || '';
                    if (!src || !kbModal || !kbWrap) return;
                    if (kbTitle) kbTitle.textContent = el.getAttribute('data-title') || '';
                    if (kbDesc) kbDesc.textContent = el.getAttribute('data-desc') || '';
                    kbWrap.textContent = '';
                    if (type === 'youtube') {
                        var iframe = document.createElement('iframe');
                        iframe.src = src + (src.indexOf('?') === -1 ? '?autoplay=1' : '&autoplay=1');
                        iframe.style.cssText = 'width:100%;height:100%;border:0;';
                        iframe.allowFullscreen = true;
                        kbWrap.appendChild(iframe);
                    } else {
                        var video = document.createElement('video');
                        video.src = src;
                        video.controls = true;
                        video.autoplay = true;
                        video.style.cssText = 'width:100%;height:100%;';
                        kbWrap.appendChild(video);
                    }
                    kbModal.style.display = 'flex';
                });
            });

            if (kbClose) kbClose.addEventListener('click', closeKbModal);
            if (kbModal) {
                kbModal.addEventListener('click', function (ev) {
                    if (ev.target === kbModal) closeKbModal();
                });
            }
        }

        // 12. Onboarding Setup Wizard Step 2
        var wizWrap = document.getElementById('kp-wiz-step2-wrap');
        if (wizWrap) {
            var wizAjaxUrl = wizWrap.getAttribute('data-ajax-url') || window.ajaxurl;
            var wizNonce = wizWrap.getAttribute('data-nonce') || '';
            var wizNoticeBox = document.getElementById('kp-wiz-step2-notice');
            var elCard = document.getElementById('kp-elementor-card');
            var elActionArea = document.getElementById('kp-elementor-action-area');
            var elBtn = document.getElementById('kp-wiz-install-elementor');
            var wcActionArea = document.getElementById('kp-wc-action-area');
            var wcBtn = document.getElementById('kp-wiz-install-wc');
            var importBtn = document.getElementById('kp-wiz-import-templates');
            var importHint = document.getElementById('kp-import-hint');
            var pagesFeedback = document.getElementById('kp-wiz-pages-feedback');

            function showWizPagesFeedback(msg, isError) {
                if (!pagesFeedback) return;
                pagesFeedback.style.display = 'block';
                pagesFeedback.style.background = isError ? '#fef2f2' : '#ecfdf5';
                pagesFeedback.style.border = '1px solid ' + (isError ? '#fecaca' : '#a7f3d0');
                pagesFeedback.style.color = isError ? '#991b1b' : '#065f46';
                pagesFeedback.textContent = (isError ? '⚠ ' : '✓ ') + msg;
            }

            function showWizNotice(msg, isError) {
                if (!wizNoticeBox) return;
                wizNoticeBox.className = 'notice ' + (isError ? 'notice-error' : 'notice-success');
                wizNoticeBox.textContent = '';
                var p = document.createElement('p');
                p.style.cssText = 'margin:0;font-weight:600;';
                p.textContent = msg;
                wizNoticeBox.appendChild(p);
                wizNoticeBox.style.display = 'block';
            }

            function setWizProgress(prefix, pct, text) {
                var wrap = document.getElementById(prefix + '-progress');
                var bar = document.getElementById(prefix + '-progress-bar');
                var pctEl = document.getElementById(prefix + '-progress-pct');
                var txtEl = document.getElementById(prefix + '-progress-text');
                if (wrap) wrap.style.display = 'block';
                if (bar) bar.style.width = Math.min(100, Math.max(0, pct)) + '%';
                if (pctEl) pctEl.textContent = pct + '%';
                if (txtEl) txtEl.textContent = text;
            }

            function runWizStage(pluginKey, stage, progressPrefix, btnEl, origText, onSuccess) {
                var fd = new FormData();
                fd.append('action', 'kovapoint_wizard_install_plugin');
                fd.append('plugin', pluginKey);
                fd.append('stage', stage);
                fd.append('nonce', wizNonce);

                fetch(wizAjaxUrl, { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (r) {
                        if (!r.success || !r.data) {
                            btnEl.disabled = false;
                            btnEl.textContent = origText;
                            setWizProgress(progressPrefix, 0, 'Failed: ' + (r.data ? r.data.message : 'Installation error'));
                            showWizNotice(r.data ? r.data.message : 'Installation failed.', true);
                            return;
                        }
                        var pct = typeof r.data.percent === 'number' ? r.data.percent : 50;
                        setWizProgress(progressPrefix, pct, r.data.message || 'Processing...');
                        if (r.data.next_stage && !r.data.done) {
                            runWizStage(pluginKey, r.data.next_stage, progressPrefix, btnEl, origText, onSuccess);
                        } else {
                            showWizNotice(r.data.message || 'Installed & activated.', false);
                            onSuccess();
                        }
                    })
                    .catch(function () {
                        btnEl.disabled = false;
                        btnEl.textContent = origText;
                        setWizProgress(progressPrefix, 0, 'Connection interrupted.');
                        showWizNotice('Connection error while installing plugin.', true);
                    });
            }

            function installWizPlugin(pluginKey, progressPrefix, btnEl, onSuccess) {
                var origText = btnEl.textContent;
                btnEl.disabled = true;
                btnEl.textContent = 'Working...';
                setWizProgress(progressPrefix, 8, 'Contacting WordPress.org Plugin Directory...');
                runWizStage(pluginKey, 'lookup', progressPrefix, btnEl, origText, onSuccess);
            }

            if (elBtn) {
                elBtn.addEventListener('click', function () {
                    installWizPlugin('elementor', 'kp-elementor', elBtn, function () {
                        if (elCard) {
                            elCard.style.borderColor = '#bbf7d0';
                            elCard.style.background = '#f0fdf4';
                        }
                        if (elActionArea) {
                            elActionArea.textContent = '';
                            var sp = document.createElement('span');
                            sp.style.cssText = 'color:#0f7640;font-weight:700;font-size:13px;';
                            sp.textContent = '✓ Installed & Active';
                            elActionArea.appendChild(sp);
                        }
                        if (importBtn) importBtn.disabled = false;
                        if (importHint) importHint.textContent = 'Elementor is active! Select pages and click Import Templates.';
                    });
                });
            }

            if (wcBtn) {
                wcBtn.addEventListener('click', function () {
                    installWizPlugin('woocommerce', 'kp-wc', wcBtn, function () {
                        if (wcActionArea) {
                            wcActionArea.textContent = '';
                            var sp = document.createElement('span');
                            sp.style.cssText = 'color:#0f7640;font-weight:700;font-size:13px;';
                            sp.textContent = '✓ WooCommerce Active';
                            wcActionArea.appendChild(sp);
                        }
                    });
                });
            }

            if (importBtn) {
                importBtn.addEventListener('click', function () {
                    var selected = Array.from(document.querySelectorAll('.kp-wiz-page-cb:checked')).map(function (c) { return c.value; });
                    if (selected.length === 0) {
                        var errMsg = 'Please select at least one storefront page to publish.';
                        showWizNotice(errMsg, true);
                        showWizPagesFeedback(errMsg, true);
                        return;
                    }
                    var origText = importBtn.textContent;
                    importBtn.disabled = true;
                    importBtn.textContent = 'Publishing Storefront Pages...';
                    if (pagesFeedback) pagesFeedback.style.display = 'none';

                    var setHomeCb = document.getElementById('kp-wiz-set-home-front');
                    var fd = new FormData();
                    fd.append('action', 'kovapoint_wizard_import_templates');
                    fd.append('nonce', wizNonce);
                    fd.append('set_home_front', (setHomeCb && setHomeCb.checked) ? '1' : '0');
                    selected.forEach(function (slug) { fd.append('pages[]', slug); });

                    fetch(wizAjaxUrl, { method: 'POST', body: fd })
                        .then(function (res) {
                            return res.text().then(function (txt) {
                                try {
                                    return JSON.parse(txt);
                                } catch (e) {
                                    throw new Error('Unexpected server response while publishing pages.');
                                }
                            });
                        })
                        .then(function (r) {
                            importBtn.disabled = false;
                            importBtn.textContent = origText;
                            if (r.success && r.data) {
                                var msg = r.data.message || 'Storefront pages imported.';
                                showWizNotice(msg, false);
                                showWizPagesFeedback(msg, false);
                                (r.data.pages || []).forEach(function (p) {
                                    var slot = document.querySelector('.kp-wiz-page-link[data-slug="' + p.slug + '"]');
                                    if (slot && p.url) {
                                        slot.textContent = '';
                                        var a = document.createElement('a');
                                        a.href = p.url;
                                        a.target = '_blank';
                                        a.rel = 'noopener noreferrer';
                                        a.style.cssText = 'color:#0f7640;font-weight:600;';
                                        a.textContent = p.already
                                            ? '✓ Already Published — View Page ↗'
                                            : '✓ Imported & Published — View Page ↗';
                                        slot.appendChild(a);
                                    }
                                });
                            } else {
                                var errMsg2 = (r.data && r.data.message) ? r.data.message : 'Could not publish storefront pages.';
                                showWizNotice(errMsg2, true);
                                showWizPagesFeedback(errMsg2, true);
                            }
                        })
                        .catch(function (err) {
                            importBtn.disabled = false;
                            importBtn.textContent = origText;
                            var errMsg3 = (err && err.message) ? err.message : 'Connection error while publishing storefront pages.';
                            showWizNotice(errMsg3, true);
                            showWizPagesFeedback(errMsg3, true);
                        });
                });
            }
        }

        // 13. Shortcodes Reference Copy Button
        document.querySelectorAll('.kp-copy-sc').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var val = btn.getAttribute('data-sc') || '';
                if (navigator.clipboard && val) {
                    navigator.clipboard.writeText(val);
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = 'Copy'; }, 1400);
                }
            });
        });

        // 14. Transactions JSON Inspector Modal
        var jsonModal = document.getElementById('kp-json-modal');
        if (jsonModal) {
            var jsonTitle = document.getElementById('kp-json-title');
            var jsonPre = document.getElementById('kp-json-pre');
            var jsonClose = document.getElementById('kp-json-close');
            document.querySelectorAll('.kp-inspect-json-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!jsonPre) return;
                    if (jsonTitle) jsonTitle.textContent = 'API & Metadata Payload: ' + (btn.getAttribute('data-ref') || '');
                    jsonPre.textContent = btn.getAttribute('data-json') || '{}';
                    jsonModal.style.display = 'flex';
                });
            });
            if (jsonClose) jsonClose.addEventListener('click', function () { jsonModal.style.display = 'none'; });
            jsonModal.addEventListener('click', function (ev) { if (ev.target === jsonModal) jsonModal.style.display = 'none'; });
        }

        // 15. Pricebook Admin Matrix
        var pbForm = document.getElementById('kp-pricebook-form');
        if (pbForm) {
            var pbCfg = {};
            try { pbCfg = JSON.parse(pbForm.getAttribute('data-pb-config') || '{}'); } catch (e) {}

            var currentService = 'all';
            var currentCompany = 'all';
            var currentCategory = 'all';
            var currentQuery = '';

            var allRows = document.querySelectorAll('.kp-plan-row');
            var scopeCountBadge = document.getElementById('kp-scope-count-badge');
            var scopeBreadcrumb = document.getElementById('kp-scope-breadcrumb');
            var serviceTabs = document.querySelectorAll('.kp-service-tab');
            var quickPills = document.querySelectorAll('.kp-quick-pill');
            var companySelect = document.getElementById('kp-filter-company');
            var categorySelect = document.getElementById('kp-filter-category');
            var searchInput = document.getElementById('kp-pricebook-search');

            function updateDynamicDropdowns(service) {
                var optTelecom = document.getElementById('kp-optgroup-telecom');
                var optCable = document.getElementById('kp-optgroup-cable');
                var optElectric = document.getElementById('kp-optgroup-electric');
                var optExams = document.getElementById('kp-optgroup-exams');

                if (optTelecom) optTelecom.style.display = (service === 'all' || service === 'data' || service === 'airtime') ? '' : 'none';
                if (optCable) optCable.style.display = (service === 'all' || service === 'cable_tv') ? '' : 'none';
                if (optElectric) optElectric.style.display = (service === 'all' || service === 'electricity') ? '' : 'none';
                if (optExams) optExams.style.display = (service === 'all' || service === 'exam_pins') ? '' : 'none';

                if (companySelect && companySelect.value !== 'all') {
                    var selectedOpt = companySelect.options[companySelect.selectedIndex];
                    if (selectedOpt && selectedOpt.parentElement && selectedOpt.parentElement.tagName === 'OPTGROUP' && selectedOpt.parentElement.style.display === 'none') {
                        companySelect.value = 'all';
                        currentCompany = 'all';
                    }
                }

                if (categorySelect) {
                    categorySelect.querySelectorAll('option').forEach(function (opt) {
                        var val = opt.value;
                        if (val === 'all') {
                            opt.style.display = '';
                            return;
                        }
                        if (service === 'data') {
                            opt.style.display = (val === 'sme' || val === 'corporate' || val === 'direct') ? '' : 'none';
                        } else if (service === 'electricity') {
                            opt.style.display = (val === 'prepaid' || val === 'postpaid') ? '' : 'none';
                        } else if (service === 'cable_tv') {
                            opt.style.display = (val === 'monthly') ? '' : 'none';
                        } else if (service === 'airtime' || service === 'exam_pins') {
                            opt.style.display = 'none';
                        } else {
                            opt.style.display = '';
                        }
                    });

                    if (categorySelect.value !== 'all') {
                        var selCat = categorySelect.options[categorySelect.selectedIndex];
                        if (selCat && selCat.style.display === 'none') {
                            categorySelect.value = 'all';
                            currentCategory = 'all';
                        }
                    }
                }
            }

            function filterPbRows() {
                var visibleCount = 0;
                var totalCount = allRows.length;

                allRows.forEach(function (row) {
                    var rService = row.getAttribute('data-service') || '';
                    var rCompany = row.getAttribute('data-company') || '';
                    var rCategory = row.getAttribute('data-category') || '';
                    var rScope = row.getAttribute('data-scope') || '';
                    var rName = row.getAttribute('data-name') || '';

                    var matchService = (currentService === 'all' || rService === currentService);
                    var matchCompany = (currentCompany === 'all' || rCompany === currentCompany);
                    var matchCategory = (currentCategory === 'all' || rCategory === currentCategory);
                    var matchQuery = (!currentQuery || rName.indexOf(currentQuery) !== -1 || rScope.toLowerCase().indexOf(currentQuery) !== -1);

                    if (matchService && matchCompany && matchCategory && matchQuery) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                if (scopeCountBadge) {
                    scopeCountBadge.innerText = 'Showing ' + visibleCount + ' of ' + totalCount + ' items';
                }
                if (scopeBreadcrumb) {
                    scopeBreadcrumb.innerText = currentService.toUpperCase().replace('_', ' ') + ' › ' + currentCompany.toUpperCase() + ' › ' + currentCategory.toUpperCase();
                }
            }

            quickPills.forEach(function (pill) {
                pill.addEventListener('click', function () {
                    quickPills.forEach(function (p) { p.classList.remove('active'); });
                    pill.classList.add('active');
                    currentService = pill.getAttribute('data-service') || 'all';
                    currentCompany = pill.getAttribute('data-company') || 'all';
                    currentCategory = pill.getAttribute('data-cat') || 'all';

                    serviceTabs.forEach(function (tab) {
                        tab.classList.toggle('active', tab.getAttribute('data-service') === currentService);
                    });

                    updateDynamicDropdowns(currentService);
                    if (companySelect) companySelect.value = currentCompany;
                    if (categorySelect) categorySelect.value = currentCategory;
                    filterPbRows();
                });
            });

            serviceTabs.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    serviceTabs.forEach(function (t) { t.classList.remove('active'); });
                    tab.classList.add('active');
                    currentService = tab.getAttribute('data-service') || 'all';
                    currentCompany = 'all';
                    currentCategory = 'all';
                    updateDynamicDropdowns(currentService);
                    if (companySelect) companySelect.value = 'all';
                    if (categorySelect) categorySelect.value = 'all';
                    quickPills.forEach(function (p) { p.classList.remove('active'); });
                    filterPbRows();
                });
            });

            if (companySelect) {
                companySelect.addEventListener('change', function () {
                    currentCompany = this.value;
                    quickPills.forEach(function (p) { p.classList.remove('active'); });
                    filterPbRows();
                });
            }

            if (categorySelect) {
                categorySelect.addEventListener('change', function () {
                    currentCategory = this.value;
                    quickPills.forEach(function (p) { p.classList.remove('active'); });
                    filterPbRows();
                });
            }

            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    currentQuery = this.value.toLowerCase().trim();
                    filterPbRows();
                });
            }

            var resetBtn = document.getElementById('kp-reset-filters-btn');
            if (resetBtn) {
                resetBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    currentService = 'all';
                    currentCompany = 'all';
                    currentCategory = 'all';
                    currentQuery = '';
                    serviceTabs.forEach(function (t) { t.classList.remove('active'); });
                    var allTab = document.querySelector('.kp-service-tab[data-service="all"]');
                    if (allTab) allTab.classList.add('active');
                    quickPills.forEach(function (p) { p.classList.remove('active'); });
                    var allPill = document.querySelector('.kp-quick-pill[data-service="all"]');
                    if (allPill) allPill.classList.add('active');
                    updateDynamicDropdowns('all');
                    if (companySelect) companySelect.value = 'all';
                    if (categorySelect) categorySelect.value = 'all';
                    if (searchInput) searchInput.value = '';
                    filterPbRows();
                });
            }

            var globalType = pbCfg.globalType || 'fixed';
            var globalVal = Number(pbCfg.globalVal || 0);
            var antiLossBuffer = Number(pbCfg.antiLossBuffer || 0);
            var selectedPkg = pbCfg.selectedPkg || 'standard';
            var pkgDefType = pbCfg.pkgDefType || 'global';
            var pkgDefVal = Number(pbCfg.pkgDefVal || 0);

            function updateRowProfit(row, retailVal) {
                var ws = parseFloat(row.getAttribute('data-wholesale') || '0') || 0;
                var svc = row.getAttribute('data-service') || '';
                var floor = (svc === 'airtime' || svc === 'electricity') ? 0 : (ws + antiLossBuffer);
                var effective = Math.max(retailVal, floor);
                var profit = effective - ws;
                var pct = ws > 0 ? ((profit / ws) * 100).toFixed(1) : '0';
                var pVal = row.querySelector('.kp-row-profit-val');
                var pPct = row.querySelector('.kp-row-profit-pct');
                if (pVal) {
                    pVal.textContent = (profit >= 0 ? '+₦' : '-₦') + Math.abs(profit).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    pVal.style.color = profit >= 0 ? '#0f7640' : '#dc2626';
                }
                if (pPct) pPct.textContent = '(' + pct + '%)';
            }

            allRows.forEach(function (row) {
                var sel = row.querySelector('.kp-row-type');
                var valInput = row.querySelector('.kp-row-val');
                var retailInput = row.querySelector('.kp-row-retail');
                var ws = parseFloat(row.getAttribute('data-wholesale') || '0') || 0;
                var stdRet = parseFloat(row.getAttribute('data-std-retail') || String(ws)) || ws;

                function syncFromStrategy() {
                    if (!sel || !valInput || !retailInput) return;
                    var t = sel.value;
                    valInput.style.display = (t === 'global' || t === 'inherit') ? 'none' : 'inline-block';
                    var v = parseFloat(valInput.value || '0') || 0;
                    var raw = ws;
                    if (t === 'manual') {
                        raw = v;
                    } else if (t === 'fixed') {
                        raw = ws + v;
                    } else if (t === 'percent') {
                        raw = ws * (1 + v / 100);
                    } else if (t === 'discount_percent') {
                        raw = stdRet * Math.max(0, 1 - v / 100);
                    } else if (t === 'inherit' && selectedPkg !== 'standard') {
                        if (pkgDefType === 'fixed') raw = ws + pkgDefVal;
                        else if (pkgDefType === 'percent') raw = ws * (1 + pkgDefVal / 100);
                        else raw = stdRet * Math.max(0.5, 1 - pkgDefVal / 100);
                    } else {
                        raw = globalType === 'percent' ? (ws * (1 + globalVal / 100)) : (ws + globalVal);
                    }
                    retailInput.value = raw.toFixed(2);
                    updateRowProfit(row, raw);
                }

                if (sel) {
                    sel.addEventListener('change', function () {
                        if (this.value === 'manual' && retailInput && valInput) {
                            valInput.value = retailInput.value;
                        }
                        syncFromStrategy();
                    });
                }
                if (valInput) {
                    valInput.addEventListener('input', syncFromStrategy);
                }
                if (retailInput) {
                    retailInput.addEventListener('input', function () {
                        var typed = parseFloat(this.value || '0');
                        if (isNaN(typed) || typed < 0) typed = 0;
                        if (sel) sel.value = 'manual';
                        if (valInput) {
                            valInput.style.display = 'inline-block';
                            valInput.value = typed;
                        }
                        updateRowProfit(row, typed);
                    });
                }
            });

            var pbJson = document.getElementById('kp-price-rules-json');
            if (pbJson) {
                pbForm.addEventListener('submit', function () {
                    var payload = {};
                    document.querySelectorAll('.kp-plan-row').forEach(function (row) {
                        var key = row.getAttribute('data-key');
                        if (!key) return;
                        var chk = row.querySelector('input[type="checkbox"]');
                        var sel = row.querySelector('.kp-row-type');
                        var valInput = row.querySelector('.kp-row-val');
                        var retailInput = row.querySelector('.kp-row-retail');
                        var rType = sel ? sel.value : 'global';
                        var rVal = valInput ? (parseFloat(valInput.value || '0') || 0) : 0;
                        if (rType === 'manual' && retailInput) {
                            rVal = parseFloat(retailInput.value || '0') || 0;
                        }
                        payload[key] = {
                            type: rType,
                            value: rVal,
                            active: (chk && chk.checked) ? 1 : 0
                        };
                        [chk, sel, valInput].forEach(function (el) {
                            if (el) el.removeAttribute('name');
                        });
                    });
                    pbJson.value = JSON.stringify(payload);
                });
            }

            var copyPbBtn = document.getElementById('kp-btn-whatsapp-copy');
            if (copyPbBtn) {
                copyPbBtn.addEventListener('click', function () {
                    var text = '🔥 *KOVAPOINT VTU - LATEST SERVICE RATES* 🔥\n\n';
                    var currentScope = '';
                    document.querySelectorAll('.kp-plan-row').forEach(function (row) {
                        var chk = row.querySelector('input[type="checkbox"]');
                        if (row.style.display !== 'none' && chk && chk.checked) {
                            var scope = row.getAttribute('data-scope') || '';
                            if (scope !== currentScope) {
                                currentScope = scope;
                                text += '\n👉 *' + scope + '*\n';
                            }
                            var nameCell = row.querySelector('td:nth-child(2) div:first-child');
                            var name = nameCell ? nameCell.innerText : '';
                            var retailInp = row.querySelector('.kp-row-retail');
                            var price = retailInp ? ('₦' + Number(retailInp.value || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : '';
                            text += '• ' + name + ' = *' + price + '*\n';
                        }
                    });
                    text += '\n⚡ Instant automated delivery. Pay with Wallet.\n👉 Order here: ' + window.location.origin;

                    navigator.clipboard.writeText(text).then(function () {
                        window.alert('WhatsApp Price List formatted for current scope and copied to clipboard successfully!');
                    }).catch(function () {
                        window.prompt('Copy your WhatsApp Price List:', text);
                    });
                });
            }

            updateDynamicDropdowns(currentService);
            filterPbRows();
        }
    });
})();
