<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class MBMP_WC_Gateway_Multi_Bank_Manual_Payment extends WC_Payment_Gateway {

    public $default_title;

    public function __construct() {
        $this->id                 = 'multi_bank_manual_payment';
        $this->icon               = '';
        $this->has_fields         = true;
        $this->method_title       = __( 'Multi Bank Manual Payment', 'technoviable-multi-bank-manual-payment' );

        $this->init_form_fields();
        $this->init_settings();

        $this->title              = $this->get_option( 'title' );
        $this->default_title      = $this->title;

        $this->maybe_migrate_old_settings();

        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_payment_receipt_admin_order' ) );
        add_filter( 'woocommerce_checkout_form_tag', array( $this, 'add_enctype_to_checkout_form' ), 99 );
    }

    /**
     * Get payment method data for block-based checkout compatibility.
     */
    public function get_payment_method_data() {
        $banks = $this->get_bank_accounts();
        $formatted_banks = array();
        
        foreach ( $banks as $index => $bank ) {
            $formatted_banks[] = array(
                'id'             => $index,
                'account_name'   => $bank['account_name'],
                'account_number'=> $bank['account_number'],
                'account_holder'=> $bank['account_holder'],
                'branch_name'   => $bank['branch_name'],
                'routing_number'=> $bank['routing_number'],
                'swift_code'    => $bank['swift_code'] ?? '',
                'bank_address'  => $bank['bank_address'] ?? '',
                'bank_logo_url' => $bank['bank_logo_url'] ?? '',
            );
        }
        
        return array(
            'title'       => $this->title,
            'description' => $this->get_option( 'description' ),
            'supports'   => array_filter(
                $this->supports,
                fn( $feature ) => in_array( $feature, array( 'products', 'refunds' ), true )
            ),
            'banks'      => $formatted_banks,
        );
    }

    /**
     * Migrate legacy single-bank settings.
     */
    private function maybe_migrate_old_settings() {
        $banks = $this->get_bank_accounts();
        if ( ! empty( $banks ) ) {
            return;
        }

        $old_account_name   = get_option( 'woocommerce_multi_bank_manual_payment_account_name' );
        $old_account_number = get_option( 'woocommerce_multi_bank_manual_payment_account_number' );
        $old_account_holder = get_option( 'woocommerce_multi_bank_manual_payment_account_holder' );
        $old_branch_name    = get_option( 'woocommerce_multi_bank_manual_payment_branch_name' );
        $old_routing_number = get_option( 'woocommerce_multi_bank_manual_payment_routing_number' );
        $old_bank_logo_url  = get_option( 'woocommerce_multi_bank_manual_payment_bank_logo_url' );

        if ( ! $old_account_name && ! $old_account_number ) {
            return;
        }

        $single_bank = array(
            'account_name'   => $old_account_name   ?: '',
            'account_number' => $old_account_number ?: '',
            'account_holder' => $old_account_holder ?: '',
            'branch_name'    => $old_branch_name    ?: '',
            'routing_number' => $old_routing_number ?: '',
            'swift_code'     => '',
            'bank_address'   => '',
            'bank_logo_url'  => $old_bank_logo_url  ?: '',
        );

        $settings = get_option( 'woocommerce_multi_bank_manual_payment_settings', array() );
        $settings['bank_accounts'] = array( $single_bank );
        update_option( 'woocommerce_multi_bank_manual_payment_settings', $settings );

        foreach ( array( 'account_name', 'account_number', 'account_holder', 'branch_name', 'routing_number', 'swift_code', 'bank_address', 'bank_logo_url' ) as $key ) {
            delete_option( 'woocommerce_multi_bank_manual_payment_' . $key );
        }
    }

    private function get_bank_accounts() {
        return $this->get_option( 'bank_accounts', array() );
    }

    /**
     * Override process_admin_options to handle custom multi_bank field saving.
     */
    public function process_admin_options() {
        parent::process_admin_options();

        // Verify WooCommerce settings nonce before processing custom bank accounts data.
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'woocommerce-update_settings' ) ) {
            return;
        }

        $settings_key = 'woocommerce_multi_bank_manual_payment_settings';
        $settings = get_option( $settings_key, array() );
        $raw_posted_data = filter_input( INPUT_POST, $settings_key );
        $posted_data = $raw_posted_data ? wp_unslash( $raw_posted_data ) : array();
        
        if ( isset( $posted_data['bank_accounts'] ) && is_array( $posted_data['bank_accounts'] ) ) {
            $bank_accounts = array();
            
            foreach ( $posted_data['bank_accounts'] as $bank ) {
                if ( ! empty( $bank['account_name'] ) || ! empty( $bank['account_number'] ) ) {
                    $bank_accounts[] = array(
                        'account_name'   => sanitize_text_field( wp_unslash( $bank['account_name'] ?? '' ) ),
                        'account_number' => sanitize_text_field( wp_unslash( $bank['account_number'] ?? '' ) ),
                        'account_holder' => sanitize_text_field( wp_unslash( $bank['account_holder'] ?? '' ) ),
                        'branch_name'    => sanitize_text_field( wp_unslash( $bank['branch_name'] ?? '' ) ),
                        'routing_number' => sanitize_text_field( wp_unslash( $bank['routing_number'] ?? '' ) ),
                        'swift_code'     => sanitize_text_field( wp_unslash( $bank['swift_code'] ?? '' ) ),
                        'bank_address'   => sanitize_textarea_field( wp_unslash( $bank['bank_address'] ?? '' ) ),
                        'bank_logo_url'  => esc_url_raw( $bank['bank_logo_url'] ?? '' ),
                    );
                }
            }
            
            $settings['bank_accounts'] = $bank_accounts;
            update_option( $settings_key, $settings );
        }
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Enable/Disable', 'technoviable-multi-bank-manual-payment' ),
                'type'    => 'checkbox',
                'label'   => __( 'Enable', 'technoviable-multi-bank-manual-payment' ),
                'default' => 'yes',
            ),
            'title'   => array(
                'title'   => __( 'Gateway Title', 'technoviable-multi-bank-manual-payment' ),
                'type'    => 'text',
                'default' => __( 'Multi Bank Manual Payment', 'technoviable-multi-bank-manual-payment' ),
            ),
            'bank_accounts' => array(
                'title'             => __( 'Bank Accounts', 'technoviable-multi-bank-manual-payment' ),
                'type'              => 'multi_bank',
                'description'       => __( 'Add one or more bank accounts.', 'technoviable-multi-bank-manual-payment' ),
                'default'           => array(),
                'placeholder'       => array(),
            ),
        );
    }

    /**
     * Render the multi-bank repeater field in admin.
     */
    public function generate_multi_bank_html( $key, $data ) {
        $field_key   = 'woocommerce_multi_bank_manual_payment_settings[' . $key . ']';
        $field_value = $this->get_option( $key, isset( $data['default'] ) ? $data['default'] : array() );
        if ( ! is_array( $field_value ) ) {
            $field_value = array();
        }

        ob_start();
        ?>

        <div class="mbpm-admin-repeater-wrap">
            <div id="mbpm-bank-list">
                <?php foreach ( $field_value as $index => $bank ) : ?>
                    <div class="mbpm-bank-item" data-index="<?php echo esc_attr( $index ); ?>">
                        <div class="mbpm-bank-item-header">
                            <span class="mbpm-bank-item-title"><?php echo esc_html( isset( $bank['account_name'] ) && $bank['account_name'] ? $bank['account_name'] : __( '(New Bank)', 'technoviable-multi-bank-manual-payment' ) ); ?></span>
                            <button type="button" class="mbpm-remove-bank" data-index="<?php echo esc_attr( $index ); ?>"><?php esc_html_e( 'Remove', 'technoviable-multi-bank-manual-payment' ); ?></button>
                        </div>
                        <div class="mbpm-bank-grid">
                            <div class="forminp">
                                <label><?php esc_html_e( 'Bank Name *', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][account_name]" value="<?php echo esc_attr( $bank['account_name'] ?? '' ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'A/C Number *', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][account_number]" value="<?php echo esc_attr( $bank['account_number'] ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'A/C Holder Name *', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][account_holder]" value="<?php echo esc_attr( $bank['account_holder'] ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'Branch Name', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][branch_name]" value="<?php echo esc_attr( $bank['branch_name'] ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'Routing Number', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][routing_number]" value="<?php echo esc_attr( $bank['routing_number'] ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'SWIFT Code', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][swift_code]" value="<?php echo esc_attr( $bank['swift_code'] ?? '' ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'Bank Address', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][bank_address]" value="<?php echo esc_attr( $bank['bank_address'] ?? '' ); ?>" />
                            </div>
                            <div class="forminp">
                                <label><?php esc_html_e( 'Bank Logo URL', 'technoviable-multi-bank-manual-payment' ); ?></label>
                                <input type="text" name="<?php echo esc_attr( $field_key ); ?>[<?php echo esc_attr( $index ); ?>][bank_logo_url]" value="<?php echo esc_attr( $bank['bank_logo_url'] ); ?>" />
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="button mbpm-add-bank-btn" id="mbpm-add-bank">+ <?php esc_html_e( 'Add Bank', 'technoviable-multi-bank-manual-payment' ); ?></button>
        </div>

        <?php
        return ob_get_clean();
    }

    /* -----------------------------------------------------------
     *  FRONT-END PAYMENT FIELDS
     * -----------------------------------------------------------*/
    public function payment_fields() {
        $banks = $this->get_bank_accounts();
        ?>
        <div id="mbpm-payment-details-wrapper" class="ald-container">
            <?php if ( count( $banks ) > 1 ) : ?>
                <div class="ald-bank-selector" style="margin-bottom:18px;">
                    <label class="ald-select-label" for="mbpm_selected_bank">
                        <?php esc_html_e( 'Select your bank:', 'technoviable-multi-bank-manual-payment' ); ?>
                    </label>
                    <select id="mbpm_selected_bank" name="mbpm_selected_bank" class="woocommerce-select ald-bank-select" style="width:100%;padding:10px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:15px;">
                        <option value=""><?php esc_html_e( '— Choose a bank —', 'technoviable-multi-bank-manual-payment' ); ?></option>
                        <?php foreach ( $banks as $i => $bank ) : ?>
                            <option value="<?php echo esc_attr( $i ); ?>"
                                data-name="<?php echo esc_attr( $bank['account_name'] ); ?>"
                                data-account="<?php echo esc_attr( $bank['account_number'] ); ?>"
                                data-holder="<?php echo esc_attr( $bank['account_holder'] ); ?>"
                                data-branch="<?php echo esc_attr( $bank['branch_name'] ); ?>"
                                data-routing="<?php echo esc_attr( $bank['routing_number'] ); ?>"
                                data-swift="<?php echo esc_attr( $bank['swift_code'] ?? '' ); ?>"
                                data-address="<?php echo esc_attr( $bank['bank_address'] ?? '' ); ?>"
                                data-logo="<?php echo esc_attr( $bank['bank_logo_url'] ?? '' ); ?>">
                                <?php echo esc_html( $bank['account_name'] ); ?> — <?php echo esc_html( $bank['account_number'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div id="mbpm-bank-info" class="ald-bank-card">
                <?php 
                if ( count( $banks ) === 1 ) {
                    $bank = reset( $banks );
                    // Display bank logo if available
                    if ( ! empty( $bank['bank_logo_url'] ) ) {
                        echo '<div class="ald-bank-logo" style="margin-bottom:10px;"><img src="' . esc_url( $bank['bank_logo_url'] ) . '" alt="' . esc_attr( $bank['account_name'] ) . '" style="max-height:60px;max-width:200px;height:auto;" /></div>';
                    }
                    echo '<span class="ald-bank-header" id="mbpm-bank-header">' . esc_html( $bank['account_name'] ) . '</span>';
                    echo '<span id="mbpm-bank-details">';
                    if ( ! empty( $bank['account_number'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'Account Number:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['account_number'] ) . '</span></div>';
                    }
                    if ( ! empty( $bank['account_holder'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'Account Holder:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['account_holder'] ) . '</span></div>';
                    }
                    if ( ! empty( $bank['branch_name'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'Branch:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['branch_name'] ) . '</span></div>';
                    }
                    if ( ! empty( $bank['routing_number'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'Routing:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['routing_number'] ) . '</span></div>';
                    }
                    if ( ! empty( $bank['swift_code'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'SWIFT Code:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['swift_code'] ) . '</span></div>';
                    }
                    if ( ! empty( $bank['bank_address'] ) ) {
                        echo '<div class="ald-info-row"><span class="ald-label">' . esc_html__( 'Address:', 'technoviable-multi-bank-manual-payment' ) . '</span><span class="ald-value">' . esc_html( $bank['bank_address'] ) . '</span></div>';
                    }
                    echo '</span>';
                } elseif ( count( $banks ) > 1 ) {
                    echo '<span class="ald-bank-header" id="mbpm-bank-header">—</span>';
                    echo '<span id="mbpm-bank-details"><p style="color:#64748b;">' . esc_html__( 'Please select a bank from the dropdown to see its details.', 'technoviable-multi-bank-manual-payment' ) . '</p></span>';
                } else {
                    echo '<span class="ald-bank-header" id="mbpm-bank-header"></span>';
                    echo '<span id="mbpm-bank-details"><p style="color:#64748b;">' . esc_html__( 'No bank accounts configured.', 'technoviable-multi-bank-manual-payment' ) . '</p></span>';
                }
                ?>
            </div>
            
            <?php if ( count( $banks ) > 1 ) : ?>
            <?php endif; ?>


            <div class="ald-upload-section" style="margin-top:20px;">
                <label class="ald-upload-label" for="mbpm-payment-receipt">
                    <?php esc_html_e( 'Upload Payment Receipt (Required)', 'technoviable-multi-bank-manual-payment' ); ?> <span style="color:red;">*</span>
                </label>
                <input id="mbpm-payment-receipt" class="ald-file-input" type="file" name="mbpm_payment_receipt" accept="image/png,image/jpeg,image/jpg" required />
                <?php wp_nonce_field( 'mbpm_payment_upload', 'mbpm_payment_nonce' ); ?>
                <p style="font-size:12px; color:#64748b; margin-top:5px;">
                    <?php esc_html_e( 'Max: 5MB. Formats: PNG, JPG, JPEG.', 'technoviable-multi-bank-manual-payment' ); ?>
                </p>
            </div>

            <div class="ald-alert-box" style="margin-top:20px;">
                <p class="ald-alert-text">
                    <?php esc_html_e( 'Please pay the total amount and upload your payment receipt to confirm your order.', 'technoviable-multi-bank-manual-payment' ); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /* -----------------------------------------------------------
     *  PROCESS PAYMENT
     * -----------------------------------------------------------*/
    public function process_payment( $order_id ) {
        if ( ! isset( $_POST['mbpm_payment_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['mbpm_payment_nonce'] ), 'mbpm_payment_upload' ) ) {
            wc_add_notice( __( 'Security check failed.', 'technoviable-multi-bank-manual-payment' ), 'error' );
            return;
        }

        if ( ! isset( $_FILES['mbpm_payment_receipt'] ) || empty( $_FILES['mbpm_payment_receipt']['name'] ) ) {
            wc_add_notice( __( 'Please upload a payment receipt.', 'technoviable-multi-bank-manual-payment' ), 'error' );
            return;
        }

        $banks = $this->get_bank_accounts();
        $selected_bank_index = isset( $_POST['mbpm_selected_bank'] ) ? intval( $_POST['mbpm_selected_bank'] ) : 0;

        if ( count( $banks ) > 1 ) {
            if ( $selected_bank_index === '' || $selected_bank_index < 0 || ! isset( $banks[ $selected_bank_index ] ) ) {
                wc_add_notice( __( 'Please select a bank account.', 'technoviable-multi-bank-manual-payment' ), 'error' );
                return;
            }
        }

        if ( empty( $banks ) ) {
            wc_add_notice( __( 'No bank accounts are configured.', 'technoviable-multi-bank-manual-payment' ), 'error' );
            return;
        }

        $allowed_mime_types = array( 'image/jpeg', 'image/png', 'image/jpg' );
        $file_name    = sanitize_file_name( $_FILES['mbpm_payment_receipt']['name'] );
        $file_info    = wp_check_filetype( $file_name, null );
        if ( ! in_array( $file_info['type'], $allowed_mime_types ) ) {
            wc_add_notice( __( 'Invalid file type.', 'technoviable-multi-bank-manual-payment' ), 'error' );
            return;
        }

        $file_size = isset( $_FILES['mbpm_payment_receipt']['size'] ) ? (int) $_FILES['mbpm_payment_receipt']['size'] : 0;
        if ( $file_size > 5242880 ) {
            wc_add_notice( __( 'File size exceeds 5MB limit.', 'technoviable-multi-bank-manual-payment' ), 'error' );
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $upload = wp_handle_upload( $_FILES['mbpm_payment_receipt'], array( 'test_form' => false ) );
        if ( isset( $upload['error'] ) ) {
            wc_add_notice( $upload['error'], 'error' );
            return;
        }

        $attachment_id = wp_insert_attachment( array(
            'guid'           => $upload['url'],
            'post_mime_type' => $upload['type'],
            'post_title'     => basename( $upload['file'] ),
            'post_status'    => 'inherit'
        ), $upload['file'], $order_id );

        if ( ! is_wp_error( $attachment_id ) ) {
            wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
            update_post_meta( $order_id, '_mbpm_payment_receipt_id', $attachment_id );
        }
        update_post_meta( $order_id, '_mbpm_payment_receipt_url', $upload['url'] );

        $selected_bank = $banks[$selected_bank_index];
        update_post_meta( $order_id, '_mbpm_selected_bank_index', $selected_bank_index );
        update_post_meta( $order_id, '_mbpm_selected_bank_name',    sanitize_text_field( $selected_bank['account_name'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_number',  sanitize_text_field( $selected_bank['account_number'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_holder',  sanitize_text_field( $selected_bank['account_holder'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_branch',  sanitize_text_field( $selected_bank['branch_name'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_routing', sanitize_text_field( $selected_bank['routing_number'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_swift',   sanitize_text_field( $selected_bank['swift_code'] ?? '' ) );
        update_post_meta( $order_id, '_mbpm_selected_bank_address', sanitize_textarea_field( $selected_bank['bank_address'] ?? '' ) );

        $order = wc_get_order( $order_id );
        $order->update_status( 'on-hold', __( 'Awaiting manual confirmation.', 'technoviable-multi-bank-manual-payment' ) );
        WC()->cart->empty_cart();

        return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
    }

    /* -----------------------------------------------------------
     *  ADMIN ORDER: DISPLAY RECEIPT
     * -----------------------------------------------------------*/
    public function display_payment_receipt_admin_order( $order ) {
        $receipt_url = get_post_meta( $order->get_id(), '_mbpm_payment_receipt_url', true );
        $receipt_id  = get_post_meta( $order->get_id(), '_mbpm_payment_receipt_id', true );
        $bank_name    = get_post_meta( $order->get_id(), '_mbpm_selected_bank_name',    true );
        $bank_number  = get_post_meta( $order->get_id(), '_mbpm_selected_bank_number',  true );
        $bank_holder  = get_post_meta( $order->get_id(), '_mbpm_selected_bank_holder',  true );
        $bank_branch  = get_post_meta( $order->get_id(), '_mbpm_selected_bank_branch',  true );
        $bank_routing = get_post_meta( $order->get_id(), '_mbpm_selected_bank_routing', true );
        $bank_swift   = get_post_meta( $order->get_id(), '_mbpm_selected_bank_swift',   true );
        $bank_address = get_post_meta( $order->get_id(), '_mbpm_selected_bank_address', true );

        echo '<div class="ald-admin-receipt-box" style="margin-top:20px; border:1px solid #cbd5e1; border-radius:8px; background:#fff; overflow:hidden; max-width:380px;">';

            if ( $bank_name ) {
                echo '<div style="padding:14px; background:#f1f5f9; border-bottom:1px solid #cbd5e1; font-weight:700; color:#334155; font-size:15px;">';
                    echo esc_html__( 'Paid via Bank', 'technoviable-multi-bank-manual-payment' );
                echo '</div>';
                echo '<table style="width:100%;border-collapse:collapse;padding:12px 15px;">';
                if ( $bank_name )    echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'Bank', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_name ) . '</td></tr>';
                if ( $bank_number )  echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'A/C Number', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_number ) . '</td></tr>';
                if ( $bank_holder )  echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'A/C Holder', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_holder ) . '</td></tr>';
                if ( $bank_branch )  echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'Branch', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_branch ) . '</td></tr>';
                if ( $bank_routing ) echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'Routing', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_routing ) . '</td></tr>';
                if ( $bank_swift )   echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'SWIFT Code', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_swift ) . '</td></tr>';
                if ( $bank_address ) echo '<tr><td style="padding:6px 8px;font-weight:600;color:#64748b;font-size:13px;">' . esc_html__( 'Address', 'technoviable-multi-bank-manual-payment' ) . '</td><td style="padding:6px 8px;font-weight:600;color:#1e293b;font-size:14px;">' . esc_html( $bank_address ) . '</td></tr>';
                echo '</table>';
            }

            if ( $receipt_url ) {
                echo '<div style="padding:14px; background:#f1f5f9; border-top:1px solid #cbd5e1; font-weight:700; color:#334155; font-size:15px;">';
                    echo esc_html__( 'Payment Receipt Verification', 'technoviable-multi-bank-manual-payment' );
                echo '</div>';
                echo '<div style="padding:15px; text-align:center; background:#fff;">';
                    echo '<div style="width:100%; height:200px; overflow:hidden; border-radius:4px; border:1px solid #e2e8f0; margin-bottom:15px; display:flex; align-items:center; justify-content:center; background:#f8fafc;">';
                        if ( $receipt_id ) {
                            echo wp_get_attachment_image( $receipt_id, 'medium', false, array( 'style' => 'max-width:100%; height:auto; object-fit:contain;' ) );
                        } else {
                            echo '<img src="' . esc_url( $receipt_url ) . '" style="max-width:100%; height:auto;" alt="Payment Receipt" />';
                        }
                    echo '</div>';
                    echo '<a href="' . esc_url( $receipt_url ) . '" target="_blank" class="button button-primary">' . esc_html__( 'View Full Image', 'technoviable-multi-bank-manual-payment' ) . '</a>';
                echo '</div>';
            }
        echo '</div>';
    }

    public function add_enctype_to_checkout_form( $form_tag ) {
        if ( strpos( $form_tag, 'enctype=' ) === false ) {
            $form_tag = str_replace( '<form', '<form enctype="multipart/form-data"', $form_tag );
        }
        return $form_tag;
    }
}