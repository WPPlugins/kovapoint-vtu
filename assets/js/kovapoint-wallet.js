/**
 * KovaPoint Customer Wallet, Funding, Security PIN & Transaction History Controller
 */
(function () {
  'use strict';

  function escPrint(val) {
    return String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /**
   * Shared POS Thermal (80mm) & A4 PDF Receipt Printer used by both Live Terminal & History Modal.
   */
  window.KovapointPrintReceipt = function (data, mode) {
    if (!data) return;
    const isThermal = mode === 'thermal';
    const win = window.open('', '_blank', isThermal ? 'width=360,height=650' : 'width=840,height=780');
    if (!win) { window.print(); return; }
    const cards = Array.isArray(data.card_pins) && data.card_pins.length
      ? data.card_pins.map(c => `
          <div style="border:1px dashed #334155;padding:10px;border-radius:6px;margin-bottom:8px;page-break-inside:avoid;">
            <div style="font-weight:800;font-size:12px;">${escPrint(c.business_name || data.recipient || '')}</div>
            <div style="font-size:11px;color:#0f7640;font-weight:700;">${escPrint(c.network || '')} ${escPrint(c.face_value || c.plan || '')}</div>
            <div style="font-family:monospace;font-size:14px;font-weight:800;margin:4px 0;">PIN: ${escPrint(c.pin)}</div>
            <div style="font-size:10px;color:#475569;">S/N: ${escPrint(c.serial || '')} | Load: ${escPrint(c.load_code || '*311*PIN#')}</div>
          </div>
        `).join('')
      : '';
    const widthCss = isThermal ? 'max-width:76mm;font-size:11px;' : 'max-width:760px;font-size:13px;';
    const gridCss = (!isThermal && cards) ? 'display:grid;grid-template-columns:repeat(2,1fr);gap:10px;' : '';
    win.document.write(`<!doctype html><html><head><title>Receipt ${escPrint(data.reference || '')}</title><style>@page{size:${isThermal ? '80mm auto' : 'A4'};margin:${isThermal ? '4mm' : '12mm'};}body{font-family:system-ui,Arial,sans-serif;margin:0 auto;padding:12px;${widthCss}color:#0f172a;}</style></head><body>`);
    win.document.write(`<div style="text-align:center;border-bottom:1px dashed #94a3b8;padding-bottom:8px;margin-bottom:10px;"><h2 style="margin:0;font-size:${isThermal ? '15px' : '20px'};">${escPrint(data.service_name || data.description || 'Transaction Receipt')}</h2><div style="font-size:11px;color:#475569;">Ref: ${escPrint(data.reference || '')} &bull; ${escPrint(data.date || '')}</div></div>`);
    win.document.write(`<div style="margin-bottom:10px;line-height:1.6;">${data.recipient ? `<div>Recipient: <strong>${escPrint(data.recipient)}</strong></div>` : ''}<div>Amount: <strong>₦${escPrint(data.amount_charged || '0.00')}</strong></div>${data.token ? `<div>Token: <strong style="font-family:monospace;">${escPrint(data.token)}</strong>${data.units ? ` (${escPrint(data.units)})` : ''}</div>` : ''}</div>`);
    if (cards) {
      win.document.write(`<div style="${gridCss}">${cards}</div>`);
    } else if (Array.isArray(data.pins) && data.pins.length) {
      win.document.write(`<div style="border:1px solid #cbd5e1;padding:10px;border-radius:6px;font-family:monospace;">${data.pins.map(p => escPrint(p)).join('<br>')}</div>`);
    }
    win.document.write('<script>window.onload=function(){window.print();};</script></body></html>');
    win.document.close();
  };

  document.addEventListener('DOMContentLoaded', function () {
    const cfg = window.kovapoint_wallet_config || window.kovapoint_config || {};
    if (!cfg.ajax_url || !cfg.nonce) return;

    function escapeHtml(val) {
      return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function showBanner(el, msg, ok) {
      if (!el) return;
      el.textContent = msg;
      el.className = 'kp-notice ' + (ok ? 'kp-notice-success' : 'kp-notice-error');
      el.style.display = 'block';
    }

    // =====================================================
    // 1. [kovapoint_wallet] Controller
    // =====================================================
    const walletWrap = document.querySelector('.kp-wallet-portal');
    if (walletWrap) {
      const tabBtns = walletWrap.querySelectorAll('.kp-wallet-tab-btn');
      const tabPanels = walletWrap.querySelectorAll('.kp-wallet-panel');
      tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
          const target = this.dataset.tab;
          tabBtns.forEach(b => b.classList.remove('active'));
          this.classList.add('active');
          tabPanels.forEach(p => {
            p.style.display = (p.dataset.panel === target) ? 'block' : 'none';
          });
        });
      });

      // 1-Click Account Number Copy
      walletWrap.addEventListener('click', function (e) {
        const copyBtn = e.target.closest('.kp-copy-acct-btn');
        if (!copyBtn) return;
        const val = copyBtn.getAttribute('data-copy') || '';
        if (navigator.clipboard && val) {
          navigator.clipboard.writeText(val).then(() => {
            const orig = copyBtn.textContent;
            copyBtn.textContent = 'Copied!';
            setTimeout(() => { copyBtn.textContent = orig; }, 2000);
          });
        }
      });

      const fundMsg = walletWrap.querySelector('#kp-fund-notice');

      // Direct Online Card / Bank Checkout (Paystack, Flutterwave, Monnify)
      const onlinePresets = walletWrap.querySelectorAll('.kp-online-preset');
      const onlineAmtInput = walletWrap.querySelector('#kp-online-topup-amount');
      const onlineGwSelect = walletWrap.querySelector('#kp-online-gateway');
      const onlineBtn = walletWrap.querySelector('#kp-online-topup-btn');

      onlinePresets.forEach(b => {
        b.addEventListener('click', function () {
          onlinePresets.forEach(x => x.classList.remove('active'));
          this.classList.add('active');
          if (onlineAmtInput) onlineAmtInput.value = this.dataset.amount;
        });
      });

      if (onlineBtn && onlineAmtInput && onlineGwSelect) {
        onlineBtn.addEventListener('click', function () {
          const amt = parseFloat(onlineAmtInput.value) || 0;
          const gw = onlineGwSelect.value;
          if (amt < 100) {
            showBanner(fundMsg, 'Minimum online wallet deposit is ₦100.', false);
            return;
          }
          onlineBtn.disabled = true;
          onlineBtn.textContent = 'Connecting Gateway...';

          const fd = new FormData();
          fd.append('action', 'kovapoint_init_online_funding');
          fd.append('gateway', gw);
          fd.append('amount', amt);
          fd.append('return_url', window.location.href.split('?')[0]);
          fd.append('nonce', cfg.nonce);

          fetch(cfg.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              if (r.success && r.data && r.data.checkout_url) {
                window.location.href = r.data.checkout_url;
              } else {
                onlineBtn.disabled = false;
                onlineBtn.textContent = 'Proceed to Checkout →';
                showBanner(fundMsg, r.data ? r.data.message : 'Unable to start online checkout.', false);
              }
            })
            .catch(() => {
              onlineBtn.disabled = false;
              onlineBtn.textContent = 'Proceed to Checkout →';
              showBanner(fundMsg, 'Network error. Please try again.', false);
            });
        });
      }

      // Dedicated Virtual Account (Pro/Enterprise) Generator
      function formatWpBankDisplay(bankName, bankCode, providerCode) {
        const raw = String(bankName || '').trim();
        const code = String(bankCode || '').trim();
        const provider = String(providerCode || '').trim().toLowerCase();
        const lower = raw.toLowerCase();
        const map = [
          { codes: ['120001'], terms: ['9payment', '9psb', '9 payment'], full: '9Payment Service Bank', abbr: '9PSB' },
          { codes: ['035', '000017'], terms: ['wema'], full: 'Wema Bank', abbr: 'WEMA' },
          { codes: ['50515'], terms: ['moniepoint'], full: 'Moniepoint Microfinance Bank', abbr: 'MONIEPOINT' },
          { codes: ['232'], terms: ['sterling'], full: 'Sterling Bank', abbr: 'STERLING' },
          { codes: ['070'], terms: ['fidelity'], full: 'Fidelity Bank', abbr: 'FIDELITY' },
          { codes: ['101'], terms: ['providus'], full: 'Providus Bank', abbr: 'PROVIDUS' },
          { codes: ['102'], terms: ['titan'], full: 'Titan Trust Bank', abbr: 'TITAN' },
          { codes: ['566'], terms: ['vfd', 'v bank', 'vbank'], full: 'VFD Microfinance Bank', abbr: 'VFD' },
          { codes: ['999991'], terms: ['palmpay'], full: 'PalmPay', abbr: 'PALMPAY' },
          { codes: ['999992'], terms: ['opay', 'paycom'], full: 'OPay Digital Services', abbr: 'OPAY' },
          { codes: ['50211'], terms: ['kuda'], full: 'Kuda Microfinance Bank', abbr: 'KUDA' },
        ];
        for (const entry of map) {
          if ((code && entry.codes.includes(code)) || (lower && entry.terms.some((t) => lower.includes(t)))) {
            return `${entry.full} (${entry.abbr})`;
          }
        }
        if (!raw && provider === 'payvessel') return '9Payment Service Bank (9PSB)';
        return raw || 'Dedicated Bank Account';
      }

      const idTabBtns = walletWrap.querySelectorAll('.kp-dva-id-tab');
      const idTypeInput = walletWrap.querySelector('#kp-dva-id-type');
      const dvaBvnInput = walletWrap.querySelector('#kp-dva-bvn');
      const dvaNinInput = walletWrap.querySelector('#kp-dva-nin');
      if (idTabBtns.length && idTypeInput) {
        idTabBtns.forEach(btn => {
          btn.addEventListener('click', function () {
            const picked = btn.getAttribute('data-id-type') || 'bvn';
            idTypeInput.value = picked;
            idTabBtns.forEach(b => b.classList.toggle('active', b === btn));
            if (dvaBvnInput) dvaBvnInput.style.display = picked === 'bvn' ? '' : 'none';
            if (dvaNinInput) dvaNinInput.style.display = picked === 'nin' ? '' : 'none';
          });
        });
      }

      const dvaForm = walletWrap.querySelector('#kp-dva-generate-form');
      const dvaBtn = walletWrap.querySelector('#kp-dva-generate-btn');
      const dvaList = walletWrap.querySelector('#kp-dva-list');
      if (dvaForm && dvaBtn) {
        dvaForm.addEventListener('submit', function (e) {
          e.preventDefault();
          const firstVal = (walletWrap.querySelector('#kp-dva-first')?.value || '').trim();
          const lastVal = (walletWrap.querySelector('#kp-dva-last')?.value || '').trim();
          const activeIdType = idTypeInput ? idTypeInput.value : 'bvn';
          const bvnVal = activeIdType === 'bvn' ? (dvaBvnInput?.value || '').replace(/\D/g, '') : '';
          const ninVal = activeIdType === 'nin' ? (dvaNinInput?.value || '').replace(/\D/g, '') : '';
          const phoneVal = (walletWrap.querySelector('#kp-dva-phone')?.value || '').trim();
          dvaBtn.disabled = true;
          dvaBtn.textContent = 'Creating Bank Account...';

          const fd = new FormData();
          fd.append('action', 'kovapoint_generate_dva');
          if (firstVal) fd.append('first_name', firstVal);
          if (lastVal) fd.append('last_name', lastVal);
          fd.append('bvn', bvnVal);
          fd.append('nin', ninVal);
          if (phoneVal) fd.append('phone', phoneVal);
          fd.append('nonce', cfg.nonce);

          fetch(cfg.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              if (r.success && r.data && Array.isArray(r.data.accounts) && r.data.accounts.length > 0) {
                dvaList.innerHTML = r.data.accounts.map(dva => `
                  <div class="kp-bank-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
                      <div>
                        <span style="font-size:11px;color:#64748b;">Account No:</span>
                        <span style="font-family:monospace;font-size:17px;font-weight:800;color:#0f7640;letter-spacing:0.5px;margin-left:4px;">${escapeHtml(dva.account_number)}</span>
                      </div>
                      <div style="display:flex;align-items:center;gap:6px;">
                        <span class="kp-status-badge success">Active</span>
                        <button type="button" class="kp-copy-btn kp-copy-acct-btn" data-copy="${escapeHtml(dva.account_number)}">Copy</button>
                      </div>
                    </div>
                    <div style="font-size:12px;color:#334155;margin-top:4px;">
                      <span style="color:#64748b;">Bank Name:</span>
                      <strong>${escapeHtml(formatWpBankDisplay(dva.bank_name, dva.bank_code, dva.provider))}</strong>
                    </div>
                    <div style="font-size:11px;color:#64748b;margin-top:4px;">Account Name: <strong>${escapeHtml(dva.account_name)}</strong></div>
                  </div>
                `).join('');
                showBanner(fundMsg, r.data.message || 'Dedicated account ready!', true);
              } else {
                dvaBtn.disabled = false;
                dvaBtn.textContent = 'Generate Dedicated Account →';
                showBanner(fundMsg, r.data ? r.data.message : 'Could not generate account.', false);
              }
            })
            .catch(() => {
              dvaBtn.disabled = false;
              dvaBtn.textContent = 'Generate Dedicated Account →';
              showBanner(fundMsg, 'Connection error generating virtual account.', false);
            });
        });
      }

      // PayVessel ₦30,000/day Limit Lift (BVN + NIN Upgrade)
      const dvaUpgradeForm = walletWrap.querySelector('#kp-dva-upgrade-form');
      const dvaUpgradeBtn = walletWrap.querySelector('#kp-dva-upgrade-btn');
      if (dvaUpgradeForm && dvaUpgradeBtn) {
        dvaUpgradeForm.addEventListener('submit', function (e) {
          e.preventDefault();
          const firstVal = (walletWrap.querySelector('#kp-dva-upgrade-first')?.value || '').trim();
          const lastVal = (walletWrap.querySelector('#kp-dva-upgrade-last')?.value || '').trim();
          const bvnVal = (walletWrap.querySelector('#kp-dva-upgrade-bvn')?.value || '').replace(/\D/g, '');
          const ninVal = (walletWrap.querySelector('#kp-dva-upgrade-nin')?.value || '').replace(/\D/g, '');
          if (bvnVal.length !== 11 || ninVal.length !== 11) {
            showBanner(fundMsg, 'Please enter both a valid 11-digit BVN and 11-digit NIN.', false);
            return;
          }

          dvaUpgradeBtn.disabled = true;
          dvaUpgradeBtn.textContent = 'Verifying BVN & NIN...';

          const fd = new FormData();
          fd.append('action', 'kovapoint_upgrade_payvessel_dva');
          if (firstVal) fd.append('first_name', firstVal);
          if (lastVal) fd.append('last_name', lastVal);
          fd.append('bvn', bvnVal);
          fd.append('nin', ninVal);
          fd.append('nonce', cfg.nonce);

          fetch(cfg.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              if (r.success) {
                dvaUpgradeForm.remove();
                showBanner(fundMsg, r.data?.message || 'Limit upgraded successfully!', true);
              } else {
                dvaUpgradeBtn.disabled = false;
                dvaUpgradeBtn.textContent = 'Verify BVN & NIN to Lift Limit →';
                showBanner(fundMsg, r.data?.message || 'Could not upgrade account limit.', false);
              }
            })
            .catch(() => {
              dvaUpgradeBtn.disabled = false;
              dvaUpgradeBtn.textContent = 'Verify BVN & NIN to Lift Limit →';
              showBanner(fundMsg, 'Connection error upgrading account.', false);
            });
        });
      }

      // Manual Bank Transfer Proof Form
      const manualForm = walletWrap.querySelector('#kp-manual-fund-form');
      const manualBtn = walletWrap.querySelector('#kp-manual-submit-btn');
      if (manualForm && manualBtn) {
        manualForm.addEventListener('submit', function (e) {
          e.preventDefault();
          const amt = parseFloat(walletWrap.querySelector('#kp-manual-amount').value) || 0;
          const sender = walletWrap.querySelector('#kp-manual-sender').value.trim();
          const ref = walletWrap.querySelector('#kp-manual-ref').value.trim();
          const targetBankEl = walletWrap.querySelector('#kp-manual-target-bank');
          const targetBank = targetBankEl ? targetBankEl.value : '';

          if (amt < 100 || !sender) {
            showBanner(fundMsg, 'Enter a valid amount (min ₦100) and sender account name.', false);
            return;
          }

          manualBtn.disabled = true;
          manualBtn.textContent = 'Submitting...';

          const fd = new FormData();
          fd.append('action', 'kovapoint_submit_manual_funding');
          fd.append('amount', amt);
          fd.append('sender_name', sender);
          fd.append('bank_ref', ref);
          if (targetBank) fd.append('target_bank', targetBank);
          fd.append('nonce', cfg.nonce);

          fetch(cfg.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              manualBtn.disabled = false;
              manualBtn.textContent = 'Submit Transfer Notice';
              if (r.success) {
                showBanner(fundMsg, (r.data ? r.data.message : 'Submitted!') + (r.data && r.data.reference ? ' (Ref: ' + r.data.reference + ')' : ''), true);
                manualForm.reset();
                loadAllHistories(1);
              } else {
                showBanner(fundMsg, r.data ? r.data.message : 'Submission failed.', false);
              }
            })
            .catch(() => {
              manualBtn.disabled = false;
              manualBtn.textContent = 'Submit Transfer Notice';
              showBanner(fundMsg, 'Network error. Please try again.', false);
            });
        });
      }
    }

    // Set / Change 4-Digit PIN Form (shared across [kovapoint_security] and dashboard)
    const pinForm = document.querySelector('#kp-wallet-pin-form');
    const pinConfirmForm = document.querySelector('#kp-pin-confirm-form');
    const pinMsg = document.querySelector('#kp-pin-save-notice');
    const pinSubmitBtn = document.querySelector('#kp-pin-save-btn');
    const curPinWrap = document.querySelector('#kp-cur-pin-wrap');

    function markPinActiveUi() {
      const statusBadge = document.querySelector('#kp-pin-status-badge');
      if (statusBadge) {
        statusBadge.textContent = 'PIN Active';
        statusBadge.className = 'kp-status-badge success';
      }
      if (curPinWrap) {
        curPinWrap.style.display = '';
        const curInput = curPinWrap.querySelector('#kp-cur-pin');
        if (curInput) curInput.required = true;
      }
      if (pinSubmitBtn) {
        pinSubmitBtn.textContent = 'Verify PIN & Send Email Code';
      }
    }

    if (pinForm && pinSubmitBtn) {
      pinForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const curEl = pinForm.querySelector('#kp-cur-pin');
        const newEl = pinForm.querySelector('#kp-new-pin');
        const cfmEl = pinForm.querySelector('#kp-cfm-pin');
        const needsCurrent = !!(curPinWrap && curPinWrap.style.display !== 'none' && curEl);

        const curPin = curEl ? curEl.value.replace(/\D/g, '').trim() : '';
        const newPin = newEl.value.replace(/\D/g, '').trim();
        const cfmPin = cfmEl.value.replace(/\D/g, '').trim();

        if (needsCurrent && curPin.length !== 4) {
          showBanner(pinMsg, 'Please enter your current 4-digit transaction PIN.', false);
          return;
        }
        if (newPin.length !== 4 || newPin !== cfmPin) {
          showBanner(pinMsg, 'New PIN and confirmation must be matching 4-digit numbers.', false);
          return;
        }

        const defaultBtnLabel = needsCurrent ? 'Verify PIN & Send Email Code' : 'Save 4-Digit PIN';
        pinSubmitBtn.disabled = true;
        pinSubmitBtn.textContent = needsCurrent ? 'Verifying & Sending Code...' : 'Saving...';

        const fd = new FormData();
        fd.append('action', 'kovapoint_change_pin');
        if (needsCurrent) fd.append('current_pin', curPin);
        fd.append('new_pin', newPin);
        fd.append('confirm_pin', cfmPin);
        fd.append('nonce', cfg.nonce);

        fetch(cfg.ajax_url, { method: 'POST', body: fd })
          .then(r => r.json())
          .then(r => {
            pinSubmitBtn.disabled = false;
            pinSubmitBtn.textContent = defaultBtnLabel;
            if (r.success) {
              if (r.data && r.data.requires_email_code && pinConfirmForm) {
                showBanner(pinMsg, r.data.message || 'Enter the 6-digit code sent to your email.', true);
                pinForm.style.display = 'none';
                pinConfirmForm.style.display = 'grid';
                const codeInput = pinConfirmForm.querySelector('#kp-pin-email-code');
                if (codeInput) {
                  codeInput.value = '';
                  codeInput.focus();
                }
              } else {
                showBanner(pinMsg, r.data ? r.data.message : 'PIN updated successfully.', true);
                pinForm.reset();
                markPinActiveUi();
              }
            } else {
              showBanner(pinMsg, r.data ? r.data.message : 'Could not update PIN.', false);
            }
          })
          .catch(() => {
            pinSubmitBtn.disabled = false;
            pinSubmitBtn.textContent = defaultBtnLabel;
            showBanner(pinMsg, 'Network error while updating PIN.', false);
          });
      });
    }

    if (pinConfirmForm) {
      const cancelBtn = pinConfirmForm.querySelector('#kp-pin-confirm-cancel');
      const confirmBtn = pinConfirmForm.querySelector('#kp-pin-confirm-btn');
      if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
          pinConfirmForm.style.display = 'none';
          pinConfirmForm.reset();
          if (pinForm) pinForm.style.display = 'grid';
        });
      }
      pinConfirmForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const codeEl = pinConfirmForm.querySelector('#kp-pin-email-code');
        const code = codeEl ? codeEl.value.replace(/\D/g, '').trim() : '';
        if (code.length !== 6) {
          showBanner(pinMsg, 'Enter the full 6-digit confirmation code sent to your email.', false);
          return;
        }
        if (confirmBtn) {
          confirmBtn.disabled = true;
          confirmBtn.textContent = 'Verifying Code...';
        }
        const fd = new FormData();
        fd.append('action', 'kovapoint_confirm_pin_change');
        fd.append('code', code);
        fd.append('nonce', cfg.nonce);

        fetch(cfg.ajax_url, { method: 'POST', body: fd })
          .then(r => r.json())
          .then(r => {
            if (confirmBtn) {
              confirmBtn.disabled = false;
              confirmBtn.textContent = 'Confirm Code & Change PIN';
            }
            if (r.success) {
              showBanner(pinMsg, r.data ? r.data.message : 'Transaction PIN changed successfully.', true);
              pinConfirmForm.reset();
              pinConfirmForm.style.display = 'none';
              if (pinForm) {
                pinForm.reset();
                pinForm.style.display = 'grid';
              }
              markPinActiveUi();
            } else {
              showBanner(pinMsg, r.data ? r.data.message : 'Invalid confirmation code.', false);
            }
          })
          .catch(() => {
            if (confirmBtn) {
              confirmBtn.disabled = false;
              confirmBtn.textContent = 'Confirm Code & Change PIN';
            }
            showBanner(pinMsg, 'Network error while verifying email code.', false);
          });
      });
    }

    // =====================================================
    // 2. [kovapoint_transactions] Controller
    // =====================================================
    const historyContainers = document.querySelectorAll('.kp-transactions-wrap');
    function loadHistory(container, page) {
      const perPage = parseInt(container.dataset.perPage || '15', 10);
      const tbody = container.querySelector('.kp-tx-list');
      const pager = container.querySelector('.kp-tx-pager');
      if (!tbody) return;

      tbody.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748b; font-size: 13px;">Loading transactions...</div>';

      const fd = new FormData();
      fd.append('action', 'kovapoint_get_transactions');
      fd.append('page', page);
      fd.append('per_page', perPage);
      fd.append('nonce', cfg.nonce);

      fetch(cfg.ajax_url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(r => {
          if (!r.success || !r.data) {
            tbody.innerHTML = '<div style="padding: 24px; text-align: center; color: #b91c1c; font-size: 13px;">Could not load transactions.</div>';
            return;
          }

          const items = r.data.items || [];
          if (items.length === 0) {
            tbody.innerHTML = '<div style="padding: 28px; text-align: center; color: #64748b; font-size: 13px;">No wallet or vending transactions yet.</div>';
            if (pager) pager.innerHTML = '';
            return;
          }

          tbody.innerHTML = items.map(item => {
            const isCredit = item.type === 'credit';
            const statusClass = item.status === 'successful' ? 'success' : (item.status === 'pending' ? 'pending' : 'failed');
            return `
              <div class="kp-tx-row">
                <div class="kp-tx-main">
                  <div class="kp-tx-desc">${escapeHtml(item.description)}</div>
                  <div class="kp-tx-meta">
                    <code>${escapeHtml(item.reference)}</code>
                    <span>&bull; ${escapeHtml(item.date_formatted)}</span>
                    ${item.recipient ? `<span>&bull; ${escapeHtml(item.recipient)}</span>` : ''}
                  </div>
                  ${item.status_reason ? `<div style="font-size:11.5px;margin-top:3px;color:${item.status === 'failed' ? '#b91c1c' : '#475569'};">${escapeHtml(item.status_reason)}</div>` : ''}
                </div>
                <div class="kp-tx-right">
                  <div class="kp-tx-amt ${isCredit ? 'credit' : 'debit'}">${isCredit ? '+' : '-'}₦${escapeHtml(item.amount_fmt)}</div>
                  <div style="display:flex; align-items:center; justify-content:flex-end; gap:6px; margin-top:4px;">
                    <span class="kp-status-badge ${statusClass}">${escapeHtml(item.status)}</span>
                    <button type="button" class="kp-receipt-btn" data-tx='${escapeHtml(JSON.stringify(item))}'>Receipt</button>
                  </div>
                </div>
              </div>
            `;
          }).join('');

          tbody.querySelectorAll('.kp-receipt-btn').forEach(btn => {
            btn.addEventListener('click', function () {
              const tx = JSON.parse(this.getAttribute('data-tx'));
              openHistoryReceipt(tx);
            });
          });

          if (pager) {
            const cur = r.data.page || 1;
            const tot = r.data.total_pages || 1;
            pager.innerHTML = tot > 1
              ? `<button type="button" class="kp-pager-btn" ${cur <= 1 ? 'disabled' : ''} data-next="${cur - 1}">&larr; Prev</button>
                 <span style="font-size:12px;color:#64748b;font-weight:600;">Page ${cur} of ${tot}</span>
                 <button type="button" class="kp-pager-btn" ${cur >= tot ? 'disabled' : ''} data-next="${cur + 1}">Next &rarr;</button>`
              : '';
            pager.querySelectorAll('.kp-pager-btn').forEach(pb => {
              pb.addEventListener('click', function () {
                const p = parseInt(this.dataset.next, 10);
                if (p >= 1) loadHistory(container, p);
              });
            });
          }
        })
        .catch(() => {
          tbody.innerHTML = '<div style="padding: 24px; text-align: center; color: #b91c1c; font-size: 13px;">Network error loading history.</div>';
        });
    }

    function loadAllHistories(page) {
      historyContainers.forEach(c => loadHistory(c, page));
    }

    const histModal = document.querySelector('#kp-history-receipt-modal');
    const histBody = document.querySelector('#kp-history-receipt-body');
    const histClose = document.querySelector('#kp-history-receipt-close');
    let lastHistoryTx = null;
    if (histClose && histModal) {
      histClose.addEventListener('click', () => histModal.classList.remove('active'));
    }
    if (histModal) {
      histModal.querySelectorAll('.kp-hist-print-btn').forEach(btn => {
        btn.addEventListener('click', function () {
          if (lastHistoryTx && window.KovapointPrintReceipt) {
            window.KovapointPrintReceipt(lastHistoryTx, this.dataset.printMode || 'thermal');
          }
        });
      });
    }

    function openHistoryReceipt(tx) {
      if (!histModal || !histBody) return;
      lastHistoryTx = tx;
      const isCredit = tx.type === 'credit';
      const tokenBlock = tx.token ? `<div class="kp-token-box"><div><div style="font-size:10px;text-transform:uppercase;color:#047857;font-weight:700;">Token${tx.units ? ` (${escapeHtml(tx.units)})` : ''}</div><div class="kp-token-code">${escapeHtml(tx.token)}</div></div></div>` : '';
      const pinsBlock = Array.isArray(tx.card_pins) && tx.card_pins.length
        ? `<div class="kp-token-box" style="flex-direction:column;align-items:stretch;"><strong>Printed PINs (${tx.card_pins.length})</strong>${tx.card_pins.map(c => `<div style="font-size:11px;margin-top:4px;">${escapeHtml(c.network || '')} <code>${escapeHtml(c.pin)}</code> (${escapeHtml(c.serial || '')})</div>`).join('')}</div>`
        : (Array.isArray(tx.pins) && tx.pins.length ? `<div class="kp-token-box"><div><strong>PIN(s)</strong><div class="kp-token-code">${tx.pins.map(p => escapeHtml(p)).join('<br>')}</div></div></div>` : '');
      histBody.innerHTML = tokenBlock + pinsBlock + `
        <div class="kp-receipt-row"><span>Description:</span> <strong>${escapeHtml(tx.description)}</strong></div>
        <div class="kp-receipt-row"><span>Reference:</span> <code>${escapeHtml(tx.reference)}</code></div>
        ${tx.recipient ? `<div class="kp-receipt-row"><span>Recipient:</span> <strong>${escapeHtml(tx.recipient)}</strong></div>` : ''}
        <div class="kp-receipt-row"><span>Amount:</span> <strong style="color:${isCredit ? '#0f7640' : '#0f172a'};">${isCredit ? '+' : '-'}₦${escapeHtml(tx.amount_fmt)}</strong></div>
        <div class="kp-receipt-row"><span>Status:</span> <strong style="text-transform:uppercase;">${escapeHtml(tx.status)}</strong></div>
        ${tx.status_reason ? `<div class="kp-receipt-row"><span>Status Note:</span> <strong style="color:${tx.status === 'failed' ? '#b91c1c' : '#0f7640'};">${escapeHtml(tx.status_reason)}</strong></div>` : ''}
        ${tx.upstream_reference ? `<div class="kp-receipt-row"><span>Upstream Ref:</span> <code>${escapeHtml(tx.upstream_reference)}</code></div>` : ''}
        ${tx.provider_reference ? `<div class="kp-receipt-row"><span>Provider Ref:</span> <code>${escapeHtml(tx.provider_reference)}</code></div>` : ''}
        <div class="kp-receipt-row"><span>Balance After:</span> <strong>₦${escapeHtml(tx.balance_after)}</strong></div>
        <div class="kp-receipt-row"><span>Date:</span> <span>${escapeHtml(tx.date_formatted)}</span></div>
      `;
      histModal.classList.add('active');
    }

    if (historyContainers.length > 0 && cfg.user_logged_in) {
      loadAllHistories(1);
    }

    document.addEventListener('kovapoint:txCompleted', function (e) {
      if (e.detail && typeof e.detail.balance === 'number') {
        const fmt = '₦' + Number(e.detail.balance).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.querySelectorAll('.kp-wallet-balance-amt').forEach(el => {
          el.textContent = fmt;
        });
      }
      if (historyContainers.length > 0 && cfg.user_logged_in) {
        loadAllHistories(1);
      }
    });

    document.addEventListener('kovapoint:refreshHistory', function () {
      if (historyContainers.length > 0 && cfg.user_logged_in) {
        loadAllHistories(1);
      }
    });

    document.addEventListener('kovapoint:pinCreated', function () {
      document.querySelectorAll('#kp-pin-status-badge').forEach(badge => {
        badge.textContent = 'PIN Active';
        badge.className = 'kp-status-badge success';
      });
    });
  });
})();
