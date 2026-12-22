/**
 * KovaPoint Frontend Reactive Terminal Controller
 *
 * Handles live carrier selection, phone network prefix detection,
 * dual-scoped data bundle filtering, and PIN-secured AJAX vending.
 */

(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const terminal = document.querySelector('.kp-terminal');
    if (!terminal) return;

    // Carrier Network Prefixes
    const carrierPrefixes = {
      mtn: ['0803', '0806', '0703', '0706', '0813', '0816', '0810', '0814', '0903', '0906', '0913', '0916'],
      airtel: ['0802', '0808', '0708', '0812', '0701', '0902', '0901', '0904', '0907', '0912'],
      glo: ['0805', '0807', '0705', '0815', '0811', '0905', '0915'],
      '9mobile': ['0809', '0817', '0818', '0909', '0908'],
    };

    // State
    const initialActiveBtn = terminal.querySelector('.kp-mode-btn.active');
    const explicitMode = terminal.dataset.defaultMode || '';
    const state = {
      mode: explicitMode || (initialActiveBtn ? initialActiveBtn.dataset.mode : 'airtime'),
      network: 'mtn',
      category: 'all',
      duration: 'all',
      selectedPlan: null,
      phone: '',
      airtimeAmount: 500,
      airtimeDiscount: window.kovapoint_config && window.kovapoint_config.airtime_discount !== undefined
        ? parseFloat(window.kovapoint_config.airtime_discount)
        : 1.5,
      plansCache: {},
      proEnabled: window.kovapoint_config ? Boolean(window.kovapoint_config.pro_services_enabled) : false,
      proCatalog: null,
      proLoading: false,
      elecDisco: '',
      elecMeterType: 'prepaid',
      elecMeter: '',
      elecAmount: 2000,
      elecVerifiedName: '',
      cableProvider: '',
      cableIuc: '',
      cablePlan: null,
      cableVerifiedName: '',
      examPlan: null,
      examQty: 1,
      examRecipient: '',
      a2cNetwork: '',
      a2cAmount: 1000,
      a2cSender: '',
      a2cNote: '',
      smsPlan: null,
      smsSender: '',
      smsRecipients: '',
      smsMessage: '',
      smmPlatform: 'all',
      smmSearch: '',
      smmPlan: null,
      smmLink: '',
      smmQty: 1000,
      mpSlug: 'assethub',
      mpOrigin: 'all',
      mpQuery: '',
      mpCache: {},
      cardPlan: null,
      cardQty: 1,
      cardBiz: '',
      dpinPlan: null,
      dpinQty: 1,
      dpinBiz: '',
      growthData: null,
      p2pRecipient: null,
      lastReceipt: null,
      beneficiaries: (window.kovapoint_config && window.kovapoint_config.beneficiaries) ? window.kovapoint_config.beneficiaries : {},
      mpPaidReturn: window.kovapoint_config ? Boolean(window.kovapoint_config.mp_paid_return) : false,
      pinModalMode: 'verify', // 'verify' or 'create'
      userLoggedIn: window.kovapoint_config ? Boolean(window.kovapoint_config.user_logged_in) : false,
      userBalance: window.kovapoint_config ? parseFloat(window.kovapoint_config.user_balance || 0) : 0,
      hasPin: window.kovapoint_config ? Boolean(window.kovapoint_config.has_pin) : false,
    };

    function escapeHtml(val) {
      return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function airtimePayable(raw) {
      const mult = Math.max(0, 1 - (state.airtimeDiscount / 100));
      return Math.round(raw * mult * 100) / 100;
    }

    // DOM Elements
    const groupBar = terminal.querySelector('#kp-group-bar');
    const groupPills = terminal.querySelectorAll('.kp-group-pill');
    const modeBtns = terminal.querySelectorAll('.kp-mode-btn');
    const benPhoneEl = terminal.querySelector('#kp-ben-phone');
    const benElecEl = terminal.querySelector('#kp-ben-elec');
    const benCableEl = terminal.querySelector('#kp-ben-cable');
    const vendPanel = terminal.querySelector('.kp-vend-panel');
    const proPanel = terminal.querySelector('.kp-pro-panel');
    const entPanel = terminal.querySelector('.kp-ent-panel');
    const walletPanel = terminal.querySelector('.kp-terminal-wallet-panel');
    const historyPanel = terminal.querySelector('.kp-terminal-history-panel');
    const airtimeSection = terminal.querySelector('.kp-airtime-section');
    const dataSection = terminal.querySelector('.kp-data-section');
    const networkCards = terminal.querySelectorAll('.kp-network-card');
    const phoneInput = terminal.querySelector('#kp-phone-input');
    const phoneIndicator = terminal.querySelector('#kp-phone-indicator');
    const airtimeAmountInput = terminal.querySelector('#kp-airtime-amount');
    const presetBtns = terminal.querySelectorAll('.kp-preset-btn:not(.kp-elec-preset):not(.kp-a2c-preset)');
    const categoryChips = terminal.querySelectorAll('.kp-category-pills .kp-chip');
    const durationChips = terminal.querySelectorAll('.kp-duration-pills .kp-chip');
    const plansContainer = terminal.querySelector('#kp-plans-container');
    const actionBtn = terminal.querySelector('#kp-action-btn');
    const balancePill = terminal.querySelector('#kp-balance-val');
    const fundShortcutBtn = terminal.querySelector('#kp-fund-wallet-shortcut');
    const insufficientBanner = terminal.querySelector('#kp-insufficient-banner');
    const insufficientText = terminal.querySelector('#kp-insufficient-text');
    const insufficientFundBtn = terminal.querySelector('#kp-insufficient-fund-btn');

    // Pro Services DOM Elements
    const proElecView = terminal.querySelector('#kp-pro-electricity');
    const proCableView = terminal.querySelector('#kp-pro-cable');
    const proExamView = terminal.querySelector('#kp-pro-exam');
    const proA2cView = terminal.querySelector('#kp-pro-airtime_to_cash');
    const proSmsView = terminal.querySelector('#kp-pro-bulk_sms');
    const proSmmView = terminal.querySelector('#kp-pro-smm');
    const proMpView = terminal.querySelector('#kp-pro-marketplaces');
    const smsPlansGrid = terminal.querySelector('#kp-sms-plans');
    const smsSenderInput = terminal.querySelector('#kp-sms-sender');
    const smsRecipientsInput = terminal.querySelector('#kp-sms-recipients');
    const smsMessageInput = terminal.querySelector('#kp-sms-message');
    const smsSummaryEl = terminal.querySelector('#kp-sms-summary');
    const smmPlatformChips = terminal.querySelectorAll('[data-smm-platform]');
    const smmSearchInput = terminal.querySelector('#kp-smm-search');
    const smmPlansGrid = terminal.querySelector('#kp-smm-plans');
    const smmLinkInput = terminal.querySelector('#kp-smm-link');
    const smmQtyInput = terminal.querySelector('#kp-smm-qty');
    const smmSummaryEl = terminal.querySelector('#kp-smm-summary');
    const mpSlugChips = terminal.querySelectorAll('[data-mp-slug]');
    const mpOriginChips = terminal.querySelectorAll('[data-mp-origin]');
    const mpSearchInput = terminal.querySelector('#kp-mp-search');
    const mpListingsGrid = terminal.querySelector('#kp-mp-listings');
    const mpToggleSellBtn = terminal.querySelector('#kp-mp-toggle-sell-btn');
    const mpToggleOrdersBtn = terminal.querySelector('#kp-mp-toggle-orders-btn');
    const mpSubmitPanel = terminal.querySelector('#kp-mp-submit-panel');
    const mpOrdersPanel = terminal.querySelector('#kp-mp-orders-panel');
    const mpOrdersList = terminal.querySelector('#kp-mp-orders-list');
    const mpSubmitBtn = terminal.querySelector('#kp-mp-submit-btn');
    const mpSubmitStatus = terminal.querySelector('#kp-mp-submit-status');
    const proCardView = terminal.querySelector('#kp-pro-card_printing');
    const proDpinView = terminal.querySelector('#kp-pro-data_pin');
    const proGrowthView = terminal.querySelector('#kp-pro-p2p_growth');
    const cardPlansGrid = terminal.querySelector('#kp-card-plans');
    const cardQtyInput = terminal.querySelector('#kp-card-qty');
    const cardBizInput = terminal.querySelector('#kp-card-biz');
    const cardSummaryEl = terminal.querySelector('#kp-card-summary');
    const dpinPlansGrid = terminal.querySelector('#kp-dpin-plans');
    const dpinQtyInput = terminal.querySelector('#kp-dpin-qty');
    const dpinBizInput = terminal.querySelector('#kp-dpin-biz');
    const dpinSummaryEl = terminal.querySelector('#kp-dpin-summary');
    const p2pIdentInput = terminal.querySelector('#kp-p2p-identifier');
    const p2pLookupBtn = terminal.querySelector('#kp-p2p-lookup-btn');
    const p2pRecBadge = terminal.querySelector('#kp-p2p-recipient-badge');
    const p2pAmtInput = terminal.querySelector('#kp-p2p-amount');
    const p2pFeeSummary = terminal.querySelector('#kp-p2p-fee-summary');
    const p2pSendBtn = terminal.querySelector('#kp-p2p-send-btn');
    const tiersGridEl = terminal.querySelector('#kp-tiers-grid');
    const affUrlInput = terminal.querySelector('#kp-aff-url');
    const affCopyBtn = terminal.querySelector('#kp-aff-copy-btn');
    const affStatsEl = terminal.querySelector('#kp-aff-stats');
    const wdBankInput = terminal.querySelector('#kp-wd-bank');
    const wdAcctInput = terminal.querySelector('#kp-wd-acct');
    const wdNameInput = terminal.querySelector('#kp-wd-name');
    const wdAmtInput = terminal.querySelector('#kp-wd-amt');
    const wdBtn = terminal.querySelector('#kp-wd-btn');
    const wdFeeSummary = terminal.querySelector('#kp-wd-fee-summary');
    const wdHistoryEl = terminal.querySelector('#kp-wd-history');
    const a2cNetworksGrid = terminal.querySelector('#kp-a2c-networks');
    const a2cUnconfigured = terminal.querySelector('#kp-a2c-unconfigured');
    const a2cFormFields = terminal.querySelector('#kp-a2c-form-fields');
    const a2cLimitsEl = terminal.querySelector('#kp-a2c-limits');
    const a2cAmountInput = terminal.querySelector('#kp-a2c-amount');
    const a2cPresetBtns = terminal.querySelectorAll('.kp-a2c-preset');
    const a2cPayoutSummary = terminal.querySelector('#kp-a2c-payout-summary');
    const a2cInstructions = terminal.querySelector('#kp-a2c-instructions');
    const a2cNetPill = terminal.querySelector('#kp-a2c-net-pill');
    const a2cReceiverNum = terminal.querySelector('#kp-a2c-receiver-num');
    const a2cUssdCode = terminal.querySelector('#kp-a2c-ussd-code');
    const a2cCopyNumBtn = terminal.querySelector('#kp-a2c-copy-num-btn');
    const a2cCopyUssdBtn = terminal.querySelector('#kp-a2c-copy-ussd-btn');
    const a2cSenderInput = terminal.querySelector('#kp-a2c-sender');
    const a2cNoteInput = terminal.querySelector('#kp-a2c-note');
    const elecDiscosGrid = terminal.querySelector('#kp-elec-discos');
    const meterTypeChips = terminal.querySelectorAll('[data-meter-type]');
    const elecMeterInput = terminal.querySelector('#kp-elec-meter');
    const elecVerifyBtn = terminal.querySelector('#kp-elec-verify-btn');
    const elecVerifiedBox = terminal.querySelector('#kp-elec-verified');
    const elecAmountInput = terminal.querySelector('#kp-elec-amount');
    const elecPresetBtns = terminal.querySelectorAll('.kp-elec-preset');
    const elecFeeSummary = terminal.querySelector('#kp-elec-fee-summary');
    const cableProvidersGrid = terminal.querySelector('#kp-cable-providers');
    const cableIucInput = terminal.querySelector('#kp-cable-iuc');
    const cableVerifyBtn = terminal.querySelector('#kp-cable-verify-btn');
    const cableVerifiedBox = terminal.querySelector('#kp-cable-verified');
    const cablePlansGrid = terminal.querySelector('#kp-cable-plans');
    const examPlansGrid = terminal.querySelector('#kp-exam-plans');
    const examQtySelect = terminal.querySelector('#kp-exam-qty');
    const examRecipientInput = terminal.querySelector('#kp-exam-recipient');
    const proActionBtn = terminal.querySelector('#kp-pro-action-btn');
    const proInsufficientBanner = terminal.querySelector('#kp-pro-insufficient-banner');
    const proInsufficientText = terminal.querySelector('#kp-pro-insufficient-text');
    const proInsufficientFundBtn = terminal.querySelector('#kp-pro-insufficient-fund-btn');

    // Modals
    const pinModal = document.querySelector('#kp-pin-modal');
    const pinModalTitle = document.querySelector('#kp-pin-modal-title');
    const pinModalSubtitle = document.querySelector('#kp-pin-modal-subtitle');
    const pinInput = document.querySelector('#kp-pin-input');
    const pinConfirmBtn = document.querySelector('#kp-pin-confirm-btn');
    const pinCloseBtn = document.querySelector('#kp-pin-close-btn');
    const pinError = document.querySelector('#kp-pin-error');
    const pinSummary = document.querySelector('#kp-pin-summary');

    const receiptModal = document.querySelector('#kp-receipt-modal');
    const receiptCloseBtn = document.querySelector('#kp-receipt-close-btn');

    function hideInsufficientBanner() {
      if (insufficientBanner) insufficientBanner.style.display = 'none';
      if (proInsufficientBanner) proInsufficientBanner.style.display = 'none';
    }

    function isProMode(m) {
      return m === 'electricity' || m === 'cable' || m === 'exam' || m === 'card_printing' || m === 'data_pin' || m === 'bulk_sms' || m === 'smm' || m === 'airtime_to_cash' || m === 'marketplaces' || m === 'p2p_growth';
    }

    function isEntMode(m) {
      return m === 'kyc' || m === 'vnum';
    }

    function switchMode(nextMode) {
      state.mode = nextMode;
      hideInsufficientBanner();

      modeBtns.forEach(b => {
        b.classList.toggle('active', b.dataset.mode === nextMode);
      });

      if (vendPanel) vendPanel.style.display = (nextMode === 'airtime' || nextMode === 'data') ? 'block' : 'none';
      if (proPanel) proPanel.style.display = isProMode(nextMode) ? 'block' : 'none';
      if (entPanel) entPanel.style.display = isEntMode(nextMode) ? 'block' : 'none';
      if (walletPanel) walletPanel.style.display = (nextMode === 'wallet') ? 'block' : 'none';
      if (historyPanel) historyPanel.style.display = (nextMode === 'history') ? 'block' : 'none';

      document.dispatchEvent(new CustomEvent('kovapoint:modeChanged', { detail: { mode: nextMode } }));

      if (nextMode === 'airtime') {
        airtimeSection.style.display = 'block';
        dataSection.style.display = 'none';
        updateActionButton();
      } else if (nextMode === 'data') {
        airtimeSection.style.display = 'none';
        dataSection.style.display = 'block';
        fetchPlans();
        updateActionButton();
      } else if (isProMode(nextMode)) {
        if (proElecView) proElecView.style.display = (nextMode === 'electricity') ? 'block' : 'none';
        if (proCableView) proCableView.style.display = (nextMode === 'cable') ? 'block' : 'none';
        if (proExamView) proExamView.style.display = (nextMode === 'exam') ? 'block' : 'none';
        if (proCardView) proCardView.style.display = (nextMode === 'card_printing') ? 'block' : 'none';
        if (proDpinView) proDpinView.style.display = (nextMode === 'data_pin') ? 'block' : 'none';
        if (proSmsView) proSmsView.style.display = (nextMode === 'bulk_sms') ? 'block' : 'none';
        if (proSmmView) proSmmView.style.display = (nextMode === 'smm') ? 'block' : 'none';
        if (proA2cView) proA2cView.style.display = (nextMode === 'airtime_to_cash') ? 'block' : 'none';
        if (proMpView) proMpView.style.display = (nextMode === 'marketplaces') ? 'block' : 'none';
        if (proGrowthView) proGrowthView.style.display = (nextMode === 'p2p_growth') ? 'block' : 'none';
        if (proActionBtn) proActionBtn.style.display = (nextMode === 'marketplaces' || nextMode === 'p2p_growth') ? 'none' : 'block';
        if (nextMode === 'marketplaces') {
          if (state.mpPaidReturn && mpOrdersPanel) {
            state.mpPaidReturn = false;
            mpOrdersPanel.style.display = 'block';
            ensureMarketplace(state.mpSlug, true);
          } else {
            ensureMarketplace(state.mpSlug);
          }
        } else if (nextMode === 'p2p_growth') {
          ensureGrowthData();
        } else {
          ensureProCatalog();
        }
        updateProActionButton();
      } else if (nextMode === 'wallet') {
        const focusEl = terminal.querySelector('#kp-wc-topup-amount') || terminal.querySelector('#kp-manual-amount');
        if (focusEl) focusEl.focus();
      } else if (nextMode === 'history') {
        document.dispatchEvent(new CustomEvent('kovapoint:refreshHistory'));
      }
    }

    const MODE_GROUP_MAP = {
      airtime: 'telecom',
      data: 'telecom',
      electricity: 'telecom',
      cable: 'telecom',
      exam: 'pins',
      card_printing: 'pins',
      data_pin: 'pins',
      bulk_sms: 'pins',
      smm: 'pins',
      airtime_to_cash: 'business',
      marketplaces: 'business',
      p2p_growth: 'business',
      kyc: 'business',
      vnum: 'business',
      wallet: 'account',
      history: 'account',
    };

    function filterModesByGroup(group) {
      groupPills.forEach(p => p.classList.toggle('active', p.dataset.kpGroup === group));
      let firstVisibleMode = null;
      let currentVisible = false;
      modeBtns.forEach(btn => {
        const m = btn.dataset.mode;
        const show = (group === 'all') || ((MODE_GROUP_MAP[m] || 'business') === group);
        btn.style.display = show ? '' : 'none';
        if (show) {
          if (!firstVisibleMode) firstVisibleMode = m;
          if (m === state.mode) currentVisible = true;
        }
      });
      if (!currentVisible && firstVisibleMode) {
        switchMode(firstVisibleMode);
      }
    }

    groupPills.forEach(pill => {
      pill.addEventListener('click', function () {
        filterModesByGroup(this.dataset.kpGroup || 'all');
      });
    });

    function renderBeneficiaries() {
      const bins = [
        { el: benPhoneEl, items: (state.beneficiaries && state.beneficiaries.phone) || [], target: phoneInput },
        { el: benElecEl, items: (state.beneficiaries && state.beneficiaries.electricity) || [], target: terminal.querySelector('#kp-elec-meter') },
        { el: benCableEl, items: (state.beneficiaries && state.beneficiaries.cable) || [], target: terminal.querySelector('#kp-cable-iuc') },
      ];
      bins.forEach(bin => {
        if (!bin.el) return;
        if (!Array.isArray(bin.items) || !bin.items.length) {
          bin.el.innerHTML = '';
          return;
        }
        bin.el.innerHTML = '<span class="kp-ben-label">Recent:</span>' + bin.items.map(it => {
          const val = String(it.value || '');
          const lbl = it.label ? ` (${escapeHtml(it.label)})` : '';
          return `<button type="button" class="kp-ben-chip" data-ben-val="${escapeHtml(val)}">${escapeHtml(val)}${lbl}</button>`;
        }).join('');
        bin.el.querySelectorAll('.kp-ben-chip').forEach(btn => {
          btn.addEventListener('click', function () {
            if (!bin.target) return;
            bin.target.value = this.getAttribute('data-ben-val') || '';
            bin.target.dispatchEvent(new Event('input', { bubbles: true }));
            bin.target.focus();
          });
        });
      });
    }

    // --- Mode Switcher ---
    modeBtns.forEach(btn => {
      btn.addEventListener('click', function () {
        switchMode(this.dataset.mode);
      });
    });

    if (fundShortcutBtn) {
      fundShortcutBtn.addEventListener('click', function () {
        switchMode('wallet');
      });
    }

    if (insufficientFundBtn) {
      insufficientFundBtn.addEventListener('click', function () {
        switchMode('wallet');
      });
    }

    // --- Network Card Selection ---
    networkCards.forEach(card => {
      card.addEventListener('click', function () {
        selectNetwork(this.dataset.network);
      });
    });

    function selectNetwork(netKey) {
      state.network = netKey;
      networkCards.forEach(c => {
        if (c.dataset.network === netKey) {
          c.classList.add('active');
        } else {
          c.classList.remove('active');
        }
      });

      if (state.mode === 'data') {
        fetchPlans();
      }
      updateActionButton();
    }

    // --- Phone Number Prefix Watcher ---
    phoneInput.addEventListener('input', function () {
      let val = this.value.replace(/\D/g, '');
      if (val.startsWith('234') && val.length >= 13) {
        val = '0' + val.substring(3);
      }
      state.phone = val;

      if (val.length >= 4) {
        const prefix = val.substring(0, 4);
        let matchedNetwork = '';

        for (const [net, prefixes] of Object.entries(carrierPrefixes)) {
          if (prefixes.includes(prefix)) {
            matchedNetwork = net;
            break;
          }
        }

        if (matchedNetwork && matchedNetwork !== state.network) {
          selectNetwork(matchedNetwork);
          phoneIndicator.textContent = matchedNetwork.toUpperCase();
          phoneIndicator.style.display = 'inline-block';
        } else if (matchedNetwork) {
          phoneIndicator.textContent = matchedNetwork.toUpperCase();
          phoneIndicator.style.display = 'inline-block';
        } else {
          phoneIndicator.style.display = 'none';
        }
      } else {
        phoneIndicator.style.display = 'none';
      }
    });

    // --- Airtime Preset Buttons ---
    presetBtns.forEach(btn => {
      btn.addEventListener('click', function () {
        presetBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        state.airtimeAmount = parseFloat(this.dataset.amount);
        airtimeAmountInput.value = state.airtimeAmount;
        updateActionButton();
      });
    });

    airtimeAmountInput.addEventListener('input', function () {
      state.airtimeAmount = parseFloat(this.value) || 0;
      presetBtns.forEach(b => b.classList.remove('active'));
      updateActionButton();
    });

    // --- Dual-Scoped Category Filter ---
    categoryChips.forEach(chip => {
      chip.addEventListener('click', function () {
        categoryChips.forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        state.category = this.dataset.category;
        renderPlans();
      });
    });

    // --- Dual-Scoped Duration Filter ---
    durationChips.forEach(chip => {
      chip.addEventListener('click', function () {
        durationChips.forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        state.duration = this.dataset.duration;
        renderPlans();
      });
    });

    // --- Fetch Plans via AJAX ---
    function fetchPlans() {
      const cacheKey = state.network;
      if (state.plansCache[cacheKey]) {
        renderPlans();
        return;
      }

      plansContainer.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748b;">Loading data plans...</div>';

      const formData = new FormData();
      formData.append('action', 'kovapoint_get_plans');
      formData.append('network', state.network);
      formData.append('category', 'all');
      formData.append('nonce', window.kovapoint_config.nonce);

      fetch(window.kovapoint_config.ajax_url, {
        method: 'POST',
        body: formData,
      })
        .then(res => res.json())
        .then(res => {
          if (res.success && res.data) {
            state.plansCache[cacheKey] = res.data.plans;
            updateCountBadges(res.data.counts);
            renderPlans();
          } else {
            plansContainer.innerHTML = '<div style="padding: 24px; text-align: center; color: #b91c1c;">Could not load plans.</div>';
          }
        })
        .catch(() => {
          plansContainer.innerHTML = '<div style="padding: 24px; text-align: center; color: #b91c1c;">Network error fetching plans.</div>';
        });
    }

    function updateCountBadges(counts) {
      if (!counts) return;
      categoryChips.forEach(chip => {
        const cat = chip.dataset.category;
        const countSpan = chip.querySelector('.kp-chip-count');
        if (countSpan && counts[cat] !== undefined) {
          countSpan.textContent = counts[cat];
        }
      });

      durationChips.forEach(chip => {
        const dur = chip.dataset.duration;
        const countSpan = chip.querySelector('.kp-chip-count');
        if (countSpan && counts[dur] !== undefined) {
          countSpan.textContent = counts[dur];
        }
      });
    }

    function renderPlans() {
      const plans = state.plansCache[state.network] || [];
      let filtered = plans;

      if (state.category !== 'all') {
        filtered = filtered.filter(p => p.category === state.category);
      }
      if (state.duration !== 'all') {
        filtered = filtered.filter(p => p.validity_type === state.duration);
      }

      if (filtered.length === 0) {
        plansContainer.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748b;">No plans match the selected category & duration.</div>';
        state.selectedPlan = null;
        updateActionButton();
        return;
      }

      plansContainer.innerHTML = '';
      filtered.forEach(plan => {
        const card = document.createElement('div');
        card.className = 'kp-plan-card';
        if (state.selectedPlan && state.selectedPlan.id === plan.id) {
          card.classList.add('active');
        }

        card.innerHTML = `
          <div>
            <div class="kp-plan-name">${escapeHtml(plan.name)}</div>
            <div class="kp-plan-meta">${escapeHtml(plan.validity)} &bull; ${escapeHtml((plan.category || 'direct').toUpperCase())}</div>
          </div>
          <div class="kp-plan-price">₦${parseFloat(plan.retail_price).toLocaleString()}</div>
        `;

        card.addEventListener('click', function () {
          terminal.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
          this.classList.add('active');
          state.selectedPlan = plan;
          updateActionButton();
        });

        plansContainer.appendChild(card);
      });
    }

    // --- Action Button State ---
    function updateActionButton() {
      hideInsufficientBanner();
      if (!state.userLoggedIn) {
        actionBtn.textContent = 'Log In to Pay with Wallet';
        actionBtn.disabled = false;
        return;
      }

      if (state.mode === 'airtime') {
        if (state.airtimeAmount >= 50) {
          const payAmt = airtimePayable(state.airtimeAmount).toFixed(2);
          const labelSuffix = state.airtimeDiscount > 0 ? ' (Discount Applied)' : ' from Wallet';
          actionBtn.textContent = `Pay ₦${parseFloat(payAmt).toLocaleString()}${labelSuffix}`;
          actionBtn.disabled = false;
        } else {
          actionBtn.textContent = 'Enter Airtime Amount (Min ₦50)';
          actionBtn.disabled = true;
        }
      } else {
        if (state.selectedPlan) {
          actionBtn.textContent = `Pay ₦${parseFloat(state.selectedPlan.retail_price).toLocaleString()} from Wallet`;
          actionBtn.disabled = false;
        } else {
          actionBtn.textContent = 'Select a Data Plan';
          actionBtn.disabled = true;
        }
      }
    }

    // =====================================================
    // PRO SERVICES (Electricity, Cable TV & Exam PINs)
    // =====================================================
    function ensureProCatalog() {
      if (!state.proEnabled || state.proCatalog || state.proLoading) return;
      state.proLoading = true;

      const fd = new FormData();
      fd.append('action', 'kovapoint_get_pro_catalog');
      fd.append('nonce', window.kovapoint_config.nonce);

      fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(r => {
          state.proLoading = false;
          if (r.success && r.data && r.data.enabled) {
            state.proCatalog = r.data;
            renderProCatalog();
          }
        })
        .catch(() => {
          state.proLoading = false;
        });
    }

    function getSelectedDiscoObj() {
      const list = (state.proCatalog && state.proCatalog.electricity) || [];
      return list.find(d => d.code === state.elecDisco) || null;
    }

    function calcElectricityFee(amount) {
      const disco = getSelectedDiscoObj();
      if (!disco) return 0;
      const pct = state.proCatalog && state.proCatalog.markup_type === 'percent';
      if (pct) {
        const val = parseFloat(state.proCatalog.markup_value || 0);
        return Math.round(amount * (val / 100) * 100) / 100;
      }
      return parseFloat(state.elecMeterType === 'postpaid' ? (disco.fee_postpaid || 0) : (disco.fee_prepaid || 0));
    }

    function renderProCatalog() {
      if (!state.proCatalog) return;

      // 1. Electricity DisCos
      if (elecDiscosGrid) {
        const discos = state.proCatalog.electricity || [];
        if (!state.elecDisco && discos.length) state.elecDisco = discos[0].code;
        elecDiscosGrid.innerHTML = '';
        discos.forEach(d => {
          const card = document.createElement('div');
          card.className = 'kp-pro-provider-card' + (state.elecDisco === d.code ? ' active' : '');
          card.innerHTML = `<div>${escapeHtml(d.short)}</div><div style="font-size:10px;font-weight:500;color:#64748b;margin-top:2px;">${escapeHtml(d.name)}</div>`;
          card.addEventListener('click', () => {
            state.elecDisco = d.code;
            state.elecVerifiedName = '';
            if (elecVerifiedBox) elecVerifiedBox.style.display = 'none';
            elecDiscosGrid.querySelectorAll('.kp-pro-provider-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
            updateElecFeeSummary();
            updateProActionButton();
          });
          elecDiscosGrid.appendChild(card);
        });
        updateElecFeeSummary();
      }

      // 2. Cable TV Providers
      if (cableProvidersGrid) {
        const cableMap = state.proCatalog.cable_tv || {};
        const brands = Object.values(cableMap);
        if (!state.cableProvider && brands.length) state.cableProvider = brands[0].code;
        cableProvidersGrid.innerHTML = '';
        brands.forEach(b => {
          const card = document.createElement('div');
          card.className = 'kp-pro-provider-card' + (state.cableProvider === b.code ? ' active' : '');
          card.textContent = b.name;
          card.addEventListener('click', () => {
            state.cableProvider = b.code;
            state.cablePlan = null;
            state.cableVerifiedName = '';
            if (cableVerifiedBox) cableVerifiedBox.style.display = 'none';
            cableProvidersGrid.querySelectorAll('.kp-pro-provider-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
            renderCablePlans();
            updateProActionButton();
          });
          cableProvidersGrid.appendChild(card);
        });
        renderCablePlans();
      }

      // 3. Exam PINs
      if (examPlansGrid) {
        const exams = state.proCatalog.exam_pins || [];
        examPlansGrid.innerHTML = '';
        exams.forEach(ex => {
          const card = document.createElement('div');
          card.className = 'kp-plan-card' + (state.examPlan && state.examPlan.id === ex.id ? ' active' : '');
          card.innerHTML = `
            <div>
              <div class="kp-plan-name">${escapeHtml(ex.name)}</div>
              <div class="kp-plan-meta">${escapeHtml(ex.validity)} &bull; ${escapeHtml((ex.brand || '').toUpperCase())}</div>
            </div>
            <div class="kp-plan-price">₦${parseFloat(ex.retail_price).toLocaleString()}</div>
          `;
          card.addEventListener('click', () => {
            examPlansGrid.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
            state.examPlan = ex;
            updateProActionButton();
          });
          examPlansGrid.appendChild(card);
        });
      }

      // 4. Airtime to Cash Networks
      if (a2cNetworksGrid) {
        const a2c = state.proCatalog.airtime_to_cash || { enabled: false, networks: [] };
        const nets = Array.isArray(a2c.networks) ? a2c.networks : [];
        a2cNetworksGrid.innerHTML = '';
        if (!a2c.enabled || !nets.length) {
          if (a2cUnconfigured) a2cUnconfigured.style.display = 'block';
          if (a2cFormFields) a2cFormFields.style.display = 'none';
        } else {
          if (a2cUnconfigured) a2cUnconfigured.style.display = 'none';
          if (a2cFormFields) a2cFormFields.style.display = 'block';
          if (!state.a2cNetwork || !nets.some(n => n.code === state.a2cNetwork)) {
            state.a2cNetwork = nets[0].code;
          }
          nets.forEach(net => {
            const card = document.createElement('div');
            card.className = 'kp-pro-provider-card' + (state.a2cNetwork === net.code ? ' active' : '');
            card.innerHTML = `<div>${escapeHtml(net.name)}</div><div style="font-size:10px;font-weight:700;color:#0f7640;margin-top:2px;">${escapeHtml(net.payout_percent)}% Cash Payout</div>`;
            card.addEventListener('click', () => {
              state.a2cNetwork = net.code;
              a2cNetworksGrid.querySelectorAll('.kp-pro-provider-card').forEach(c => c.classList.remove('active'));
              card.classList.add('active');
              updateA2cDetails();
              updateProActionButton();
            });
            a2cNetworksGrid.appendChild(card);
          });
          updateA2cDetails();
        }
      }

      // 5. Bulk SMS Routes
      if (smsPlansGrid) {
        const smsPlans = state.proCatalog.bulk_sms || [];
        if (!state.smsPlan && smsPlans.length) state.smsPlan = smsPlans[0];
        smsPlansGrid.innerHTML = '';
        smsPlans.forEach(sr => {
          const card = document.createElement('div');
          card.className = 'kp-plan-card' + (state.smsPlan && state.smsPlan.id === sr.id ? ' active' : '');
          card.innerHTML = `<div><div class="kp-plan-name">${escapeHtml(sr.name)}</div><div class="kp-plan-meta">${escapeHtml(sr.validity)}</div></div><div class="kp-plan-price">₦${parseFloat(sr.retail_price).toFixed(2)}</div>`;
          card.addEventListener('click', () => {
            state.smsPlan = sr;
            smsPlansGrid.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
            card.classList.add('active');
            updateSmsSummary();
            updateProActionButton();
          });
          smsPlansGrid.appendChild(card);
        });
        updateSmsSummary();
      }

      // 6. SMM Plans
      renderSmmPlans();

      // 7. Card Printing & Data PIN Plans
      renderVoucherPlans(cardPlansGrid, state.proCatalog.card_printing || [], 'cardPlan', 'cardQty', cardSummaryEl);
      renderVoucherPlans(dpinPlansGrid, state.proCatalog.data_pin || [], 'dpinPlan', 'dpinQty', dpinSummaryEl);

      updateProActionButton();
    }

    function renderVoucherPlans(container, items, stateKey, qtyKey, summaryEl) {
      if (!container) return;
      container.innerHTML = '';
      if (!items.length) {
        container.innerHTML = '<div style="padding:14px;text-align:center;color:#64748b;">No voucher plans available yet.</div>';
        return;
      }
      if (!state[stateKey]) state[stateKey] = items[0];
      items.forEach(vp => {
        const card = document.createElement('div');
        card.className = 'kp-plan-card' + (state[stateKey] && state[stateKey].id === vp.id ? ' active' : '');
        card.innerHTML = `<div><div class="kp-plan-name">${escapeHtml(vp.name)}</div><div class="kp-plan-meta">${escapeHtml((vp.network || 'mtn').toUpperCase())} &bull; ${escapeHtml(vp.validity || 'Instant')}</div></div><div class="kp-plan-price">₦${parseFloat(vp.retail_price).toLocaleString()}</div>`;
        card.addEventListener('click', () => {
          state[stateKey] = vp;
          container.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
          card.classList.add('active');
          updateVoucherSummary(stateKey, qtyKey, summaryEl);
          updateProActionButton();
        });
        container.appendChild(card);
      });
      updateVoucherSummary(stateKey, qtyKey, summaryEl);
    }

    function updateVoucherSummary(stateKey, qtyKey, summaryEl) {
      if (!summaryEl) return;
      const plan = state[stateKey];
      const qty = Math.max(1, Math.min(20, parseInt(state[qtyKey] || 1, 10) || 1));
      if (!plan) { summaryEl.innerHTML = ''; return; }
      const total = Math.round(parseFloat(plan.retail_price) * qty * 100) / 100;
      summaryEl.innerHTML = `<span>${escapeHtml(plan.name)} &times; <strong>${qty}</strong></span><strong style="color:#0f7640;">Total: ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>`;
    }

    function ensureGrowthData() {
      if (!state.userLoggedIn) {
        if (tiersGridEl) tiersGridEl.innerHTML = '<div style="font-size:12px;color:#64748b;">Please sign in to access P2P transfers, tier upgrades, and referrals.</div>';
        return;
      }
      const fd = new FormData();
      fd.append('action', 'kovapoint_get_growth_data');
      fd.append('nonce', window.kovapoint_config.nonce);
      fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(r => {
          if (r.success && r.data) {
            state.growthData = r.data;
            renderGrowthPanel(r.data);
          }
        });
    }

    function updateP2pSummary() {
      if (!p2pFeeSummary || !state.growthData) return;
      const s = state.growthData.settings || {};
      const amt = Math.max(0, parseFloat((p2pAmtInput || {}).value || 0));
      const fee = s.p2p_fee_type === 'percentage' ? Math.round(amt * parseFloat(s.p2p_fee_value || 0)) / 100 : parseFloat(s.p2p_fee_value || 0);
      p2pFeeSummary.innerHTML = `<span>Transfer Fee: <strong>₦${fee.toFixed(2)}</strong></span><strong style="color:#0f7640;">Total Debit: ₦${(amt + fee).toFixed(2)}</strong>`;
    }

    function updateWdSummary() {
      if (!wdFeeSummary || !state.growthData) return;
      const s = state.growthData.settings || {};
      if (!s.wd_enabled) {
        wdFeeSummary.innerHTML = '<span style="color:#b91c1c;">Bank withdrawals are currently paused by admin.</span>';
        return;
      }
      const amt = Math.max(0, parseFloat((wdAmtInput || {}).value || 0));
      const fee = parseFloat(s.wd_fee || 0);
      wdFeeSummary.innerHTML = `<span>Payout Fee: <strong>₦${fee.toFixed(2)}</strong> (Min ₦${Number(s.wd_min || 500).toLocaleString()})</span><strong style="color:#0f7640;">Total Debit: ₦${(amt + fee).toFixed(2)}</strong>`;
    }

    function renderGrowthPanel(gd) {
      updateP2pSummary();
      updateWdSummary();
      if (affUrlInput && gd.affiliate) affUrlInput.value = gd.affiliate.referral_url || '';
      if (affStatsEl && gd.affiliate) {
        affStatsEl.innerHTML = `Referred Users: <strong>${gd.affiliate.referrals || 0}</strong> &bull; Total Earned: <strong>₦${Number(gd.affiliate.total_earned || 0).toLocaleString()}</strong> (${(gd.settings && gd.settings.aff_sale_percent) || 0}% per sale)`;
      }
      if (tiersGridEl) {
        tiersGridEl.innerHTML = (gd.tiers || []).map(t => {
          const isCur = gd.current_tier === t.slug;
          const payableFee = Number(t.payable_fee ?? t.upgrade_fee ?? 0);
          const vatAmt = Number(t.vat_amount || 0);
          const vatBadge = vatAmt > 0
            ? `<div style="font-size:10px;color:#b45309;margin-top:2px;">Includes ₦${vatAmt.toLocaleString(undefined, {minimumFractionDigits:2})} (7.5% VAT)</div>`
            : '';
          return `
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;border:1px solid ${isCur ? '#10b981' : '#e2e8f0'};border-radius:10px;padding:10px 12px;">
              <div>
                <div style="font-weight:700;color:#0f172a;font-size:13px;">${escapeHtml(t.name)} <span style="color:#0f7640;">(-${t.discount_percent}% Retail)</span></div>
                <div style="font-size:11px;color:#64748b;">${escapeHtml(t.description || '')}</div>
                ${vatBadge}
              </div>
              ${isCur
                ? '<span style="font-size:11px;font-weight:700;color:#0f7640;">Active Tier &#10003;</span>'
                : `<button type="button" class="kp-fund-pill-btn kp-upgrade-tier-btn" data-tier-slug="${escapeHtml(t.slug)}" data-tier-name="${escapeHtml(t.name)}" data-tier-fee="${payableFee}">Upgrade ₦${payableFee.toLocaleString()}</button>`}
            </div>
          `;
        }).join('');
      }
      if (wdHistoryEl) {
        const wds = Array.isArray(gd.withdrawals) ? gd.withdrawals : [];
        wdHistoryEl.innerHTML = wds.length ? wds.map(w => {
          const col = w.status === 'paid' ? '#0f7640' : (w.status === 'rejected' ? '#b91c1c' : '#b45309');
          return `<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:12px;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;background:#f8fafc;">
            <div><strong>₦${Number(w.amount).toLocaleString()}</strong> to ${escapeHtml(w.bank_name)} (${escapeHtml(w.account_number)})<br><span style="font-size:11px;color:#64748b;">${escapeHtml(w.date)}${w.admin_note ? ' &bull; ' + escapeHtml(w.admin_note) : ''}</span></div>
            <span style="font-weight:700;text-transform:uppercase;color:${col};">${escapeHtml(w.status)}</span>
          </div>`;
        }).join('') : '<div style="font-size:12px;color:#64748b;">No withdrawal requests yet.</div>';
      }
    }

    function getSmsMetrics() {
      const phones = String(state.smsRecipients || '').split(/[\s,;]+/).map(s => s.trim()).filter(Boolean);
      const chars = String(state.smsMessage || '').length;
      const pages = Math.max(1, Math.ceil(chars / 160));
      const units = phones.length * pages;
      const unitRate = state.smsPlan ? parseFloat(state.smsPlan.retail_price || 0) : 0;
      const total = Math.round(units * unitRate * 100) / 100;
      return { count: phones.length, chars, pages, units, total };
    }

    function updateSmsSummary() {
      if (!smsSummaryEl) return;
      const m = getSmsMetrics();
      smsSummaryEl.innerHTML = `<span>Recipients: <strong>${m.count}</strong> &bull; Chars: <strong>${m.chars}</strong> (${m.pages} page${m.pages > 1 ? 's' : ''})</span><strong style="color:#0f7640;">Total: ₦${m.total.toFixed(2)}</strong>`;
    }

    function renderSmmPlans() {
      if (!smmPlansGrid || !state.proCatalog) return;
      const all = state.proCatalog.smm || [];
      let list = state.smmPlatform === 'all' ? all : all.filter(i => i.platform === state.smmPlatform);
      const q = (state.smmSearch || '').trim().toLowerCase();
      if (q) {
        list = list.filter(i =>
          String(i.name || '').toLowerCase().includes(q)
          || String(i.platform || '').toLowerCase().includes(q)
          || String(i.id || '').toLowerCase().includes(q)
        );
      }
      smmPlansGrid.innerHTML = '';
      if (!list.length) {
        smmPlansGrid.innerHTML = '<div style="padding:16px;text-align:center;color:#64748b;">No matching Refill &amp; Non-Drop SMM plans found.</div>';
        updateSmmSummary();
        return;
      }
      list.forEach(sm => {
        const perK = Math.round(parseFloat(sm.retail_price) * 1000 * 100) / 100;
        const badge = sm.guarantee_badge || sm.validity || 'Refill';
        const minQ = parseInt(sm.min || 100, 10);
        const maxQ = parseInt(sm.max || 100000, 10);
        const card = document.createElement('div');
        card.className = 'kp-plan-card' + (state.smmPlan && String(state.smmPlan.id) === String(sm.id) ? ' active' : '');
        card.innerHTML = `<div><div class="kp-plan-name">${escapeHtml(sm.name)}</div><div class="kp-plan-meta">${escapeHtml((sm.platform || 'social').toUpperCase())} &bull; ${escapeHtml(badge)} &bull; ${minQ.toLocaleString()}–${maxQ.toLocaleString()}</div></div><div class="kp-plan-price">₦${perK.toLocaleString()}/1k</div>`;
        card.addEventListener('click', () => {
          state.smmPlan = sm;
          if (smmQtyInput) {
            smmQtyInput.min = String(minQ);
            smmQtyInput.max = String(maxQ);
            if (state.smmQty < minQ || state.smmQty > maxQ) {
              state.smmQty = Math.min(maxQ, Math.max(minQ, 1000));
              smmQtyInput.value = String(state.smmQty);
            }
          }
          smmPlansGrid.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
          card.classList.add('active');
          updateSmmSummary();
          updateProActionButton();
        });
        smmPlansGrid.appendChild(card);
      });
      updateSmmSummary();
    }

    function updateSmmSummary() {
      if (!smmSummaryEl) return;
      const minQ = state.smmPlan && state.smmPlan.min ? parseInt(state.smmPlan.min, 10) : 100;
      const qty = Math.max(minQ, parseInt(state.smmQty || 0, 10) || 0);
      const rate = state.smmPlan ? parseFloat(state.smmPlan.retail_price || 0) : 0;
      const total = Math.round(qty * rate * 100) / 100;
      smmSummaryEl.innerHTML = `<span>Quantity: <strong>${qty.toLocaleString()}</strong> &bull; Rate: <strong>₦${rate.toFixed(2)}/unit</strong></span><strong style="color:#0f7640;">Total: ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>`;
    }

    function ensureMarketplace(slug, forceRefresh = false) {
      if (!mpListingsGrid) return;
      if (!forceRefresh && state.mpCache[slug]) {
        renderMarketplaceListings(state.mpCache[slug]);
        renderMarketplaceOrders(state.mpCache[slug].orders || []);
        return;
      }
      mpListingsGrid.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;">Loading verified escrow listings...</div>';
      const fd = new FormData();
      fd.append('action', 'kovapoint_get_marketplace');
      fd.append('slug', slug);
      fd.append('nonce', window.kovapoint_config.nonce);
      fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(r => {
          if (r.success && r.data) {
            state.mpCache[slug] = r.data;
            renderMarketplaceListings(r.data);
            renderMarketplaceOrders(r.data.orders || []);
          }
        })
        .catch(() => {
          mpListingsGrid.innerHTML = '<div style="padding:20px;text-align:center;color:#b91c1c;">Unable to load marketplace listings right now.</div>';
        });
    }

    function renderMarketplaceOrders(orders) {
      if (!mpOrdersList) return;
      if (!Array.isArray(orders) || !orders.length) {
        mpOrdersList.innerHTML = '<div style="font-size:12px;color:#64748b;padding:8px 0;">You have no local site escrow orders yet.</div>';
        return;
      }
      mpOrdersList.innerHTML = orders.map(o => {
        const badgeColor = o.status === 'completed' ? '#0f7640' : (o.status === 'disputed' ? '#b91c1c' : '#4338ca');
        let actionsHtml = '';
        if (o.role === 'seller' && o.status === 'funded') {
          actionsHtml = `<button type="button" class="kp-fund-pill-btn kp-mp-deliver-btn" data-order-id="${o.id}" style="background:#0f7640;">Deliver Access &rarr;</button>`;
        } else if (o.role === 'buyer' && o.status === 'delivered') {
          actionsHtml = `
            <button type="button" class="kp-fund-pill-btn kp-mp-confirm-btn" data-order-id="${o.id}" style="background:#0f7640;">Confirm &amp; Release</button>
            <button type="button" class="kp-chip kp-mp-dispute-btn" data-order-id="${o.id}" style="color:#b91c1c;border-color:#fca5a5;">Dispute</button>
          `;
        } else if (o.role === 'buyer' && o.status === 'funded') {
          actionsHtml = `<button type="button" class="kp-chip kp-mp-dispute-btn" data-order-id="${o.id}" style="color:#b91c1c;border-color:#fca5a5;">Open Dispute</button>`;
        }
        return `
          <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:12px;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
              <div>
                <strong>${escapeHtml(o.listing_title)}</strong>
                <span style="color:#64748b;"> (${escapeHtml(o.order_number)} &bull; ${o.role === 'buyer' ? 'Bought' : 'Sold'})</span>
              </div>
              <span style="font-weight:700;text-transform:uppercase;font-size:10px;color:${badgeColor};">${escapeHtml(o.status)}</span>
            </div>
            <div style="color:#475569;margin-top:4px;">Total: <strong>₦${Number(o.total_charged).toLocaleString()}</strong>${o.role === 'seller' ? ` &bull; Payout: <strong>₦${Number(o.seller_payout).toLocaleString()}</strong>` : ''}</div>
            ${o.delivery_payload ? `<div style="margin-top:6px;padding:8px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-family:monospace;font-size:11px;"><strong>Delivery Payload:</strong> ${escapeHtml(o.delivery_payload)}${o.delivery_notes ? `<br><span>Notes: ${escapeHtml(o.delivery_notes)}</span>` : ''}</div>` : ''}
            ${actionsHtml ? `<div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">${actionsHtml}</div>` : ''}
          </div>
        `;
      }).join('');
    }

    function renderMarketplaceListings(mpData) {
      if (!mpListingsGrid) return;
      const q = String(state.mpQuery || '').toLowerCase();
      const rows = (mpData.listings || []).filter(item => {
        const origin = item.origin || 'network';
        if (state.mpOrigin !== 'all' && origin !== state.mpOrigin) return false;
        if (!q) return true;
        return String(item.title || '').toLowerCase().includes(q) || String(item.summary || '').toLowerCase().includes(q);
      });
      if (!rows.length) {
        mpListingsGrid.innerHTML = `<div style="padding:22px;text-align:center;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;font-size:13px;">No listings match this filter yet. Use <strong>+ Sell Item</strong> to publish onto your site or switch source filters.</div>`;
        return;
      }
      mpListingsGrid.innerHTML = rows.map(item => {
        const isNet = (item.origin || 'network') === 'network';
        const badgeStyle = isNet ? 'color:#4338ca;' : 'color:#0f7640;';
        const badgeText = isNet ? 'Verified Network Escrow' : 'Local Site Escrow';
        let ctaHtml = '';
        if (isNet) {
          ctaHtml = `<button type="button" class="kp-fund-pill-btn kp-mp-buy-net-btn" data-listing-id="${item.id}" style="background:#4338ca;">Buy via Network Escrow &rarr;</button>`;
        } else if (item.is_owner) {
          ctaHtml = `
            <button type="button" class="kp-chip kp-mp-edit-own-btn" data-listing-id="${item.id}" data-title="${escapeHtml(item.title)}" data-price="${Number(item.price || 0)}" style="border-radius:8px;margin-right:4px;">Edit</button>
            <button type="button" class="kp-chip kp-mp-delete-own-btn" data-listing-id="${item.id}" style="color:#b91c1c;border-color:#fca5a5;border-radius:8px;">Delete</button>
          `;
        } else {
          const gws = Array.isArray(mpData.enabled_gateways) ? mpData.enabled_gateways : [];
          const gwBtn = gws.length ? `<button type="button" class="kp-chip kp-mp-buy-gw-btn" data-listing-id="${item.id}" data-gateway="${escapeHtml(gws[0])}" style="border-radius:8px;margin-left:4px;">Pay via ${escapeHtml(gws[0].toUpperCase())}</button>` : '';
          ctaHtml = `<button type="button" class="kp-fund-pill-btn kp-mp-buy-local-btn" data-listing-id="${item.id}" data-title="${escapeHtml(item.title)}" data-total="${Number(item.total_cost || item.price)}" data-seller="${escapeHtml(item.seller_name || 'Merchant')}">Buy with Wallet &rarr;</button>${gwBtn}`;
        }
        return `
          <div style="border:1px solid #e2e8f0;border-radius:12px;padding:14px;background:#ffffff;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
            <div style="flex:1;min-width:200px;">
              <div style="font-size:10px;font-weight:700;text-transform:uppercase;${badgeStyle}">${escapeHtml((item.category && item.category.name) || item.listing_type || 'Asset')} &bull; ${badgeText}</div>
              <div style="font-size:14px;font-weight:700;color:#0f172a;">${escapeHtml(item.title)}</div>
              <div style="font-size:12px;color:#64748b;margin-top:2px;">${escapeHtml(item.summary || '')}</div>
              <div style="font-size:11px;color:#475569;margin-top:4px;">Seller: <strong>${escapeHtml(item.seller_name || 'Verified')}</strong> &bull; Fee: ₦${Number(item.buyer_fee || 0).toLocaleString()}</div>
            </div>
            <div style="text-align:right;flex-shrink:0;">
              <div style="font-size:16px;font-weight:800;color:#0f7640;margin-bottom:6px;">₦${Number(item.total_cost || item.price).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
              ${ctaHtml}
            </div>
          </div>
        `;
      }).join('');
    }

    function getSelectedA2cNet() {
      const a2c = (state.proCatalog && state.proCatalog.airtime_to_cash) || {};
      const nets = Array.isArray(a2c.networks) ? a2c.networks : [];
      return nets.find(n => n.code === state.a2cNetwork) || null;
    }

    function updateA2cDetails() {
      const net = getSelectedA2cNet();
      if (!net) return;
      const amt = Math.max(0, parseFloat(state.a2cAmount || 0));
      const payout = Math.round(amt * (parseFloat(net.payout_percent) / 100) * 100) / 100;
      if (a2cLimitsEl) {
        a2cLimitsEl.textContent = `Min: ₦${Number(net.min_amount).toLocaleString()} | Max: ₦${Number(net.max_amount).toLocaleString()}`;
      }
      if (a2cAmountInput) {
        a2cAmountInput.min = net.min_amount;
        a2cAmountInput.max = net.max_amount;
      }
      if (a2cPayoutSummary) {
        a2cPayoutSummary.innerHTML = `<span>Airtime: <strong>₦${amt.toLocaleString()}</strong> &bull; Payout Rate: <strong>${net.payout_percent}%</strong></span><strong style="color:#0f7640;">Wallet Credit: +₦${payout.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>`;
      }
      if (a2cInstructions && net.receiver_number) {
        a2cInstructions.style.display = 'block';
        if (a2cNetPill) a2cNetPill.textContent = net.service_label || net.name;
        if (a2cReceiverNum) a2cReceiverNum.textContent = net.receiver_number;
        const rawAmt = amt > 0 ? Math.round(amt) : net.min_amount;
        const ussd = String(net.ussd_template || '*321*{RECEIVER}*{AMOUNT}*PIN#')
          .replace('{RECEIVER}', net.receiver_number)
          .replace('{AMOUNT}', String(rawAmt));
        if (a2cUssdCode) a2cUssdCode.textContent = ussd;
      }
    }

    function renderCablePlans() {
      if (!cablePlansGrid || !state.proCatalog) return;
      const brandObj = (state.proCatalog.cable_tv || {})[state.cableProvider];
      const plans = (brandObj && brandObj.plans) || [];
      cablePlansGrid.innerHTML = '';
      if (!plans.length) {
        cablePlansGrid.innerHTML = '<div style="padding:18px;text-align:center;color:#64748b;">No active bouquets found.</div>';
        return;
      }
      plans.forEach(p => {
        const card = document.createElement('div');
        card.className = 'kp-plan-card' + (state.cablePlan && state.cablePlan.id === p.id ? ' active' : '');
        card.innerHTML = `
          <div>
            <div class="kp-plan-name">${escapeHtml(p.name)}</div>
            <div class="kp-plan-meta">${escapeHtml(p.validity || 'Monthly')}</div>
          </div>
          <div class="kp-plan-price">₦${parseFloat(p.retail_price).toLocaleString()}</div>
        `;
        card.addEventListener('click', () => {
          cablePlansGrid.querySelectorAll('.kp-plan-card').forEach(c => c.classList.remove('active'));
          card.classList.add('active');
          state.cablePlan = p;
          updateProActionButton();
        });
        cablePlansGrid.appendChild(card);
      });
    }

    function updateElecFeeSummary() {
      if (!elecFeeSummary) return;
      const amt = parseFloat(state.elecAmount || 0);
      const fee = calcElectricityFee(amt);
      const total = Math.max(0, amt + fee);
      elecFeeSummary.innerHTML = `<span>Token: <strong>₦${amt.toLocaleString()}</strong> &bull; Service Fee: <strong>₦${fee.toFixed(2)}</strong></span><strong style="color:#0f7640;">Total: ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>`;
    }

    function verifyProRecipient(type, provider, accountNo, btn, outBox, onSuccess) {
      if (!accountNo || accountNo.length < 5) {
        outBox.className = 'kp-verified-badge err';
        outBox.textContent = 'Please enter at least 5 characters before verifying.';
        outBox.style.display = 'block';
        return;
      }
      const origLabel = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Verifying...';
      outBox.style.display = 'none';

      const fd = new FormData();
      fd.append('action', 'kovapoint_verify_customer');
      fd.append('service_type', type);
      fd.append('provider', provider);
      fd.append('account_number', accountNo);
      if (type === 'electricity') fd.append('meter_type', state.elecMeterType);
      fd.append('nonce', window.kovapoint_config.nonce);

      fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(r => {
          btn.disabled = false;
          btn.textContent = origLabel;
          if (r.success && r.data) {
            outBox.className = 'kp-verified-badge ok';
            const addr = r.data.address ? ` — ${escapeHtml(r.data.address)}` : '';
            outBox.innerHTML = `&#10003; Verified: <strong>${escapeHtml(r.data.customer_name)}</strong>${addr}`;
            outBox.style.display = 'block';
            onSuccess(r.data.customer_name);
          } else {
            outBox.className = 'kp-verified-badge err';
            outBox.textContent = (r.data && r.data.message) ? r.data.message : 'Verification failed.';
            outBox.style.display = 'block';
            onSuccess('');
          }
        })
        .catch(() => {
          btn.disabled = false;
          btn.textContent = origLabel;
          outBox.className = 'kp-verified-badge err';
          outBox.textContent = 'Network error during verification.';
          outBox.style.display = 'block';
          onSuccess('');
        });
    }

    if (meterTypeChips.length) {
      meterTypeChips.forEach(chip => {
        chip.addEventListener('click', function () {
          meterTypeChips.forEach(c => c.classList.remove('active'));
          this.classList.add('active');
          state.elecMeterType = this.dataset.meterType || 'prepaid';
          state.elecVerifiedName = '';
          if (elecVerifiedBox) elecVerifiedBox.style.display = 'none';
          updateElecFeeSummary();
          updateProActionButton();
        });
      });
    }

    if (elecMeterInput) {
      elecMeterInput.addEventListener('input', function () {
        state.elecMeter = this.value.trim();
        state.elecVerifiedName = '';
        if (elecVerifiedBox) elecVerifiedBox.style.display = 'none';
        updateProActionButton();
      });
    }

    if (elecVerifyBtn) {
      elecVerifyBtn.addEventListener('click', function () {
        verifyProRecipient('electricity', state.elecDisco, state.elecMeter, elecVerifyBtn, elecVerifiedBox, name => {
          state.elecVerifiedName = name || '';
          updateProActionButton();
        });
      });
    }

    if (elecPresetBtns.length) {
      elecPresetBtns.forEach(btn => {
        btn.addEventListener('click', function () {
          elecPresetBtns.forEach(b => b.classList.remove('active'));
          this.classList.add('active');
          state.elecAmount = parseFloat(this.dataset.amount);
          if (elecAmountInput) elecAmountInput.value = state.elecAmount;
          updateElecFeeSummary();
          updateProActionButton();
        });
      });
    }

    if (elecAmountInput) {
      elecAmountInput.addEventListener('input', function () {
        state.elecAmount = parseFloat(this.value) || 0;
        elecPresetBtns.forEach(b => b.classList.remove('active'));
        updateElecFeeSummary();
        updateProActionButton();
      });
    }

    if (cableIucInput) {
      cableIucInput.addEventListener('input', function () {
        state.cableIuc = this.value.trim();
        state.cableVerifiedName = '';
        if (cableVerifiedBox) cableVerifiedBox.style.display = 'none';
        updateProActionButton();
      });
    }

    if (cableVerifyBtn) {
      cableVerifyBtn.addEventListener('click', function () {
        verifyProRecipient('cable', state.cableProvider, state.cableIuc, cableVerifyBtn, cableVerifiedBox, name => {
          state.cableVerifiedName = name || '';
          updateProActionButton();
        });
      });
    }

    if (examQtySelect) {
      examQtySelect.addEventListener('change', function () {
        state.examQty = Math.max(1, parseInt(this.value, 10) || 1);
        updateProActionButton();
      });
    }

    if (examRecipientInput) {
      examRecipientInput.addEventListener('input', function () {
        state.examRecipient = this.value.trim();
        updateProActionButton();
      });
    }

    if (a2cPresetBtns.length) {
      a2cPresetBtns.forEach(btn => {
        btn.addEventListener('click', function () {
          a2cPresetBtns.forEach(b => b.classList.remove('active'));
          this.classList.add('active');
          state.a2cAmount = parseFloat(this.dataset.amount) || 0;
          if (a2cAmountInput) a2cAmountInput.value = state.a2cAmount;
          updateA2cDetails();
          updateProActionButton();
        });
      });
    }

    if (a2cAmountInput) {
      a2cAmountInput.addEventListener('input', function () {
        state.a2cAmount = parseFloat(this.value) || 0;
        a2cPresetBtns.forEach(b => b.classList.remove('active'));
        updateA2cDetails();
        updateProActionButton();
      });
    }

    if (a2cSenderInput) {
      a2cSenderInput.addEventListener('input', function () {
        state.a2cSender = this.value.replace(/\D/g, '');
        this.value = state.a2cSender;
        updateProActionButton();
      });
    }

    if (a2cNoteInput) {
      a2cNoteInput.addEventListener('input', function () {
        state.a2cNote = this.value.trim();
      });
    }

    [
      [a2cCopyNumBtn, () => a2cReceiverNum ? a2cReceiverNum.textContent : ''],
      [a2cCopyUssdBtn, () => a2cUssdCode ? a2cUssdCode.textContent : ''],
    ].forEach(([btn, getter]) => {
      if (btn) {
        btn.addEventListener('click', function () {
          const val = getter();
          if (navigator.clipboard && val) {
            navigator.clipboard.writeText(val);
            btn.textContent = 'Copied!';
            setTimeout(() => { btn.textContent = 'Copy'; }, 1500);
          }
        });
      }
    });

    if (smsSenderInput) {
      smsSenderInput.addEventListener('input', function () {
        state.smsSender = this.value.trim();
        updateProActionButton();
      });
    }
    if (smsRecipientsInput) {
      smsRecipientsInput.addEventListener('input', function () {
        state.smsRecipients = this.value;
        updateSmsSummary();
        updateProActionButton();
      });
    }
    if (smsMessageInput) {
      smsMessageInput.addEventListener('input', function () {
        state.smsMessage = this.value;
        updateSmsSummary();
        updateProActionButton();
      });
    }
    smmPlatformChips.forEach(ch => {
      ch.addEventListener('click', function () {
        smmPlatformChips.forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        state.smmPlatform = this.dataset.smmPlatform || 'all';
        renderSmmPlans();
      });
    });
    if (smmSearchInput) {
      smmSearchInput.addEventListener('input', function () {
        state.smmSearch = this.value;
        renderSmmPlans();
      });
    }

    if (smmLinkInput) {
      smmLinkInput.addEventListener('input', function () {
        state.smmLink = this.value.trim();
        updateProActionButton();
      });
    }
    if (smmQtyInput) {
      smmQtyInput.addEventListener('input', function () {
        state.smmQty = parseInt(this.value, 10) || 0;
        updateSmmSummary();
        updateProActionButton();
      });
    }
    mpSlugChips.forEach(ch => {
      ch.addEventListener('click', function () {
        mpSlugChips.forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        state.mpSlug = this.dataset.mpSlug || 'assethub';
        ensureMarketplace(state.mpSlug);
      });
    });
    mpOriginChips.forEach(ch => {
      ch.addEventListener('click', function () {
        mpOriginChips.forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        state.mpOrigin = this.dataset.mpOrigin || 'all';
        if (state.mpCache[state.mpSlug]) renderMarketplaceListings(state.mpCache[state.mpSlug]);
      });
    });
    if (mpSearchInput) {
      mpSearchInput.addEventListener('input', function () {
        state.mpQuery = this.value.trim();
        if (state.mpCache[state.mpSlug]) renderMarketplaceListings(state.mpCache[state.mpSlug]);
      });
    }
    if (mpToggleSellBtn && mpSubmitPanel) {
      mpToggleSellBtn.addEventListener('click', function () {
        if (!state.userLoggedIn) {
          window.location.href = window.kovapoint_config.login_url;
          return;
        }
        mpSubmitPanel.style.display = mpSubmitPanel.style.display === 'none' ? 'block' : 'none';
      });
    }
    if (mpToggleOrdersBtn && mpOrdersPanel) {
      mpToggleOrdersBtn.addEventListener('click', function () {
        if (!state.userLoggedIn) {
          window.location.href = window.kovapoint_config.login_url;
          return;
        }
        mpOrdersPanel.style.display = mpOrdersPanel.style.display === 'none' ? 'block' : 'none';
        ensureMarketplace(state.mpSlug, true);
      });
    }
    if (mpSubmitBtn) {
      mpSubmitBtn.addEventListener('click', function () {
        const fd = new FormData();
        const slugVal = (terminal.querySelector('#kp-mp-new-slug') || {}).value || state.mpSlug;
        fd.append('action', 'kovapoint_mp_submit_listing');
        fd.append('nonce', window.kovapoint_config.nonce);
        fd.append('marketplace_slug', slugVal);
        fd.append('title', (terminal.querySelector('#kp-mp-new-title') || {}).value || '');
        fd.append('category_name', (terminal.querySelector('#kp-mp-new-category') || {}).value || 'General');
        fd.append('price', (terminal.querySelector('#kp-mp-new-price') || {}).value || '0');
        fd.append('delivery_method', (terminal.querySelector('#kp-mp-new-delivery') || {}).value || 'manual_transfer');
        fd.append('summary', (terminal.querySelector('#kp-mp-new-summary') || {}).value || '');
        fd.append('description', (terminal.querySelector('#kp-mp-new-desc') || {}).value || '');
        fd.append('vault_payload', (terminal.querySelector('#kp-mp-new-vault') || {}).value || '');
        mpSubmitBtn.disabled = true;
        fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
          .then(r => r.json())
          .then(r => {
            mpSubmitBtn.disabled = false;
            if (r.success && r.data) {
              if (mpSubmitStatus) mpSubmitStatus.textContent = r.data.message || 'Published!';
              if (r.data.marketplace_data) {
                state.mpCache[slugVal] = r.data.marketplace_data;
                if (state.mpSlug === slugVal) renderMarketplaceListings(r.data.marketplace_data);
              }
              ['#kp-mp-new-title', '#kp-mp-new-summary', '#kp-mp-new-desc', '#kp-mp-new-vault'].forEach(sel => {
                const el = terminal.querySelector(sel);
                if (el) el.value = '';
              });
            } else {
              if (mpSubmitStatus) mpSubmitStatus.textContent = (r.data && r.data.message) || 'Could not publish listing.';
            }
          })
          .catch(() => { mpSubmitBtn.disabled = false; });
      });
    }
    if (mpListingsGrid) {
      mpListingsGrid.addEventListener('click', function (ev) {
        const editOwnBtn = ev.target.closest('.kp-mp-edit-own-btn');
        if (editOwnBtn) {
          const lid = editOwnBtn.dataset.listingId;
          const nextTitle = window.prompt('Update listing title:', editOwnBtn.dataset.title || '');
          if (!nextTitle) return;
          const nextPrice = window.prompt('Update price (NGN):', editOwnBtn.dataset.price || '');
          if (!nextPrice) return;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_update_listing');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('listing_id', lid);
          fd.append('title', nextTitle);
          fd.append('price', nextPrice);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              if (r.success && r.data && r.data.marketplace_data) {
                state.mpCache[state.mpSlug] = r.data.marketplace_data;
                renderMarketplaceListings(r.data.marketplace_data);
              }
              if (r.data && r.data.message) window.alert(r.data.message);
            });
          return;
        }
        const delOwnBtn = ev.target.closest('.kp-mp-delete-own-btn');
        if (delOwnBtn) {
          if (!window.confirm('Delete this listing?')) return;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_delete_listing');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('listing_id', delOwnBtn.dataset.listingId);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => {
              if (r.success && r.data && r.data.marketplace_data) {
                state.mpCache[state.mpSlug] = r.data.marketplace_data;
                renderMarketplaceListings(r.data.marketplace_data);
              }
              if (r.data && r.data.message) window.alert(r.data.message);
            });
          return;
        }
        const localBtn = ev.target.closest('.kp-mp-buy-local-btn');
        if (localBtn) {
          if (!state.userLoggedIn) { window.location.href = window.kovapoint_config.login_url; return; }
          const lid = localBtn.dataset.listingId;
          const total = parseFloat(localBtn.dataset.total || '0');
          const title = localBtn.dataset.title || 'Marketplace Listing';
          const seller = localBtn.dataset.seller || 'Site Seller';
          document.dispatchEvent(new CustomEvent('kovapoint:entRequestAuth', {
            detail: {
              title: title,
              chargeAmount: total,
              recipientLabel: `Escrow Seller: ${seller}`,
              onInsufficient: (bal) => {
                if (proInsufficientBanner && proInsufficientText) {
                  proInsufficientText.textContent = `Insufficient wallet balance: need ₦${total.toFixed(2)}, available ₦${bal.toFixed(2)}.`;
                  proInsufficientBanner.style.display = 'block';
                }
              },
              onPin: (pin, ui) => {
                ui.setBusy('Securing in Escrow...');
                const fd = new FormData();
                fd.append('action', 'kovapoint_mp_buy_local');
                fd.append('nonce', window.kovapoint_config.nonce);
                fd.append('listing_id', lid);
                fd.append('pin', pin);
                fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
                  .then(r => r.json())
                  .then(res => {
                    ui.reset('Authorize & Pay');
                    if (res.success && res.data) {
                      ui.closeSuccess(res.data);
                      if (res.data.orders) renderMarketplaceOrders(res.data.orders);
                      if (mpOrdersPanel) mpOrdersPanel.style.display = 'block';
                    } else {
                      ui.showError((res.data && res.data.message) || 'Could not authorize escrow payment.');
                    }
                  })
                  .catch(() => { ui.reset('Authorize & Pay'); ui.showError('Connection error.'); });
              }
            }
          }));
          return;
        }
        const netBtn = ev.target.closest('.kp-mp-buy-net-btn');
        if (netBtn) {
          if (!state.userLoggedIn) { window.location.href = window.kovapoint_config.login_url; return; }
          netBtn.disabled = true;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_network_intent');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('slug', state.mpSlug);
          fd.append('listing_id', netBtn.dataset.listingId || '0');
          fd.append('return_url', window.location.href);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
              netBtn.disabled = false;
              if (res.success && res.data && res.data.checkout_url) {
                window.open(res.data.checkout_url, '_blank', 'noopener');
              } else {
                alert((res.data && res.data.message) || 'Unable to launch KovaPoint Network Escrow checkout.');
              }
            })
            .catch(() => { netBtn.disabled = false; });
          return;
        }
        const gwBtn = ev.target.closest('.kp-mp-buy-gw-btn');
        if (gwBtn) {
          if (!state.userLoggedIn) { window.location.href = window.kovapoint_config.login_url; return; }
          gwBtn.disabled = true;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_buy_gateway');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('listing_id', gwBtn.dataset.listingId || '0');
          fd.append('gateway', gwBtn.dataset.gateway || '');
          fd.append('return_url', window.location.href);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
              gwBtn.disabled = false;
              if (res.success && res.data && res.data.checkout_url) {
                window.location.href = res.data.checkout_url;
              } else {
                alert((res.data && res.data.message) || 'Gateway checkout initialization failed.');
              }
            })
            .catch(() => { gwBtn.disabled = false; });
        }
      });
    }

    if (cardQtyInput) {
      cardQtyInput.addEventListener('input', function () {
        state.cardQty = Math.max(1, Math.min(20, parseInt(this.value, 10) || 1));
        updateVoucherSummary('cardPlan', 'cardQty', cardSummaryEl);
        updateProActionButton();
      });
    }
    if (cardBizInput) {
      cardBizInput.addEventListener('input', function () { state.cardBiz = this.value.trim(); });
    }
    if (dpinQtyInput) {
      dpinQtyInput.addEventListener('input', function () {
        state.dpinQty = Math.max(1, Math.min(20, parseInt(this.value, 10) || 1));
        updateVoucherSummary('dpinPlan', 'dpinQty', dpinSummaryEl);
        updateProActionButton();
      });
    }
    if (dpinBizInput) {
      dpinBizInput.addEventListener('input', function () { state.dpinBiz = this.value.trim(); });
    }
    if (p2pAmtInput) {
      p2pAmtInput.addEventListener('input', updateP2pSummary);
    }
    if (p2pLookupBtn) {
      p2pLookupBtn.addEventListener('click', function () {
        const ident = (p2pIdentInput || {}).value || '';
        if (!ident.trim()) return;
        const fd = new FormData();
        fd.append('action', 'kovapoint_p2p_lookup');
        fd.append('nonce', window.kovapoint_config.nonce);
        fd.append('identifier', ident.trim());
        fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (res.success && res.data) {
              state.p2pRecipient = res.data;
              if (p2pRecBadge) {
                p2pRecBadge.textContent = `Verified Recipient: ${res.data.display_name} (@${res.data.login})`;
                p2pRecBadge.style.display = 'block';
              }
            } else {
              state.p2pRecipient = null;
              if (p2pRecBadge) {
                p2pRecBadge.textContent = (res.data && res.data.message) || 'Recipient not found.';
                p2pRecBadge.style.display = 'block';
              }
            }
          });
      });
    }
    if (p2pSendBtn) {
      p2pSendBtn.addEventListener('click', function () {
        const ident = String((p2pIdentInput || {}).value || '').trim();
        const amt = parseFloat((p2pAmtInput || {}).value || '0');
        const gd = state.growthData || {};
        const s = gd.settings || {};
        const fee = s.p2p_fee_type === 'percentage' ? Math.round(amt * parseFloat(s.p2p_fee_value || 0)) / 100 : parseFloat(s.p2p_fee_value || 20);
        const total = amt + fee;
        if (!ident || amt < 50) { alert('Enter recipient username/email and valid amount.'); return; }
        document.dispatchEvent(new CustomEvent('kovapoint:entRequestAuth', {
          detail: {
            title: `Wallet Transfer (₦${amt.toLocaleString()})`,
            chargeAmount: total,
            recipientLabel: ident,
            onInsufficient: (bal) => alert(`Insufficient balance: need ₦${total.toFixed(2)}, available ₦${bal.toFixed(2)}.`),
            onPin: (pin, ui) => {
              ui.setBusy('Sending Funds...');
              const fd = new FormData();
              fd.append('action', 'kovapoint_p2p_transfer');
              fd.append('nonce', window.kovapoint_config.nonce);
              fd.append('identifier', ident);
              fd.append('amount', amt);
              fd.append('pin', pin);
              fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                  ui.reset('Authorize & Pay');
                  if (res.success && res.data) ui.closeSuccess(res.data);
                  else ui.showError((res.data && res.data.message) || 'Transfer failed.');
                })
                .catch(() => { ui.reset('Authorize & Pay'); ui.showError('Connection error.'); });
            }
          }
        }));
      });
    }
    if (tiersGridEl) {
      tiersGridEl.addEventListener('click', function (ev) {
        const btn = ev.target.closest('.kp-upgrade-tier-btn');
        if (!btn) return;
        const slug = btn.dataset.tierSlug;
        const name = btn.dataset.tierName;
        const fee = parseFloat(btn.dataset.tierFee || '0');
        document.dispatchEvent(new CustomEvent('kovapoint:entRequestAuth', {
          detail: {
            title: `Upgrade to ${name}`,
            chargeAmount: fee,
            recipientLabel: 'Membership Upgrade',
            onInsufficient: (bal) => alert(`Insufficient balance: need ₦${fee.toFixed(2)}, available ₦${bal.toFixed(2)}.`),
            onPin: (pin, ui) => {
              ui.setBusy('Upgrading Tier...');
              const fd = new FormData();
              fd.append('action', 'kovapoint_upgrade_reseller_tier');
              fd.append('nonce', window.kovapoint_config.nonce);
              fd.append('tier_slug', slug);
              fd.append('pin', pin);
              fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                  ui.reset('Authorize & Pay');
                  if (res.success && res.data) {
                    ui.closeSuccess(res.data);
                    ensureGrowthData();
                  } else {
                    ui.showError((res.data && res.data.message) || 'Upgrade failed.');
                  }
                })
                .catch(() => { ui.reset('Authorize & Pay'); ui.showError('Connection error.'); });
            }
          }
        }));
      });
    }
    if (affCopyBtn && affUrlInput) {
      affCopyBtn.addEventListener('click', function () {
        if (navigator.clipboard && affUrlInput.value) {
          navigator.clipboard.writeText(affUrlInput.value);
          affCopyBtn.textContent = 'Copied!';
          setTimeout(() => { affCopyBtn.textContent = 'Copy Link'; }, 1500);
        }
      });
    }
    if (wdAmtInput) wdAmtInput.addEventListener('input', updateWdSummary);
    if (wdBtn) {
      wdBtn.addEventListener('click', function () {
        const bank = String((wdBankInput || {}).value || '').trim();
        const acct = String((wdAcctInput || {}).value || '').replace(/\D+/g, '').trim();
        const name = String((wdNameInput || {}).value || '').trim();
        const amt = parseFloat((wdAmtInput || {}).value || '0');
        const gd = state.growthData || {};
        const s = gd.settings || {};
        const fee = parseFloat(s.wd_fee || 50);
        const total = amt + fee;
        if (!bank || acct.length < 10 || !name || amt < (s.wd_min || 500)) {
          alert('Enter bank name, 10-digit account number, account name, and valid amount.');
          return;
        }
        document.dispatchEvent(new CustomEvent('kovapoint:entRequestAuth', {
          detail: {
            title: `Bank Payout (₦${amt.toLocaleString()})`,
            chargeAmount: total,
            recipientLabel: `${name} (${bank} - ${acct})`,
            onInsufficient: (bal) => alert(`Insufficient balance: need ₦${total.toFixed(2)}, available ₦${bal.toFixed(2)}.`),
            onPin: (pin, ui) => {
              ui.setBusy('Submitting Payout...');
              const fd = new FormData();
              fd.append('action', 'kovapoint_request_withdrawal');
              fd.append('nonce', window.kovapoint_config.nonce);
              fd.append('bank_name', bank);
              fd.append('account_number', acct);
              fd.append('account_name', name);
              fd.append('amount', amt);
              fd.append('pin', pin);
              fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                  ui.reset('Authorize & Pay');
                  if (res.success && res.data) {
                    ui.closeSuccess(res.data);
                    ensureGrowthData();
                  } else {
                    ui.showError((res.data && res.data.message) || 'Withdrawal request failed.');
                  }
                })
                .catch(() => { ui.reset('Authorize & Pay'); ui.showError('Connection error.'); });
            }
          }
        }));
      });
    }
    if (mpOrdersList) {
      mpOrdersList.addEventListener('click', function (ev) {
        const dBtn = ev.target.closest('.kp-mp-deliver-btn');
        if (dBtn) {
          const payload = prompt('Enter the handover credentials / access instructions for the buyer:');
          if (!payload) return;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_deliver_order');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('order_id', dBtn.dataset.orderId);
          fd.append('delivery_payload', payload);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => { if (r.success && r.data) renderMarketplaceOrders(r.data.orders || []); });
          return;
        }
        const cBtn = ev.target.closest('.kp-mp-confirm-btn');
        if (cBtn) {
          if (!confirm('Confirm you received valid access and release escrow payout to the seller?')) return;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_confirm_order');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('order_id', cBtn.dataset.orderId);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => { if (r.success && r.data) renderMarketplaceOrders(r.data.orders || []); });
          return;
        }
        const xBtn = ev.target.closest('.kp-mp-dispute-btn');
        if (xBtn) {
          const reason = prompt('Describe the issue with this escrow order for Admin arbitration:');
          if (!reason) return;
          const fd = new FormData();
          fd.append('action', 'kovapoint_mp_dispute_order');
          fd.append('nonce', window.kovapoint_config.nonce);
          fd.append('order_id', xBtn.dataset.orderId);
          fd.append('reason', reason);
          fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => { if (r.success && r.data) renderMarketplaceOrders(r.data.orders || []); });
        }
      });
    }

    if (proInsufficientFundBtn) {
      proInsufficientFundBtn.addEventListener('click', function () {
        switchMode('wallet');
      });
    }

    function updateProActionButton() {
      if (!proActionBtn) return;
      hideInsufficientBanner();
      if (!state.userLoggedIn) {
        proActionBtn.textContent = 'Log In to Pay with Wallet';
        proActionBtn.disabled = false;
        return;
      }

      if (state.mode === 'electricity') {
        if (!state.elecDisco || state.elecAmount < 500 || state.elecMeter.length < 6) {
          proActionBtn.textContent = 'Enter Meter & Amount (Min ₦500)';
          proActionBtn.disabled = true;
          return;
        }
        if (!state.elecVerifiedName) {
          proActionBtn.textContent = 'Verify Meter Number First';
          proActionBtn.disabled = true;
          return;
        }
        const total = state.elecAmount + calcElectricityFee(state.elecAmount);
        proActionBtn.textContent = `Pay ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} from Wallet`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'cable') {
        if (!state.cablePlan || state.cableIuc.length < 6) {
          proActionBtn.textContent = 'Enter IUC & Select Bouquet';
          proActionBtn.disabled = true;
          return;
        }
        if (!state.cableVerifiedName) {
          proActionBtn.textContent = 'Verify Smartcard / IUC First';
          proActionBtn.disabled = true;
          return;
        }
        const amt = parseFloat(state.cablePlan.retail_price);
        proActionBtn.textContent = `Pay ₦${amt.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} from Wallet`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'exam') {
        if (!state.examPlan || state.examRecipient.length < 5) {
          proActionBtn.textContent = 'Select Exam PIN & Recipient';
          proActionBtn.disabled = true;
          return;
        }
        const total = parseFloat(state.examPlan.retail_price) * state.examQty;
        proActionBtn.textContent = `Pay ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} from Wallet`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'airtime_to_cash') {
        const net = getSelectedA2cNet();
        if (!net) {
          proActionBtn.textContent = 'Airtime to Cash Unavailable';
          proActionBtn.disabled = true;
          return;
        }
        if (state.a2cAmount < net.min_amount || state.a2cAmount > net.max_amount || state.a2cSender.length < 10) {
          proActionBtn.textContent = `Enter Amount (₦${Number(net.min_amount).toLocaleString()}+) & Sender Phone`;
          proActionBtn.disabled = true;
          return;
        }
        const payout = Math.round(state.a2cAmount * (parseFloat(net.payout_percent) / 100) * 100) / 100;
        proActionBtn.textContent = `Submit Transfer Notice (+₦${payout.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} Payout)`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'bulk_sms') {
        const m = getSmsMetrics();
        if (!state.smsPlan || m.count < 1 || !String(state.smsMessage || '').trim()) {
          proActionBtn.textContent = 'Enter Recipients & SMS Message';
          proActionBtn.disabled = true;
          return;
        }
        proActionBtn.textContent = `Send ${m.count} SMS (₦${m.total.toFixed(2)}) from Wallet`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'smm') {
        const minQ = state.smmPlan && state.smmPlan.min ? parseInt(state.smmPlan.min, 10) : 100;
        const maxQ = state.smmPlan && state.smmPlan.max ? parseInt(state.smmPlan.max, 10) : 100000;
        if (!state.smmPlan || state.smmLink.length < 4 || state.smmQty < minQ || state.smmQty > maxQ) {
          proActionBtn.textContent = `Select Service, Link & Qty (${minQ.toLocaleString()}–${maxQ.toLocaleString()})`;
          proActionBtn.disabled = true;
          return;
        }
        const total = Math.round(state.smmQty * parseFloat(state.smmPlan.retail_price) * 100) / 100;
        proActionBtn.textContent = `Pay ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} from Wallet`;
        proActionBtn.disabled = false;
      } else if (state.mode === 'card_printing' || state.mode === 'data_pin') {
        const plan = state.mode === 'card_printing' ? state.cardPlan : state.dpinPlan;
        const qty = state.mode === 'card_printing' ? state.cardQty : state.dpinQty;
        if (!plan) {
          proActionBtn.textContent = 'Select Voucher Plan';
          proActionBtn.disabled = true;
          return;
        }
        const total = Math.round(parseFloat(plan.retail_price) * Math.max(1, qty) * 100) / 100;
        proActionBtn.textContent = `Print ${qty} Voucher(s) — ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        proActionBtn.disabled = false;
      }
    }

    if (proActionBtn) {
      proActionBtn.addEventListener('click', function () {
        if (!state.userLoggedIn) {
          window.location.href = window.kovapoint_config.login_url;
          return;
        }
        if ((state.mode === 'electricity' && !state.elecVerifiedName) || (state.mode === 'cable' && !state.cableVerifiedName)) {
          updateProActionButton();
          return;
        }
        const summary = getPendingOrderSummary();
        if (!summary) return;
        hideInsufficientBanner();
        if (!summary.isPayout && state.userBalance < summary.chargeAmount) {
          if (proInsufficientBanner && proInsufficientText) {
            proInsufficientText.textContent = `Insufficient wallet balance: need ₦${summary.chargeAmount.toFixed(2)}, available ₦${state.userBalance.toFixed(2)}.`;
            proInsufficientBanner.style.display = 'block';
          }
          return;
        }
        if (!state.hasPin) {
          openPinCreateModal();
          return;
        }
        openPinVerifyModal(summary.title, summary.chargeAmount, summary.recipientLabel, Boolean(summary.isPayout));
      });
    }

    function getPendingOrderSummary() {
      if (state.mode === 'airtime') {
        return {
          title: `${state.network.toUpperCase()} ₦${state.airtimeAmount} Airtime Top-up`,
          chargeAmount: airtimePayable(state.airtimeAmount),
          recipientLabel: state.phone,
        };
      }
      if (state.mode === 'data' && state.selectedPlan) {
        return {
          title: state.selectedPlan.name,
          chargeAmount: parseFloat(state.selectedPlan.retail_price),
          recipientLabel: state.phone,
        };
      }
      if (state.mode === 'electricity') {
        const disco = getSelectedDiscoObj();
        const fee = calcElectricityFee(state.elecAmount);
        return {
          title: `${disco ? disco.short : 'Electricity'} (${state.elecMeterType.toUpperCase()}) ₦${state.elecAmount.toLocaleString()}`,
          chargeAmount: state.elecAmount + fee,
          recipientLabel: state.elecVerifiedName ? `${state.elecMeter} (${state.elecVerifiedName})` : state.elecMeter,
        };
      }
      if (state.mode === 'cable' && state.cablePlan) {
        return {
          title: state.cablePlan.name,
          chargeAmount: parseFloat(state.cablePlan.retail_price),
          recipientLabel: state.cableVerifiedName ? `${state.cableIuc} (${state.cableVerifiedName})` : state.cableIuc,
        };
      }
      if (state.mode === 'exam' && state.examPlan) {
        const qtyLabel = state.examQty > 1 ? ` x${state.examQty}` : '';
        return {
          title: `${state.examPlan.name}${qtyLabel}`,
          chargeAmount: parseFloat(state.examPlan.retail_price) * state.examQty,
          recipientLabel: state.examRecipient,
        };
      }
      if (state.mode === 'airtime_to_cash') {
        const net = getSelectedA2cNet();
        if (!net) return null;
        const payout = Math.round(state.a2cAmount * (parseFloat(net.payout_percent) / 100) * 100) / 100;
        return {
          title: `${net.name} Airtime to Cash (₦${Number(state.a2cAmount).toLocaleString()})`,
          chargeAmount: payout,
          recipientLabel: `${state.a2cSender} -> ${net.receiver_number}`,
          isPayout: true,
        };
      }
      if (state.mode === 'bulk_sms' && state.smsPlan) {
        const m = getSmsMetrics();
        return {
          title: `${state.smsPlan.name} (${m.count} rec x ${m.pages} pg)`,
          chargeAmount: m.total,
          recipientLabel: `${state.smsSender || 'SMS'} (${m.count} numbers)`,
        };
      }
      if (state.mode === 'smm' && state.smmPlan) {
        const total = Math.round(state.smmQty * parseFloat(state.smmPlan.retail_price) * 100) / 100;
        return {
          title: `${state.smmPlan.name} x${state.smmQty.toLocaleString()}`,
          chargeAmount: total,
          recipientLabel: state.smmLink,
        };
      }
      if ((state.mode === 'card_printing' && state.cardPlan) || (state.mode === 'data_pin' && state.dpinPlan)) {
        const plan = state.mode === 'card_printing' ? state.cardPlan : state.dpinPlan;
        const qty = Math.max(1, state.mode === 'card_printing' ? state.cardQty : state.dpinQty);
        const biz = state.mode === 'card_printing' ? state.cardBiz : state.dpinBiz;
        return {
          title: `${plan.name} (x${qty})`,
          chargeAmount: Math.round(parseFloat(plan.retail_price) * qty * 100) / 100,
          recipientLabel: biz || 'Voucher Batch',
        };
      }
      return null;
    }

    // --- Main Action Click (Opens PIN Modal) ---
    actionBtn.addEventListener('click', function () {
      if (!state.userLoggedIn) {
        window.location.href = window.kovapoint_config.login_url;
        return;
      }

      if (!state.phone || state.phone.length !== 11) {
        alert('Please enter a valid 11-digit mobile number.');
        phoneInput.focus();
        return;
      }

      const summary = getPendingOrderSummary();
      if (!summary) return;

      hideInsufficientBanner();

      // Check balance
      if (state.userBalance < summary.chargeAmount) {
        if (insufficientBanner && insufficientText) {
          insufficientText.textContent = `Insufficient wallet balance: need ₦${summary.chargeAmount.toFixed(2)}, available ₦${state.userBalance.toFixed(2)}.`;
          insufficientBanner.style.display = 'block';
        }
        return;
      }

      // Check if user has PIN set
      if (!state.hasPin) {
        openPinCreateModal();
        return;
      }

      openPinVerifyModal(summary.title, summary.chargeAmount, summary.recipientLabel);
    });

    function openPinVerifyModal(serviceTitle, chargeAmount, recipientLabel, isPayout = false) {
      state.pinModalMode = 'verify';
      if (pinModalTitle) pinModalTitle.textContent = isPayout ? 'Confirm Conversion Submission' : 'Authorize Transaction';
      if (pinModalSubtitle) pinModalSubtitle.textContent = isPayout
        ? 'Enter your 4-digit security PIN to log your Airtime-to-Cash transfer for wallet credit.'
        : 'Enter your 4-digit security PIN to complete wallet deduction.';
      pinConfirmBtn.textContent = isPayout ? 'Authorize & Submit' : 'Authorize & Pay';
      pinSummary.innerHTML = `
        <div style="font-weight: 700; font-size: 15px; color: #0f172a; margin-bottom: 4px;">${escapeHtml(serviceTitle)}</div>
        <div style="color: #64748b; font-size: 13px; margin-bottom: 12px;">${isPayout ? 'Transfer Route' : 'Recipient'}: <strong>${escapeHtml(recipientLabel || state.phone)}</strong></div>
        <div style="background: #f8fafc; padding: 10px; border-radius: 8px; font-size: 13px; display: flex; justify-content: space-between;">
          <span>${isPayout ? 'Expected Wallet Payout:' : 'Charge Amount:'}</span> <strong style="color: #0f7640;">${isPayout ? '+' : ''}₦${chargeAmount.toFixed(2)}</strong>
        </div>
      `;
      pinInput.value = '';
      pinError.style.display = 'none';
      pinModal.classList.add('active');
      pinInput.focus();
    }

    function openPinCreateModal() {
      state.pinModalMode = 'create';
      if (pinModalTitle) pinModalTitle.textContent = 'Create 4-Digit Security PIN';
      if (pinModalSubtitle) pinModalSubtitle.textContent = 'Choose a secure 4-digit PIN (not 1234 or repeating digits) to protect your wallet.';
      pinConfirmBtn.textContent = 'Save Security PIN';
      pinSummary.innerHTML = '';
      pinInput.value = '';
      pinError.style.display = 'none';
      pinModal.classList.add('active');
      pinInput.focus();
    }

    // Close PIN Modal
    pinCloseBtn.addEventListener('click', function () {
      state.externalPinCallback = null;
      state.externalPendingSummary = null;
      pinModal.classList.remove('active');
    });

    // --- PIN Confirmation Execution ---
    pinConfirmBtn.addEventListener('click', handlePinSubmit);
    pinInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') handlePinSubmit();
    });

    function handlePinSubmit() {
      const pin = pinInput.value.replace(/\D/g, '').trim();
      pinInput.value = pin;
      if (pin.length !== 4) {
        showPinError('Please enter a valid 4-digit PIN.');
        return;
      }

      if (state.pinModalMode === 'create') {
        saveNewPin(pin);
        return;
      }

      if (typeof state.externalPinCallback === 'function') {
        const cb = state.externalPinCallback;
        cb(pin, {
          setBusy: (busy, label) => {
            if (typeof busy === 'string') {
              pinConfirmBtn.disabled = true;
              pinConfirmBtn.textContent = busy || 'Processing...';
            } else {
              pinConfirmBtn.disabled = Boolean(busy);
              pinConfirmBtn.textContent = label || 'Authorize & Pay';
            }
          },
          reset: (label) => {
            pinConfirmBtn.disabled = false;
            pinConfirmBtn.textContent = label || 'Authorize & Pay';
          },
          showError: showPinError,
          closeSuccess: (data) => {
            state.externalPinCallback = null;
            pinModal.classList.remove('active');
            if (data && data.remaining_balance) {
              state.userBalance = parseFloat(String(data.remaining_balance).replace(/,/g, ''));
              if (balancePill) {
                balancePill.textContent = `₦${state.userBalance.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
              }
              document.dispatchEvent(new CustomEvent('kovapoint:txCompleted', {
                detail: { balance: state.userBalance, balanceFormatted: data.remaining_balance }
              }));
            }
            if (data) showReceipt(data);
          },
        });
        return;
      }

      executeVending(pin);
    }

    function executeVending(pin) {

      pinConfirmBtn.disabled = true;
      pinConfirmBtn.textContent = 'Processing Order...';

      const formData = new FormData();
      formData.append('pin', pin);
      formData.append('nonce', window.kovapoint_config.nonce);

      if (isProMode(state.mode)) {
        formData.append('action', 'kovapoint_vend_pro');
        formData.append('service_type', state.mode);
        if (state.mode === 'electricity') {
          formData.append('provider', state.elecDisco);
          formData.append('meter_type', state.elecMeterType);
          formData.append('recipient', state.elecMeter);
          formData.append('amount', state.elecAmount);
          formData.append('customer_name', state.elecVerifiedName);
        } else if (state.mode === 'cable') {
          formData.append('provider', state.cableProvider);
          formData.append('plan_id', state.cablePlan.id);
          formData.append('recipient', state.cableIuc);
          formData.append('customer_name', state.cableVerifiedName);
        } else if (state.mode === 'exam') {
          formData.append('plan_id', state.examPlan.id);
          formData.append('quantity', state.examQty);
          formData.append('recipient', state.examRecipient);
        } else if (state.mode === 'airtime_to_cash') {
          formData.append('provider', state.a2cNetwork);
          formData.append('amount', state.a2cAmount);
          formData.append('recipient', state.a2cSender);
          formData.append('transfer_note', state.a2cNote);
        } else if (state.mode === 'bulk_sms') {
          formData.append('plan_id', state.smsPlan.id);
          formData.append('sender_id', state.smsSender);
          formData.append('recipient', state.smsRecipients);
          formData.append('message', state.smsMessage);
        } else if (state.mode === 'smm') {
          formData.append('plan_id', state.smmPlan.id);
          formData.append('recipient', state.smmLink);
          formData.append('quantity', state.smmQty);
        } else if (state.mode === 'card_printing' || state.mode === 'data_pin') {
          const plan = state.mode === 'card_printing' ? state.cardPlan : state.dpinPlan;
          formData.append('plan_id', plan.id);
          formData.append('quantity', state.mode === 'card_printing' ? state.cardQty : state.dpinQty);
          formData.append('business_name', (state.mode === 'card_printing' ? state.cardBiz : state.dpinBiz) || '');
        }
      } else {
        formData.append('action', 'kovapoint_vend_telecom');
        formData.append('service_type', state.mode);
        formData.append('network', state.network);
        formData.append('recipient', state.phone);
        if (state.mode === 'airtime') {
          formData.append('amount', state.airtimeAmount);
        } else {
          formData.append('plan_id', state.selectedPlan.id);
        }
      }

      fetch(window.kovapoint_config.ajax_url, {
        method: 'POST',
        body: formData,
      })
        .then(res => res.json())
        .then(res => {
          pinConfirmBtn.disabled = false;
          pinConfirmBtn.textContent = 'Authorize & Pay';

          if (res.success && res.data) {
            pinModal.classList.remove('active');

            // Update balance
            state.userBalance = parseFloat(res.data.remaining_balance.replace(/,/g, ''));
            if (balancePill) {
              balancePill.textContent = `₦${state.userBalance.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            }
            document.dispatchEvent(new CustomEvent('kovapoint:txCompleted', {
              detail: {
                balance: state.userBalance,
                balanceFormatted: res.data.remaining_balance
              }
            }));

            if (res.data.beneficiaries) {
              state.beneficiaries = res.data.beneficiaries;
              renderBeneficiaries();
            }

            // Show Receipt Modal
            showReceipt(res.data);
          } else {
            showPinError(res.data ? res.data.message : 'Transaction could not be authorized.');
          }
        })
        .catch(() => {
          pinConfirmBtn.disabled = false;
          pinConfirmBtn.textContent = 'Authorize & Pay';
          showPinError('Connection error. Please try again.');
        });
    }

    function showPinError(msg) {
      pinError.textContent = msg;
      pinError.style.display = 'block';
    }

    function saveNewPin(newPin) {
      pinConfirmBtn.disabled = true;
      pinConfirmBtn.textContent = 'Saving PIN...';

      const formData = new FormData();
      formData.append('action', 'kovapoint_set_pin');
      formData.append('pin', newPin);
      formData.append('nonce', window.kovapoint_config.nonce);

      fetch(window.kovapoint_config.ajax_url, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(r => {
          pinConfirmBtn.disabled = false;
          if (r.success) {
            state.hasPin = true;
            document.dispatchEvent(new CustomEvent('kovapoint:pinCreated'));
            const summary = getPendingOrderSummary() || state.externalPendingSummary;
            if (summary) {
              openPinVerifyModal(summary.title, summary.chargeAmount, summary.recipientLabel, Boolean(summary.isPayout));
            }
          } else {
            pinConfirmBtn.textContent = 'Save Security PIN';
            showPinError(r.data ? r.data.message : 'Could not save PIN.');
          }
        })
        .catch(() => {
          pinConfirmBtn.disabled = false;
          pinConfirmBtn.textContent = 'Save Security PIN';
          showPinError('Connection error while saving PIN.');
        });
    }

    function showReceipt(data) {
      state.lastReceipt = data;
      const receiptDetails = document.querySelector('#kp-receipt-details');
      let tokenHtml = '';
      if (data.token) {
        tokenHtml += `
          <div class="kp-token-box">
            <div>
              <div style="font-size:10px;text-transform:uppercase;color:#047857;font-weight:700;">Meter Token${data.units ? ` (${escapeHtml(data.units)})` : ''}</div>
              <div class="kp-token-code">${escapeHtml(data.token)}</div>
            </div>
            <button type="button" class="kp-copy-btn" data-copy-token="${escapeHtml(data.token)}">Copy</button>
          </div>
        `;
      }
      if (Array.isArray(data.card_pins) && data.card_pins.length) {
        const joinedCardPins = data.card_pins.map(c => `${c.network || ''} ${c.face_value || c.plan || ''}: ${c.pin} (S/N: ${c.serial || ''})`).join('\n');
        tokenHtml += `
          <div class="kp-token-box" style="flex-direction:column;align-items:stretch;gap:6px;">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span style="font-size:10px;text-transform:uppercase;color:#047857;font-weight:700;">Printed Voucher PINs (${data.card_pins.length})</span>
              <button type="button" class="kp-copy-btn" data-copy-token="${escapeHtml(joinedCardPins)}">Copy All</button>
            </div>
            ${data.card_pins.map(c => `<div style="background:#fff;border:1px dashed #6ee7b7;border-radius:6px;padding:6px 8px;font-size:11px;"><strong>${escapeHtml(c.network || '')} ${escapeHtml(c.face_value || c.plan || '')}</strong><br>PIN: <code style="font-size:12px;font-weight:700;">${escapeHtml(c.pin)}</code><br><span style="color:#64748b;">S/N: ${escapeHtml(c.serial || '')} &bull; Dial: ${escapeHtml(c.load_code || '*311*PIN#')}</span></div>`).join('')}
          </div>
        `;
      } else if (Array.isArray(data.pins) && data.pins.length) {
        const joinedPins = data.pins.join('\n');
        tokenHtml += `
          <div class="kp-token-box">
            <div>
              <div style="font-size:10px;text-transform:uppercase;color:#047857;font-weight:700;">Generated PIN(s)</div>
              <div class="kp-token-code">${data.pins.map(p => escapeHtml(p)).join('<br>')}</div>
            </div>
            <button type="button" class="kp-copy-btn" data-copy-token="${escapeHtml(joinedPins)}">Copy</button>
          </div>
        `;
      }

      if (Array.isArray(data.enterprise_details) && data.enterprise_details.length) {
        data.enterprise_details.forEach(row => {
          tokenHtml += `<div class="kp-token-box"><div><div style="font-size:10px;text-transform:uppercase;color:#047857;font-weight:700;">${escapeHtml(row.label)}</div><div class="kp-token-code">${escapeHtml(row.value)}</div></div><button type="button" class="kp-copy-btn" data-copy-token="${escapeHtml(row.value)}">Copy</button></div>`;
        });
      }

      const isPendingCredit = Boolean(data.is_pending_credit);
      receiptDetails.innerHTML = tokenHtml + `
        <div class="kp-receipt-row"><span>Service:</span> <strong>${escapeHtml(data.service_name)}</strong></div>
        <div class="kp-receipt-row"><span>${isPendingCredit ? 'Transfer Route:' : 'Recipient:'}</span> <strong>${escapeHtml(data.recipient)}</strong></div>
        ${data.customer_name ? `<div class="kp-receipt-row"><span>Customer:</span> <strong>${escapeHtml(data.customer_name)}</strong></div>` : ''}
        ${isPendingCredit && data.airtime_amount ? `<div class="kp-receipt-row"><span>Airtime Sent:</span> <strong>₦${escapeHtml(data.airtime_amount)}</strong></div>` : ''}
        <div class="kp-receipt-row"><span>${isPendingCredit ? 'Expected Wallet Payout:' : 'Amount Charged:'}</span> <strong style="color: #0f7640;">${isPendingCredit ? '+' : ''}₦${escapeHtml(data.amount_charged)}</strong></div>
        ${isPendingCredit ? `<div class="kp-receipt-row"><span>Status:</span> <span class="kp-status-badge pending">Pending Verification</span></div>` : ''}
        <div class="kp-receipt-row"><span>Reference:</span> <code>${escapeHtml(data.reference)}</code></div>
        <div class="kp-receipt-row"><span>Date & Time:</span> <span>${escapeHtml(data.date)}</span></div>
        <div class="kp-receipt-row"><span>${isPendingCredit ? 'Current Wallet Balance:' : 'Remaining Wallet Balance:'}</span> <strong>₦${escapeHtml(data.remaining_balance)}</strong></div>
      `;

      receiptDetails.querySelectorAll('[data-copy-token]').forEach(btn => {
        btn.addEventListener('click', function () {
          const val = this.getAttribute('data-copy-token');
          if (navigator.clipboard && val) {
            navigator.clipboard.writeText(val);
            this.textContent = 'Copied!';
            setTimeout(() => { this.textContent = 'Copy'; }, 1500);
          }
        });
      });

      receiptModal.classList.add('active');
    }

    receiptModal.querySelectorAll('.kp-print-receipt-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        if (typeof window.KovapointPrintReceipt === 'function') {
          window.KovapointPrintReceipt(state.lastReceipt, this.dataset.printMode || 'thermal');
        } else {
          window.print();
        }
      });
    });

    receiptCloseBtn.addEventListener('click', function () {
      receiptModal.classList.remove('active');
    });

    // Enterprise / External Add-on Terminal Bridge Events
    document.addEventListener('kovapoint:entRequestAuth', function (ev) {
      const d = ev.detail || {};
      if (!state.userLoggedIn) {
        window.location.href = window.kovapoint_config.login_url;
        return;
      }
      if (state.userBalance < (d.chargeAmount || 0)) {
        if (typeof d.onInsufficient === 'function') d.onInsufficient(state.userBalance);
        return;
      }
      state.externalPendingSummary = d;
      state.externalPinCallback = d.onPin || null;
      if (!state.hasPin) {
        openPinCreateModal();
        return;
      }
      openPinVerifyModal(d.title || 'Service', d.chargeAmount || 0, d.recipientLabel || '', false);
    });

    document.addEventListener('kovapoint:entSwitchToWallet', function () {
      switchMode('wallet');
    });

    // Initialize
    renderBeneficiaries();
    if (state.mode && state.mode !== 'airtime') {
      switchMode(state.mode);
    } else {
      updateActionButton();
    }
  });
})();
