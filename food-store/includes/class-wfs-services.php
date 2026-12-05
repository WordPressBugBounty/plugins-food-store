<?php
/**
 * FoodStore services related functions and actions.
 *
 * @package FoodStore/Classes
 * @since   1.0
 */

defined( 'ABSPATH' ) || exit;

class WFS_Services {

	public $default_type;

    /** 
     * Constructor of Services Class
     */
    public function __construct() {

        $this->default_type = wfs_get_default_service_type();
        
        $checkout_option    = get_option( '_wfs_enable_checkout_fields', 'yes' );

        add_action( 'init', array( $this, 'set_default_cookies') );

        if ( wfs_is_service_enabled() && 'yes' == $checkout_option ) {
			add_filter( 'woocommerce_form_field_checkout_asap_fields', array( $this, 'woocommerce_form_field_checkout_asap_fields' ), 99, 4 );
            add_action( 'wp_enqueue_scripts', array( $this, 'checkout_enqueue' ) );
            add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'checkout_fields' ) );
            add_action( 'woocommerce_checkout_process', array( $this, 'process_checkout_fields' ) );
            add_action( 'woocommerce_before_checkout_process', array( $this, 'sync_checkout_service_type' ) );
        }

        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_services_meta' ), 20 );

        if ( wfs_is_service_enabled() ) {
            add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_service_slot' ), 10, 2 );
            add_action( 'woocommerce_order_details_after_order_table_items', array( $this, 'receipt_services_meta') );
            add_action( "woocommerce_email_after_order_table", array ($this, 'email_services_meta'), 10, 3 );
            add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'admin_services_meta' ) );
            add_filter( 'manage_edit-shop_order_columns', array( $this , 'wfs_order_services_column' ), 99 );
            add_action( 'manage_shop_order_posts_custom_column', array( $this, 'wfs_order_services_data' ), 10 );

            // Order listing columns when HPOS (custom order tables) is enabled.
            add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'wfs_order_services_column' ), 99 );
            add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'wfs_order_services_data' ), 10, 2 );
        }
    }

    /**
     * Set default cookies depending upon admin settings.
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function set_default_cookies() {

        $service_modal_option   = get_option( '_wfs_service_modal_option', 'auto' );
        $time_format            = get_option( 'time_format', true );
        
        if ( ! headers_sent() ) {
            
            if( ! isset( $_COOKIE['service_type'] ) && 'auto' == $service_modal_option ) {
            
                // Update Service Type Cookie
                setcookie( 'service_type', $this->default_type, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
            }

            if( ! isset( $_COOKIE['service_date'] ) ) {

                $service_type = isset( $_COOKIE['service_type'] ) ? wfs_sanitize_service_type( wp_unslash( $_COOKIE['service_type'] ), $this->default_type ) : $this->default_type; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against service allowlist.
                $current_time = current_time( 'timestamp' );
                $service_date = date_i18n( 'Y-m-d', $current_time );
                $service_date = apply_filters( 'wfs_get_auto_available_date', $service_date, $service_type );

                // Update Service Date Cookie
                setcookie( 'service_date', $service_date, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
        
            } 
            else {
                $service_date = sanitize_text_field( wp_unslash( $_COOKIE['service_date'] ) );
            }

            
            if( ! empty( $service_date ) && ! isset( $_COOKIE['service_time'] ) && 'auto' == $service_modal_option ) {

                $service_type   = isset( $_COOKIE['service_type'] ) ? wfs_sanitize_service_type( wp_unslash( $_COOKIE['service_type'] ), $this->default_type ) : $this->default_type; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against service allowlist.
                $service_times  = wfs_get_store_timing( $service_type );

                if( ! empty( $service_times ) ) {

                    $service_time   = date_i18n( $time_format, $service_times[0] );
                    $service_time   = apply_filters( 'wfs_get_auto_available_time', $service_time, $service_date, $service_type );

                    // Update Service Time Cookie
                    setcookie( 'service_time', $service_time, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
                }
            }
        }
        
    }

    /**
     * Redirect based on service type scripts in checkout page.
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function checkout_enqueue() {

        if ( ! apply_filters( 'wfs_checkout_show_services', true ) ) 
            return;

        global $woocommerce;

        $checkout_url   = wc_get_checkout_url();
        $pickup_url     = $checkout_url . '?type=pickup';
        $delivery_url   = $checkout_url . '?type=delivery';

        if ( is_checkout() ) {

            wp_enqueue_script('jquery-ui-datepicker');

            $service_html = 'jQuery(function($) {

                $("input[name=\'wfs_service_type\']").on("change",function() {
                    if($("input[name=\'wfs_service_type\']:checked").val() == "pickup") {
                        window.location = "'.$pickup_url.'";
                    } else if($("input[name=\'wfs_service_type\']:checked").val() == "delivery") {
                        window.location = "'.$delivery_url.'";
                    }
                });
            });';

           wp_add_inline_script( 'jquery-ui-datepicker', $service_html );
        }
    }

    /**
     * Show available service type and time options in 
     * Checkout page. loaded from cookies if set already.
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function checkout_fields() {

        if ( ! apply_filters( 'wfs_checkout_show_services', true ) ) 
            return;

        $requested_type = isset( $_GET['type'] ) ? wfs_sanitize_service_type( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public service type in the checkout URL, validated against service allowlist.

        if ( '' !== $requested_type ) {
            $service_type = $requested_type;
            setcookie( 'service_type', $service_type, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
        } else {
            $service_type = isset( $_COOKIE['service_type'] ) ? wfs_sanitize_service_type( wp_unslash( $_COOKIE['service_type'] ), $this->default_type ) : $this->default_type; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against service allowlist.
        }

        $service_time = isset( $_COOKIE['service_time'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['service_time'] ) ) : '';
        $service_date = wfs_get_default_service_date();
        $show_service = wfs_get_available_services();
        

        echo '<div id="wfs_checkout_fields">';
        do_action( 'wfs_before_checkout_fields' );

        switch( $show_service ) {

          case 'all':
            woocommerce_form_field( 'wfs_service_type', array(
              'type'          => 'radio',
              'required'      =>'true',
              'class'         => array('wfs_co_service_type'),
              'label'         => __('Service Type','food-store'),
              'default'       => $service_type,
              'checked'       => 'checked',
              'options'       => array(
                'pickup'        => wfs_get_service_label('pickup'),
                'delivery'      => wfs_get_service_label('delivery'),
              )
            ));
            break;

          case 'delivery':
            woocommerce_form_field( 'wfs_service_type', array(
                'type'          => 'radio',
                'required'      =>'true',
                'class'         => array( 'wfs_co_service_type delivery_only' ),
                'label'         => __( 'Service Type', 'food-store' ),
                'default'       => 'delivery',
                'checked'       => 'checked',
                'options'       => array(
                    'delivery'      => wfs_get_service_label('delivery'),
                )
            ));
            break;
            
          case 'pickup':
            woocommerce_form_field( 'wfs_service_type', array(
                'type'          => 'radio',
                'required'      =>'true',
                'class'         => array('wfs_co_service_type pickup_only' ),
                'label'         => __( 'Service Type', 'food-store' ),
                'default'       => 'pickup',
                'checked'       => 'checked',
                'options'       => array(
                    'pickup'        => wfs_get_service_label('pickup'),
                )
            ));
            break;
        }

        // Getting available times
        $timings = $this->get_service_times( $service_type );
        if ( empty( $timings ) ) {
          $default_no_slot_message  = __( 'Slots unavailable for selected Date!', 'food-store' );
          $no_slot_message          = get_option( '_wfs_no_slot_message', $default_no_slot_message );
          $timings = array( '' => $no_slot_message );
        }

        $enable_asap  = ( get_option( '_wfs_enable_asap' ) == 'yes' ) ? true : false;

		if ( $enable_asap ) {
		    woocommerce_form_field( 'wfs_asap_service_fields', array(
            'type'          => 'checkout_asap_fields',
            'required'      => 'true',
            'default'       => '',
            'class'         => array( 'wfs_checkout_asap_fields' ),
            'input_class'   => array( 'input-text' ),
            'label'         => __( 'Date', 'food-store' ),
        	));
          
          if ( '' !== $requested_type ) {
            $asap_label   = get_option( '_wfs_asap_label', true );
            $service_later_class = ( $asap_label !== $service_time ) ? 'active show' : '';
            echo '<div class="tab-content">';
            echo '<div class="tab-pane ' . esc_attr( $service_later_class ) . ' "
    id="' . esc_attr( $service_type ) . '_asap" role="tabpanel" aria-labelledby="' . esc_attr( $service_type ) . '_asap-tab">';
            echo '</div>';
            echo '<div class="tab-pane"
    id="' . esc_attr( $service_type ) . '_schedule" role="tabpanel" aria-labelledby="' . esc_attr( $service_type ) . '_schedule-tab">';
            woocommerce_form_field( 'wfs_service_date', array(
              'type'          => 'select',
              'required'      => 'true',
              'default'       => $service_date,
              'class'         => array( 'wfs_co_service_date' ),
              'input_class'   => array( 'input-text' ),
              'label'         => __( 'Date', 'food-store' ),
              'options'       => $this->get_service_dates( $service_type )
            ));
            woocommerce_form_field( 'wfs_service_time', array(
              'type'          => 'select',
              'required'      => 'true',
              'default'       => $service_time,
              'class'         => array( 'wfs_co_service_time' ),
              'input_class'   => array( 'input-text' ),
              'label'         => __( 'Time', 'food-store' ),
              'options'       => $timings
            ));      
            echo '</div>';
            echo '</div>';
          }
				}
        else {
          woocommerce_form_field( 'wfs_service_date', array(
            'type'          => 'select',
            'required'      => 'true',
            'default'       => $service_date,
            'class'         => array( 'wfs_co_service_date' ),
            'input_class'   => array( 'input-text' ),
            'label'         => __( 'Date', 'food-store' ),
            'options'       => $this->get_service_dates( $service_type )
        ));
				
        woocommerce_form_field( 'wfs_service_time', array(
            'type'          => 'select',
            'required'      => 'true',
            'default'       => $service_time,
            'class'         => array( 'wfs_co_service_time' ),
            'input_class'   => array( 'input-text' ),
            'label'         => __( 'Time', 'food-store' ),
            'options'       => $timings
        ));
        }

        do_action( 'wfs_after_checkout_fields' );
        echo '</div>';
    }

    /**
     * Get the list of available service dates
     *
     * @author FoodStore
     * @since 1.1
     * @return arr $date_range
     */
    public function get_service_dates( $service_type ) {

        $current_date = date_i18n( 'Y-m-d');
        $preorder_date = date_i18n( 'Y-m-d', strtotime( '+1 days' ) );

        $date_range = $formatted_date = $raw_date = [];
        $date_range = $this->create_date_range( $current_date, $preorder_date );

        $date_range = apply_filters( 'wfs_checkout_date_range', $date_range, $service_type  );

        return $date_range;
    }

    /**
     * Prepare the date range from available dates 
     *
     * @author FoodStore
     * @since 1.1
     * @return arr $range
     */
    public function create_date_range( $startDate, $endDate ) {

        $begin      = new DateTime( $startDate );
        $end        = new DateTime( $endDate );

        $interval   = new DateInterval('P1D');
        $date_range = new DatePeriod( $begin, $interval, $end );

        $range = [];

        foreach( $date_range as $date ) {

            $raw_date = $date->format( 'Y-m-d' );
            $formatted_date = $date->format( get_option('date_format') );
            $range[$raw_date] = $formatted_date;
        }

        return $range;
    }

    /**
     * Get available service time strings based on admin settings
     *
     * @author FoodStore
     * @since 1.1
     * @param string $service_type Service type.
     * @param string $service_date Optional. Service date (Y-m-d). Defaults to the selected service date.
     * @return arr $timings
     */
    public function get_service_times( $service_type, $service_date = '' ) {

      $get_store_hours  = wfs_get_store_timing( $service_type );
      $time_format      = wfs_get_store_time_format();

      $timings = [];

      if ( !empty( $get_store_hours ) && is_array( $get_store_hours ) ) :
        foreach( $get_store_hours as $store_time ) :
          $store_time = gmdate( $time_format, $store_time );
          $timings[$store_time] = $store_time;
        endforeach;
      endif;

      if ( '' === $service_date ) {
        $service_date = wfs_get_default_service_date();
      }
      $timings = apply_filters( 'wfs_render_checkout_service_timings', $timings, $service_type, $service_date );

      return $timings;
    }

    /**
     * Use the service type selected on the checkout form for the whole checkout request
     *
     * Shipping rates, the minimum order amount and the saved order meta all read
     * the `service_type` cookie. Syncing the posted value into the cookie before
     * WooCommerce recalculates totals and validates the order keeps them consistent,
     * so an order can't be validated as one service type and saved as another.
     *
     * @author FoodStore
     * @since 1.5.6
     * @return void
     */
    public function sync_checkout_service_type() {

        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by WooCommerce before this hook, value validated against service allowlist.
        $posted_type = ! empty( $_POST['wfs_service_type'] ) ? wfs_sanitize_service_type( wp_unslash( $_POST['wfs_service_type'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if ( '' === $posted_type || ! wfs_is_service_type_available( $posted_type ) ) {
            return;
        }

        $_COOKIE['service_type'] = $posted_type;

        if ( ! headers_sent() ) {
            setcookie( 'service_type', $posted_type, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
        }
    }

    /**
     * Get the service type, date and time used for the current checkout
     *
     * The service type comes from the cookie, which `sync_checkout_service_type()`
     * aligns with the checkout form. Date and time prefer the posted checkout fields
     * and fall back to the cookies set by the service modal.
     *
     * @author FoodStore
     * @since 1.5.6
     * @return array { type, date, time }
     */
    private function get_checkout_service_values() {

        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by WooCommerce checkout, service type validated against service allowlist.
        $service_type = isset( $_COOKIE['service_type'] ) ? wfs_sanitize_service_type( wp_unslash( $_COOKIE['service_type'] ) ) : '';
        if ( '' === $service_type && ! empty( $_POST['wfs_service_type'] ) ) {
            $service_type = wfs_sanitize_service_type( wp_unslash( $_POST['wfs_service_type'] ) );
        }

        $service_date = ! empty( $_POST['wfs_service_date'] ) ? sanitize_text_field( wp_unslash( $_POST['wfs_service_date'] ) ) : ( isset( $_COOKIE['service_date'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['service_date'] ) ) : '' );
        $service_time = ! empty( $_POST['wfs_service_time'] ) ? sanitize_text_field( wp_unslash( $_POST['wfs_service_time'] ) ) : ( isset( $_COOKIE['service_time'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['service_time'] ) ) : '' );
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        return array(
            'type' => $service_type,
            'date' => $service_date,
            'time' => $service_time,
        );
    }

    /**
     * Reject orders whose service date or time is not one the store offers
     *
     * Empty values and a closed store are reported by the existing checkout
     * checks, so they are skipped here.
     *
     * @author FoodStore
     * @since 1.5.6
     * @param array    $data   Posted checkout data.
     * @param WP_Error $errors Checkout validation errors.
     * @return void
     */
    public function validate_checkout_service_slot( $data, $errors ) {

        if ( wfs_check_store_closed() ) {
            return;
        }

        $values = $this->get_checkout_service_values();

        if ( '' === $values['type'] || '' === $values['date'] || '' === $values['time'] ) {
            return;
        }

        $is_valid = $this->is_valid_service_slot( $values['type'], $values['date'], $values['time'] );

        /**
         * Filters whether the selected service date and time are accepted at checkout.
         *
         * Use this when an extension offers dates or times that Food Store doesn't generate.
         *
         * @since 1.5.6
         * @param bool   $is_valid     Whether the slot is valid.
         * @param string $service_type Service type.
         * @param string $service_date Service date (Y-m-d).
         * @param string $service_time Service time.
         */
        $is_valid = apply_filters( 'wfs_is_valid_checkout_service_slot', $is_valid, $values['type'], $values['date'], $values['time'] );

        if ( ! $is_valid ) {
            $errors->add( 'wfs_service_slot', __( 'The selected service date or time is no longer available. Please choose another time for your order.', 'food-store' ) );
        }
    }

    /**
     * Check a service date and time against the slots offered at checkout
     *
     * @author FoodStore
     * @since 1.5.6
     * @param string $service_type Service type.
     * @param string $service_date Service date (Y-m-d).
     * @param string $service_time Service time.
     * @return bool
     */
    private function is_valid_service_slot( $service_type, $service_date, $service_time ) {

        $service_dates = $this->get_service_dates( $service_type );

        if ( ! is_array( $service_dates ) || ! array_key_exists( $service_date, $service_dates ) ) {
            return false;
        }

        if ( 'yes' === get_option( '_wfs_enable_asap' ) ) {
            $asap_labels = array( wfs_get_asap_label(), (string) get_option( '_wfs_asap_label', true ) );
            if ( in_array( $service_time, $asap_labels, true ) ) {
                return true;
            }
        }

        $store_hours = wfs_get_store_timing( $service_type );
        $timings     = $this->get_service_times( $service_type, $service_date );
        $timings     = is_array( $timings ) ? array_map( 'strval', array_keys( $timings ) ) : array();

        // Store hours are not configured, so there are no slots to check against.
        if ( ! is_array( $store_hours ) && empty( $timings ) ) {
            return true;
        }

        // The service modal formats slots with date_i18n(), which can be localized.
        if ( is_array( $store_hours ) ) {
            $time_format = wfs_get_store_time_format();
            foreach ( $store_hours as $store_time ) {
                $timings[] = date_i18n( $time_format, $store_time );
            }
        }

        return in_array( $service_time, $timings, true );
    }

    /**
     * Check for Service type and Time fields when order is processed
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function process_checkout_fields() {

      if( ! apply_filters( 'wfs_checkout_show_services', true ) ) 
        return; // Return as the fields are hidden at the 1st place.
      
      //bail out if store is closed
      if ( wfs_check_store_closed() ) {
        wc_add_notice( wfs_get_store_closed_message(), 'error' );
        return;
      }
          
      // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce before the woocommerce_checkout_process hook.
      if ( empty( $_POST['wfs_service_date'] ) )
        wc_add_notice( __( 'Please choose a date for your Order.', 'food-store' ), 'error' );

      if ( empty( $_POST['wfs_service_time'] ) )
        wc_add_notice( __( 'Please choose a time for your Order.', 'food-store' ), 'error' );
      // phpcs:enable WordPress.Security.NonceVerification.Missing

    }

    /**
     * Save service details to Order Meta
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function save_services_meta( $order_id ) {

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        // Save the same service values that shipping and checkout validation used.
        $service_values = $this->get_checkout_service_values();

        $order->update_meta_data( '_wfs_service_type', $service_values['type'] );
        $order->update_meta_data( '_wfs_service_date', $service_values['date'] );
        $order->update_meta_data( '_wfs_service_time', $service_values['time'] );

        // Save through the order CRUD so the data is stored with HPOS and legacy post storage.
        $order->save();

        // Empty the session for Service
        unset( $_COOKIE['service_type'] );
        unset( $_COOKIE['service_date'] );
        unset( $_COOKIE['service_time'] );

        // Unset Cookies
        setcookie( 'service_type', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );
        setcookie( 'service_date', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );
        setcookie( 'service_time', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );
    }

    /**
     * Display service details in Order Receipt from order meta
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function receipt_services_meta( $order ) {

        if( ! apply_filters( 'wfs_receipt_show_services', true ) ) 
            return;

        $service_type   = $order->get_meta( '_wfs_service_type', true );
        $service_date   = $order->get_meta( '_wfs_service_date', true );
        $service_time   = $order->get_meta( '_wfs_service_time', true );

        $date_format    = get_option('date_format');

        echo '<tr>';
        echo '<td><strong>' . esc_html__( 'Service Type:', 'food-store' ) . '</strong></td>';
        echo '<td><strong>' . esc_html( wfs_get_service_label( $service_type ) ) . '</strong></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<td><strong>' . esc_html__( 'Date:', 'food-store' ) . '</strong></td>';
        echo '<td><strong>' . esc_html( date_i18n( $date_format, strtotime( $service_date ) ) ) . '</strong></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<td><strong>' . esc_html__( 'Time:', 'food-store' ) . '</strong></td>';
        echo '<td><strong>' . esc_html( $service_time ) . '</strong></td>';
        echo '</tr>';
    }

    /**
     * Display service details in Email Notification from order meta
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function email_services_meta( $order, $sent_to_admin, $plain_text ) {

        if( ! apply_filters( 'wfs_email_notification_show_services', true ) ) 
            return;

        $service_type   = $order->get_meta( '_wfs_service_type', true );
        $service_date   = $order->get_meta( '_wfs_service_date', true );
        $service_time   = $order->get_meta( '_wfs_service_time', true );

        $date_format    = get_option('date_format');

        if( $plain_text ) {
            
            echo "\n";
            echo esc_html__( 'Service Type:', 'food-store' ) . " " . esc_html( wfs_get_service_label( $service_type ) ) . "\n";
            echo esc_html__( 'Date:', 'food-store' ) . " " . esc_html( date_i18n( $date_format, strtotime( $service_date ) ) ) . "\n";
            echo esc_html__( 'Time:', 'food-store' ) . " " . esc_html( $service_time ) . "\n";
        
        } else {

            echo '<div style="margin-bottom: 40px;">';
            echo '<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: Helvetica, Roboto, Arial, sans-serif;" border="1">';
            echo '<tbody>';
            echo '<tr>';
            echo '<td><strong>' . esc_html__( 'Service Type:', 'food-store' ) . '</strong></td>';
            echo '<td><strong>' . esc_html( wfs_get_service_label( $service_type ) ) . '</strong></td>';
            echo '</tr>';
            echo '<tr>';
            echo '<td><strong>' . esc_html__( 'Date:', 'food-store' ) . '</strong></td>';
            echo '<td><strong>' . esc_html( date_i18n( $date_format, strtotime( $service_date ) ) ) . '</strong></td>';
            echo '</tr>';
            echo '<tr>';
            echo '<td><strong>' . esc_html__( 'Time:', 'food-store' ) . '</strong></td>';
            echo '<td><strong>' . esc_html( $service_time ) . '</strong></td>';
            echo '</tr>';
            echo '</tbody>';
            echo '</table>';
            echo '</div>';
        }
    }

    /**
     * Display service details in admin order from order meta
     *
     * @author FoodStore
     * @since 1.1
     * @return void
     */
    public function admin_services_meta( $order ) {

        if( ! apply_filters( 'wfs_admin_order_detail_show_services', true ) ) 
            return;

        $service_type   = $order->get_meta( '_wfs_service_type', true );
        $service_date   = $order->get_meta( '_wfs_service_date', true );
        $service_time   = $order->get_meta( '_wfs_service_time', true );

        $date_format    = get_option('date_format');

        echo '<p>';
        echo '<strong>' . esc_html__( 'Service Type:', 'food-store' ) . '</strong> ' . esc_html( wfs_get_service_label( $service_type ) ) . '</br>';
        echo '<strong>' . esc_html__( 'Date:', 'food-store' ) . '</strong> ' . esc_html( date_i18n( $date_format, strtotime( $service_date ) ) ) . '</br>';
        echo '<strong>' . esc_html__( 'Time:', 'food-store' ) . '</strong> ' . esc_html( $service_time );
        echo '</p>';
    }

    /**
     * Setup service columns for Order Listing Page
     *
     * @author WP Scripts
     * @since 1.1
     * @param array $columns
     *
     * @return array $columns
     */
    public function wfs_order_services_column( $columns ) {

        if( ! apply_filters( 'wfs_admin_columns_show_services', true ) ) 
            return $columns;

        $columns['service_type'] = __( 'Service Type', 'food-store' );
        $columns['service_time'] = __( 'Service Time', 'food-store' );
    
        return $columns;
    }

   /** 
    * Add services data to the services columns
    * mentioned in Order Listing page
    *
    * @author WP Scripts
    * @since 1.1
    * @param string       $column   Column ID.
    * @param int|WC_Order  $order    Order object (HPOS screen) or empty (legacy screen).
    */
    public function wfs_order_services_data( $column, $order = null ) {

        if( ! apply_filters( 'wfs_admin_columns_show_services', true ) ) 
            return;

        if ( ! $order instanceof WC_Order ) {
            global $post;
            $order = $post ? wc_get_order( $post->ID ) : false;
        }

        if ( ! $order ) {
            return;
        }

        if ( 'service_type' === $column ) {
            $service_type = $order->get_meta( '_wfs_service_type', true );
            $service_type = !empty( $service_type ) ? $service_type : 'pickup';
            echo esc_html( wfs_get_service_label( $service_type ) );
        }

        if ( 'service_time' === $column ) {
            
            $service_time = $order->get_meta( '_wfs_service_time', true );
            
            if ( empty( $service_time ) ) {
                
                $time_format  = wfs_get_store_time_format();
                $date_created = $order->get_date_created();
                $service_time = $date_created ? date_i18n( $time_format, $date_created->getOffsetTimestamp() ) : '';
            }
            echo esc_html( $service_time );
        }
    }

	/** 
    * Render html to show asap option in the checkout page
    *
    * @author WP Scripts
    * @since 1.4.7
    * @param html $field
	* @param empty $key
	* @param array $args
	* @param string $value
	* @return html $field
    */
    public function woocommerce_form_field_checkout_asap_fields( $field, $key, $args, $value ) {
	    if ( isset( $args['type'] ) && !empty( $args['type'] ) ) {
		    if ( $args['type'] == 'checkout_asap_fields' ) {
                $service_type 	    = isset( $_GET['type'] ) ? wfs_sanitize_service_type( wp_unslash( $_GET['type'] ), 'pickup' ) : 'pickup'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public service type in the checkout URL, validated against service allowlist.
                $asap_label 		= wfs_get_asap_label();
			    $order_later_label 	= wfs_get_order_later_label();
			    $service_time 	    = isset( $_COOKIE['service_time'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['service_time'] ) ) : '';
                $field = '<ul class="form-row nav-tabs nav checkout-asap-block wfs-schedule-nav-group" role="tablist">
    		                <li class="nav-item">
      			                <a class="nav-link ' . esc_attr( wfs_selected_service_type( $service_type, $service_time, 'asap' ) ) . '  " data-toggle="tab" role="tab" aria-controls="' . esc_attr( $service_type ) . '_asap" aria-selected="true" >' . esc_html( $asap_label ) . '</a>
    			            </li>
    			            <li class="nav-item">
      			                <a class="nav-link ' . esc_attr( wfs_selected_service_type( $service_type, $service_time, 'schedule' ) ) . ' " data-toggle="tab" role="tab" aria-controls="' . esc_attr( $service_type ) . '_schedule" aria-selected="false">' . esc_html( $order_later_label ) . '</a>
    			            </li>
  			            </ul>
                    ';
		    }
	    }
		return $field; 
	}
	
}

new WFS_Services();