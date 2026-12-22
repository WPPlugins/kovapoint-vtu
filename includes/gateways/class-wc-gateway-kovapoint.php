<?php
/**
 * KovaPoint WooCommerce "Pay with Wallet" Payment Gateway
 *
 * Enables customers to check out seamlessly on WooCommerce stores using their
 * KovaPoint internal digital wallet balance with 4-digit security PIN verification.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

/**
 * Register the KovaPoint Gateway into WooCommerce
 *
 * @param array $gateways Existing gateways.
 * @return array
 */
function kovapoint_add_wallet_gateway($gateways) {
    if ('yes' === get_option('kovapoint_wc_wallet_checkout_enabled', 'yes')) {
        $gateways[] = 'WC_Gateway_Kovapoint_Wallet';
    }
    return $gateways;
}

/**
 * Initialize Gateway Class once plugins are loaded
 */
function kovapoint_init_gateway_class() {
    if (! class_exists('WC_Payment_Gateway')) {
        return;
    }

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WooCommerce payment gateway naming convention.
    class WC_Gateway_Kovapoint_Wallet extends WC_Payment_Gateway {

        /**
         * Gateway constructor
         */
        public function __construct() {
            $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
            /* translators: %s: value (Pay with %s Wallet) */
            $default_title = sprintf(__('Pay with %s Wallet', 'kovapoint-vtu'), $biz_name);

            $this->id                 = 'kovapoint_wallet';
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Follows WooCommerce core gateway icon filter convention.
            $this->icon               = apply_filters('woocommerce_kovapoint_wallet_icon', plugins_url('assets/images/icon-green.png', dirname(dirname(__FILE__))));
            $this->has_fields         = true;
            /* translators: %s: value (%s Wallet) */
            $this->method_title       = sprintf(__('%s Wallet', 'kovapoint-vtu'), $biz_name);
            /* translators: %s: value (Allows customers to pay for store products directly from their...) */
            $this->method_description = sprintf(__('Allows customers to pay for store products directly from their %s digital wallet balance.', 'kovapoint-vtu'), $biz_name);

            // Load settings
            $this->init_form_fields();
            $this->init_settings();

            $saved_title = $this->get_option('title', '');
            if (empty($saved_title) || 'Pay with KovaPoint Wallet' === $saved_title) {
                $this->title = $default_title;
            } else {
                $this->title = $saved_title;
            }

            /* translators: %s: value (Debit instantly from your funded %s wallet balance with your 4...) */
            $this->description  = $this->get_option('description', sprintf(__('Debit instantly from your funded %s wallet balance with your 4-digit PIN.', 'kovapoint-vtu'), $biz_name));
            $this->instructions = $this->get_option('instructions', __('Your wallet has been debited. Your order is now being processed.', 'kovapoint-vtu'));

            // Action hooks
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
            add_action('woocommerce_thankyou_' . $this->id, array($this, 'thankyou_page'));
        }

        /**
         * Respect global admin toggle for WooCommerce Wallet Checkout.
         */
        public function is_available() {
            if ('yes' !== get_option('kovapoint_wc_wallet_checkout_enabled', 'yes')) {
                return false;
            }
            return parent::is_available();
        }

        /**
         * Admin form fields configuration
         */
        public function init_form_fields() {
            $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => __('Enable/Disable', 'kovapoint-vtu'),
                    'type'    => 'checkbox',
                    /* translators: %s: value (Enable %s Wallet Payment Gateway) */
                    'label'   => sprintf(__('Enable %s Wallet Payment Gateway', 'kovapoint-vtu'), $biz_name),
                    'default' => 'yes',
                ),
                'title' => array(
                    'title'       => __('Title', 'kovapoint-vtu'),
                    'type'        => 'text',
                    'description' => __('Payment method title that the customer sees during checkout.', 'kovapoint-vtu'),
                    /* translators: %s: value (Pay with %s Wallet) */
                    'default'     => sprintf(__('Pay with %s Wallet', 'kovapoint-vtu'), $biz_name),
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => __('Description', 'kovapoint-vtu'),
                    'type'        => 'textarea',
                    'description' => __('Payment method description that the customer sees during checkout.', 'kovapoint-vtu'),
                    /* translators: %s: value (Debit instantly from your funded %s wallet balance with your 4...) */
                    'default'     => sprintf(__('Debit instantly from your funded %s wallet balance with your 4-digit PIN.', 'kovapoint-vtu'), $biz_name),
                ),
                'instructions' => array(
                    'title'       => __('Instructions', 'kovapoint-vtu'),
                    'type'        => 'textarea',
                    'description' => __('Instructions added to the order completion page and customer email receipt.', 'kovapoint-vtu'),
                    'default'     => __('Your wallet has been debited. Your order is now being processed.', 'kovapoint-vtu'),
                ),
            );
        }

        /**
         * Render payment fields at checkout
         */
        public function payment_fields() {
            if ($this->description) {
                echo '<p style="margin-bottom: 12px; color: #64748b; font-size: 13px;">' . wp_kses_post($this->description) . '</p>';
            }

            if (! is_user_logged_in()) {
                ?>
                <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 14px; border-radius: 8px; font-size: 13px; line-height: 1.5;">
                    <strong><?php echo esc_html__('Account Required:', 'kovapoint-vtu'); ?></strong>
                    <?php echo esc_html__('You must log in to your customer account to pay using your wallet balance.', 'kovapoint-vtu'); ?>
                    <a href="<?php echo esc_url(wp_login_url(wc_get_checkout_url())); ?>" style="color: #0f7640; font-weight: 600; text-decoration: underline; margin-left: 4px;">
                        <?php echo esc_html__('Log in now &rarr;', 'kovapoint-vtu'); ?>
                    </a>
                </div>
                <?php
                return;
            }

            $user_id    = get_current_user_id();
            $wallet_mgr = kovapoint_wallet();
            $balance    = $wallet_mgr->get_balance($user_id);
            $cart_total = WC()->cart ? (float) WC()->cart->total : 0.00;
            $is_short   = $balance < $cart_total;
            ?>
            <div class="kovapoint-wc-checkout-box" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-top: 8px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                    <span style="font-size: 13px; color: #475569;"><?php echo esc_html__('Available Wallet Balance:', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size: 16px; color: <?php echo $is_short ? '#b91c1c' : '#0f7640'; ?>;">
                        ₦<?php echo esc_html(number_format($balance, 2)); ?>
                    </strong>
                </div>

                <?php if ($is_short) : ?>
                    <?php
                    $wallet_page_id = absint(get_option('kovapoint_wallet_page_id', 0));
                    $dash_page_id   = absint(get_option('kovapoint_dashboard_page_id', 0));
                    $fund_url       = $wallet_page_id ? get_permalink($wallet_page_id) : ($dash_page_id ? add_query_arg('service', 'wallet', get_permalink($dash_page_id)) : '');
                    ?>
                    <div style="background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 12px; border-radius: 6px; font-size: 12px; margin-bottom: 10px;">
                        <?php
                        printf(
                            /* translators: 1: value 1, 2: value 2 (Insufficient balance! Order total is ₦%1$s. You need an additi...) */
                            esc_html__('Insufficient balance! Order total is ₦%1$s. You need an additional ₦%2$s to complete checkout.', 'kovapoint-vtu'),
                            esc_html(number_format($cart_total, 2)),
                            esc_html(number_format($cart_total - $balance, 2))
                        );
                        ?>
                        <?php if ($fund_url) : ?>
                            <a href="<?php echo esc_url($fund_url); ?>" style="display:inline-block;margin-left:6px;color:#0f7640;font-weight:700;text-decoration:underline;">
                                <?php echo esc_html__('Fund Wallet', 'kovapoint-vtu'); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else : ?>
                    <div class="form-row form-row-wide" style="margin-top: 10px;">
                        <label for="kovapoint_checkout_pin" style="font-size: 13px; font-weight: 600; color: #1e293b; display: block; margin-bottom: 4px;">
                            <?php echo esc_html__('4-Digit Security PIN', 'kovapoint-vtu'); ?> <span class="required">*</span>
                        </label>
                        <?php wp_enqueue_script('kovapoint-portal-ui'); ?>
                        <input type="text" id="kovapoint_checkout_pin" name="kovapoint_checkout_pin" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" autocomplete="one-time-code" readonly data-kovapoint-unreadonly="1" placeholder="••••" style="-webkit-text-security: disc; text-security: disc; width: 140px; text-align: center; font-size: 18px; letter-spacing: 6px; padding: 8px 12px; border-radius: 6px; border: 1px solid #cbd5e1;" />
                        <span style="display: block; font-size: 11px; color: #64748b; margin-top: 4px;">
                            <?php echo esc_html__('Enter your wallet transaction PIN to authorize debit.', 'kovapoint-vtu'); ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * Validate checkout fields
         *
         * @return bool
         */
        public function validate_fields() {
            if (! is_user_logged_in()) {
                wc_add_notice(__('You must be logged in to pay with your wallet.', 'kovapoint-vtu'), 'error');
                return false;
            }

            $user_id    = get_current_user_id();
            $wallet_mgr = kovapoint_wallet();
            $balance    = $wallet_mgr->get_balance($user_id);
            $cart_total = WC()->cart ? (float) WC()->cart->total : 0.00;

            if ($balance < $cart_total) {
                wc_add_notice(
                    sprintf(
                        /* translators: 1: value 1, 2: value 2 (Insufficient wallet balance (Available: ₦%1$s, Required: ₦%2$s...) */
                        __('Insufficient wallet balance (Available: ₦%1$s, Required: ₦%2$s). Please top up your wallet or choose another payment method.', 'kovapoint-vtu'),
                        number_format($balance, 2),
                        number_format($cart_total, 2)
                    ),
                    'error'
                );
                return false;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by WooCommerce core checkout handler before validate_fields().
            $pin = sanitize_text_field(wp_unslash($_POST['kovapoint_checkout_pin'] ?? ''));
            if (empty($pin) || strlen($pin) !== 4) {
                wc_add_notice(__('Please enter your valid 4-digit wallet security PIN.', 'kovapoint-vtu'), 'error');
                return false;
            }

            $pin_check = $wallet_mgr->verify_pin($user_id, $pin);
            if (! $pin_check['success']) {
                wc_add_notice($pin_check['message'], 'error');
                return false;
            }

            return true;
        }

        /**
         * Process the checkout order payment
         *
         * @param int $order_id WooCommerce Order ID.
         * @return array
         */
        public function process_payment($order_id) {
            $order = wc_get_order($order_id);
            if (! $order) {
                return array('result' => 'failure');
            }

            $user_id    = get_current_user_id();
            $order_tot  = (float) $order->get_total();
            $wallet_mgr = kovapoint_wallet();

            // Generate unique reference
            $ref = 'WC_' . $order->get_id() . '_' . strtoupper(wp_generate_password(6, false));
            /* translators: %s: value (WooCommerce Checkout: Order #%s) */
            $narrative = sprintf(__('WooCommerce Checkout: Order #%s', 'kovapoint-vtu'), $order->get_order_number());

            // Atomically debit wallet
            $debit = $wallet_mgr->debit(
                $user_id,
                $order_tot,
                $narrative,
                $ref,
                'woocommerce_checkout',
                $order->get_billing_phone() ?: '',
                'woocommerce_checkout',
                array('order_id' => $order->get_id())
            );

            if (! $debit['success']) {
                wc_add_notice($debit['message'], 'error');
                return array('result' => 'failure');
            }

            // Payment succeeded: mark order as paid & completed
            $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
            $order->payment_complete($ref);
            $order->add_order_note(
                sprintf(
                    /* translators: 1: value 1, 2: value 2, 3: value 3, 4: value 4 (Payment authorized via %1$s Wallet. Amount: ₦%2$s | Ref: %3$s ...) */
                    __('Payment authorized via %1$s Wallet. Amount: ₦%2$s | Ref: %3$s | Remaining Wallet Balance: ₦%4$s', 'kovapoint-vtu'),
                    $biz_name,
                    number_format($order_tot, 2),
                    $ref,
                    number_format($debit['balance'], 2)
                )
            );

            // Empty cart
            if (WC()->cart) {
                WC()->cart->empty_cart();
            }

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order),
            );
        }

        /**
         * Thank you page output
         */
        public function thankyou_page() {
            if ($this->instructions) {
                echo '<p>' . wp_kses_post($this->instructions) . '</p>';
            }
        }
    }
}
