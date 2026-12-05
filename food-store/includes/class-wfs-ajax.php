<?php
/**
 * FoodStore WFS_AJAX. AJAX Event Handlers.
 *
 * @class   WFS_AJAX
 * @package FoodStore/Classes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WFS_Ajax class.
 */
class WFS_AJAX {

  /**
   * Hook in ajax handlers.
   *
   * @author Automatic
   * @since 1.0.0
   */
  public static function init() {
    
    add_action( 'init',               array( __CLASS__, 'define_ajax' ), 0 );
    add_action( 'template_redirect',  array( __CLASS__, 'do_wfs_ajax' ), 0 );
    
    self::add_ajax_events();
  }

  /**
   * Set WFS AJAX constant and headers.
   *
   * @author Automatic
   * @since 1.0.0
   */
  public static function define_ajax() {
    if ( ! empty( $_GET['wfs-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Endpoint routing only; each handler does its own checks.
      wfs_maybe_define_constant( 'DOING_AJAX', true );
      wfs_maybe_define_constant( 'WFS_DOING_AJAX', true );
      $GLOBALS['wpdb']->hide_errors();
    }
  }

  /**
   * Check for WFS Ajax request and fire action.
   *
   * @author Automatic
   * @since 1.0.0
   */
  public static function do_wfs_ajax() {
    global $wp_query;

    if ( ! empty( $_GET['wfs-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Endpoint routing only; each handler does its own checks.
      $wp_query->set( 'wfs-ajax', sanitize_text_field( wp_unslash( $_GET['wfs-ajax'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Endpoint routing only; each handler does its own checks.
    }

    $action = $wp_query->get( 'wfs-ajax' );

    if ( $action ) {
      self::wfs_ajax_headers();
      $action = sanitize_text_field( $action );
      do_action( 'wfs_ajax_' . $action );
      wp_die();
    }
  }

  /**
   * Send headers for WFS Ajax Requests.
   *
   * @author Automatic
   * @since 1.0.0
   */
  private static function wfs_ajax_headers() {
    if ( ! headers_sent() ) {
      send_origin_headers();
      send_nosniff_header();
      wfs_nocache_headers();
      header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
      header( 'X-Robots-Tag: noindex' );
      status_header( 200 );
    } elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
      headers_sent( $file, $line );
      _doing_it_wrong( __METHOD__, esc_html( "wfs_ajax_headers cannot set headers - headers already sent by {$file} on line {$line}" ), '1.0.0' );
    }
  }

  /**
   * AJAX Hook in methods
   * Uses WordPress ajax handlers
   *
   * @author Automatic
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function add_ajax_events() {

    $ajax_events_nopriv = array(
      'show_product_modal',
      'add_to_cart',
      'empty_cart',
      'product_remove_cart',
      'product_update_cart',
      'update_service_time',
      'validate_proceed_checkout',
      'render_service_options',
    );

    foreach ( $ajax_events_nopriv as $ajax_event ) {
      add_action( 'wp_ajax_' . $ajax_event, array( __CLASS__, $ajax_event ) );
      add_action( 'wp_ajax_nopriv_' . $ajax_event, array( __CLASS__, $ajax_event ) );
    }

    $ajax_events = array(
      'add_addon_category',
      'add_product_addon',
      'add_addon_row',
      'load_addon_child'
    );

    foreach ( $ajax_events as $ajax_event ) {
      add_action( 'wp_ajax_wfs_' . $ajax_event, array( __CLASS__, $ajax_event ) );
    }
  }

  /**
   * Verify the nonce of a state-changing frontend AJAX request
   *
   * Sends a JSON error (with fresh nonces so the page can retry) and stops
   * execution when the nonce is invalid.
   *
   * @author FoodStore
   * @since 1.5.6
   * @param string $action Nonce action.
   * @return void
   */
  private static function verify_ajax_nonce( $action ) {

    /**
     * Filters whether frontend AJAX nonces are verified.
     *
     * Only disable this when a full-page cache serves pages older than the
     * nonce lifetime and cannot be configured to exclude Food Store pages.
     *
     * @since 1.5.6
     * @param bool   $verify Whether to verify the nonce.
     * @param string $action Nonce action.
     */
    if ( ! apply_filters( 'wfs_verify_ajax_nonce', true, $action ) ) {
      return;
    }

    if ( false !== check_ajax_referer( $action, 'security', false ) ) {
      return;
    }

    $message = __( 'Your session has expired. Please try again.', 'food-store' );

    self::send_json_with_nonces( array(
      'status'         => 'error',
      'error_type'     => 'invalid_nonce',
      'status_message' => $message,
      'message'        => $message,
    ) );
    wp_die();
  }

  /**
   * Send a JSON response including refreshed frontend nonces
   *
   * Guest nonces change once the WooCommerce cart session starts, so the
   * frontend replaces its localized nonces with these after each request.
   *
   * @author FoodStore
   * @since 1.5.6
   * @param array $response Response data.
   * @return void
   */
  private static function send_json_with_nonces( $response ) {

    if ( is_array( $response ) ) {
      $response['nonces'] = wfs_get_ajax_nonces();
    }

    wp_send_json( $response );
  }

  /**
   * Add Addon Item to Product Row
   *
   * @author WP Scripts
   * @since 1.0.6
   */
  public static function add_product_addon() {

    check_ajax_referer( 'wfs-admin-addons', 'security' );

    ob_start();

    if ( !current_user_can( 'edit_products' ) || !isset( $_POST['taxonomy'], $_POST['i'] ) ) {
      wp_die( -1 );
    }

    $i             = absint( $_POST['i'] );
    $metabox_class = array();
    $taxonomy      = sanitize_text_field( wp_unslash( $_POST['taxonomy'] ) );
    $addon         = get_term_by( 'slug', $taxonomy, 'product_addon');

    if( $addon ) {
      $metabox_class[] = 'taxonomy';
      $metabox_class[] = $addon->slug;
    }

    include 'admin/views/html-product-addon.php';
    wp_die();
  }

  /**
   * Show Product Modal with Variations and Addons
   *
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function show_product_modal() {

    self::verify_ajax_nonce( 'product-modal' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    global $product;

    ob_start();

    $product_id = isset( $_POST['product_id'] ) ? absint($_POST['product_id']) : '';
    $cart_key   = isset( $_POST['cart_key'] ) ? sanitize_key( $_POST['cart_key'] ) : '';

    // Set default values if its a add to cart call
    $item_quantity  = 1;
    $item_action    = 'add_to_cart';
    $button_text    = wfs_modal_add_to_cart_text();
    $item_key       = '';
    $variation_id   = '';
    $special_note   = '';
    $item_price     = '';

    // Get Product Details
    $product  = $product_id ? wc_get_product( $product_id ) : false;

    // Only published products can be shown, unless the user can edit the product.
    if ( ! $product || ( 'publish' !== $product->get_status() && ! current_user_can( 'edit_post', $product->get_id() ) ) ) {
      ob_end_clean();
      wp_send_json( false );
    }

    $title    = $product->get_name();

    if( 'variable' == $product->get_type() ) {
      $item_price = $product->get_variation_price('min');
    } else {
      $item_price = $product->get_price();
    }

    if( ! empty( $cart_key ) ) {

      $cart_product   = WC()->cart->get_cart_item( $cart_key );

      // Update values if it's and Edit Cart Call
      $item_quantity  = absint( $cart_product['quantity'] );
      $item_action    = 'product_update_cart';
      $button_text    = wfs_modal_update_cart_text();
      $item_key       = $cart_key;
      $variation_id   = isset( $cart_product['variation_id'] ) ? $cart_product['variation_id'] : '';
      $special_note   = isset( $cart_product['special_note'] ) ? $cart_product['special_note'] : '';
    }

    wfs_get_template(
      'single-product/add-to-cart/item.php',
      array(
        'product'   => $product,
        'cart_key'  => $cart_key,
      )
    );

    $content = ob_get_contents();

    ob_get_clean();

    $response = apply_filters( 'wfs_ajax_load_item_popup', array(
      'content'       => $content,
      'title'         => $title,
      'price'         => wc_price($item_price),
      'raw_price'     => $item_price,
      'product_id'    => $product->get_id(),
      'product_type'  => $product->get_type(),
      'product_qty'   => $item_quantity,
      'action'        => $item_action,
      'action_text'   => $button_text,
      'item_key'      => $item_key,
      'variation_id'  => $variation_id,
      'special_note'  => $special_note,
    ) );

    wp_send_json( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /***
   * Ajax Add to Cart
   *
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function add_to_cart() {

    self::verify_ajax_nonce( 'add-to-cart' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    global $woocommerce;

    $product_id   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : '';
    $quantity     = isset( $_POST['quantity'] ) ? absint( $_POST['quantity']  ) : 1;
    $addon_data   = isset( $_POST['addon_data'] ) ? map_deep( wp_unslash( $_POST['addon_data'] ), 'sanitize_text_field' ) : array();
    $special_note = isset( $_POST['special_note'] ) ? sanitize_text_field( wp_unslash( $_POST['special_note'] ) ) : '';

    $addon_data   = apply_filters( 'wfs_addons_before_add_to_cart', $addon_data );
    
    $product_name   = '';
    $status         = '';
    $status_message = '';

    if ( !empty( $product_id ) && 'product' == get_post_type( $product_id ) ) {

      //Let developers use this hook to validate the product before adding to cart
      $validate_cart = apply_filters( 'wfs_before_add_to_cart', $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw request passed to the filter for backward compatibility; consumers sanitize what they use.
      $product = wc_get_product( $product_id );
      $product_name = $product->get_name();

      if( isset( $validate_cart['status'] ) && $validate_cart['status'] == 'error' ) {
        $response = array(
          'status_message'  => isset( $validate_cart['status_message'] ) ? $validate_cart['status_message'] : '',
          'status'          => isset( $validate_cart['status'] ) ? $validate_cart['status'] : '',
          'product_name'    => $product_name,
          'cart_content'    => isset( $validate_cart['cart_content'] ) ? $validate_cart['cart_content'] : '',
        );

        self::send_json_with_nonces( $response );
        wp_die();
      }

      $addon_items  = wfs_format_addons( $addon_data, $quantity, $product );
      
      if ( ! empty( $special_note ) && is_array( $addon_items ) ) {
        $addon_items['special_note'] = $special_note;
      }

      if ( 'simple' == $product->get_type() ) {
        
        if( ( $product->managing_stock() && $product->get_stock_quantity() < $quantity ) || ! $product->is_in_stock() ) {
          
          $cart_response = false;
          /* translators: %s: $product_name could not be added. Item is out of stock. */
          $status_message = sprintf( __( '%s could not be added. Item is out of stock.', 'food-store' ), $product_name );

        } else {
          
          $cart_response = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id = 0, $variation = array(), $addon_items );
        }
      }

      if ( 'variable' == $product->get_type() ) {

        $variation_data = isset( $_POST['postdata'] ) ? map_deep( wp_unslash( $_POST['postdata'] ), 'sanitize_text_field' ) : array();
        $variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : '';

        if ( ! empty( $variation_id ) ) {

          $variations = new WC_Product_Variable( $product_id );
          $variations = $variations->get_available_variations();
          $available_variation_ids = array();

          if ( is_array( $variations ) ) {
            $available_variation_ids = wp_list_pluck( $variations, 'variation_id' );
          }

          if ( in_array( $variation_id, $available_variation_ids ) ) {

            $selected_variations = array();

            foreach( $variation_data as $key => $variation_attr ) {
              if( strpos( $variation_attr['name'], 'attribute' ) !== false ) {
                $selected_variations[ $variation_attr['name'] ] = sanitize_text_field( $variation_attr['value'] );
              }
            }

            $var_obj = wc_get_product( $variation_id );

            if( ( $var_obj->managing_stock() && $var_obj->get_stock_quantity() < $quantity ) || ! $var_obj->is_in_stock() ) {
              
              $cart_response = false;
              /* translators: %s: $product_name could not be added. Item variation is out of stock. */
              $status_message = sprintf( __( '%s could not be added. Item variation is out of stock.', 'food-store' ), $product_name );

            } else {

              $cart_response = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $selected_variations, $addon_items );
            }
          }
        }
      }

      if ( !empty( $cart_response ) ) {
        $status = 'success';
        /* translators: %s: $product_name added to cart */
        $status_message = sprintf( __( '%s added to cart', 'food-store' ), $product_name );
      } else {
        $status = 'error';
      }
    }

    $cart_contents = wfs_get_cart_contents();

    $response = array(
      'status_message'  => $status_message,
      'status'          => $status,
      'product_name'    => $product_name,
      'cart_content'    => $cart_contents,
    );

    self::send_json_with_nonces( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Ajax update cart item
   *
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function product_update_cart() {

    self::verify_ajax_nonce( 'update-cart-item' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    global $woocommerce;

    $product_id   = isset( $_POST['product_id'] ) ? absint($_POST['product_id']) : '';
    $quantity     = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;
    $item_key     = isset( $_POST['item_key'] ) ? sanitize_key( $_POST['item_key'] ) : '';
    $addon_data   = isset( $_POST['addon_data'] ) ? map_deep( wp_unslash( $_POST['addon_data'] ), 'sanitize_text_field' ) : array();
    $variation_id = isset( $_POST['variation_id'] ) ? absint($_POST['variation_id']) : '';
    $special_note = isset( $_POST['special_note'] ) ? sanitize_text_field( wp_unslash( $_POST['special_note'] ) ) : '';

    $cart = WC()->cart->cart_contents;

    $addon_data   = apply_filters( 'wfs_addons_before_add_to_cart', $addon_data );

    $product_name   = '';
    $status         = '';
    $status_message = '';

    $cart_response = false;

    if ( !empty( $product_id ) && !empty( $item_key ) && wc_get_product( $product_id ) ) {

      $product = wc_get_product( $product_id );
      $product_name = $product->get_name();

      //Let developers use this hook to validate the product before adding to cart
      $validate_cart = apply_filters( 'wfs_before_add_to_cart', $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw request passed to the filter for backward compatibility; consumers sanitize what they use.

      if( is_array( $validate_cart ) && $validate_cart['status'] == 'error' ) {
        $response = array(
          'status_message'  => isset( $validate_cart['status_message'] ) ? $validate_cart['status_message'] : '',
          'status'          => isset( $validate_cart['status'] ) ? $validate_cart['status'] : '',
          'product_name'    => $product_name,
          'cart_content'    => isset( $validate_cart['cart_content'] ) ? $validate_cart['cart_content'] : '',
        );

        self::send_json_with_nonces( $response );
        wp_die();
      }

      $addon_items  = wfs_format_addons( $addon_data, $quantity, $product );

      if ( !empty( $special_note ) && is_array( $addon_items ) ) {
        $addon_items['special_note'] = $special_note;
      }

      if ( 'simple' == $product->get_type() ) {

        if( ( $product->managing_stock() && $product->get_stock_quantity() < $quantity ) || ! $product->is_in_stock() ) {
          
          $cart_response = false;
          /* translators: %s: $product_name could not be updated. Item is low in stock. */
          $status_message = sprintf( __( '%s could not be updated. Item is low in stock.', 'food-store' ), $product_name );

        } else {

          // Update Quantity
          $cart_response = $woocommerce->cart->set_quantity( $item_key, $quantity );

          // Update Item addons
          if( ! empty( $addon_items['addons'] ) ) {
            WC()->cart->cart_contents[$item_key]['addons'] = $addon_items['addons'];
          }
        }

        // Update special instruction
        $special_note = isset( $addon_items['special_note'] ) ? $addon_items['special_note'] : '';
        WC()->cart->cart_contents[$item_key]['special_note'] = $special_note;
      }

      if ( 'variable' == $product->get_type() ) {

        $variation_data = isset( $_POST['postdata'] ) ? map_deep( wp_unslash( $_POST['postdata'] ), 'sanitize_text_field' ) : array();
        $cart_variation_id = $cart[$item_key]['variation_id'];

        if ( ! empty( $variation_id ) ) {

          $var_obj = wc_get_product( $variation_id );

          if( ( $var_obj->managing_stock() && $var_obj->get_stock_quantity() < $quantity ) || ! $var_obj->is_in_stock() ) {
            
            $cart_response = false;
            /* translators: %s: $product_name could not be updated. Item variation is low in stock. */
            $status_message = sprintf( __( '%s could not be updated. Item variation is low in stock.', 'food-store' ), $product_name );

          } else {

            if ( $cart_variation_id == $variation_id ) {

              // Update quantity
              $cart_response = $woocommerce->cart->set_quantity( $item_key, $quantity );
              if( ! empty( $addon_items['special_note'] ) ) {
                WC()->cart->cart_contents[$item_key]['special_note'] = $addon_items['special_note'];
              }

              // Update Item addons
              WC()->cart->cart_contents[$item_key]['addons'] = $addon_items['addons'];

            } else {

             
            
              // Now add the new item
              $variations = new WC_Product_Variable( $product_id );
              $variations = $variations->get_available_variations();
              $available_variation_ids = array();

              if ( is_array( $variations ) ) {
                $available_variation_ids = wp_list_pluck( $variations, 'variation_id' );
              }

              if ( in_array( $variation_id, $available_variation_ids ) ) {

                $selected_variations = array();

                foreach( $variation_data as $key => $variation_attr ) {
                  if( isset( $variation_attr['name'], $variation_attr['value'] ) && strpos( $variation_attr['name'], 'attribute' ) !== false ) {
                    $selected_variations[ sanitize_title( $variation_attr['name'] ) ] = sanitize_text_field( $variation_attr['value'] );
                  }
                }

                $cart_response = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $selected_variations, $addon_items );

                // Remove the original item only once the new one has been added.
                if ( ! empty( $cart_response ) ) {
                  WC()->cart->remove_cart_item( $item_key );
                }
              }
            }
          }
        }
      }

      if ( !empty( $cart_response ) ) {
        $status = 'success';
        /* translators: %s: $product_name updated in cart */
        $status_message = sprintf( __( '%s updated in cart.', 'food-store' ), $product_name );
      } else {
        $status = 'error';
      }
    }

    // Updating Woocommerce Cart and Totals
    WC()->cart->calculate_totals();

    $cart_contents = wfs_get_cart_contents();

    $response = array(
      'status_message'  => $status_message,
      'status'          => $status,
      'product_name'    => $product_name,
      'cart_content'    => $cart_contents,
      'new_cart_key'    => $cart_response,
    );

    self::send_json_with_nonces( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Remove Product From Cart
   *
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function product_remove_cart() {

    self::verify_ajax_nonce( 'product-remove-cart' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    global $woocommerce;

    $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : '';
    $cart_key = isset( $_POST['cart_key'] ) ? sanitize_key( $_POST['cart_key'] ) : '';

    $status       = 'error';
    $product_name = '';
    $product      = ! empty( $product_id ) ? wc_get_product( $product_id ) : false;

    if ( $product && !empty( $cart_key ) ) {

      $product_name = $product->get_name();
      WC()->cart->remove_cart_item( $cart_key );

      $status = 'success';
    }

    $cart_contents = wfs_get_cart_contents();

    $response = array(
      'status'       => $status,
      'cart_content' => $cart_contents,
      /* translators: %s: $product_name removed from cart */
      'message'      =>  sprintf( __( '%s has been removed from cart', 'food-store' ), $product_name ),
    );

    self::send_json_with_nonces( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Empty Cart
   *
   * @author WP Scripts
   * @since 1.0.0
   */
  public static function empty_cart() {

    self::verify_ajax_nonce( 'empty-cart' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    ob_start();

    global $woocommerce;

    $woocommerce->cart->empty_cart();

    // Empty the session for Service
    unset( $_COOKIE['service_type'] );
    unset( $_COOKIE['service_date'] );
    unset( $_COOKIE['service_time'] );

    setcookie( 'service_type', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );
    setcookie( 'service_date', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );
    setcookie( 'service_time', '', time() - ( 15 * 60 ), COOKIEPATH, COOKIE_DOMAIN );

    $cart_contents = wfs_get_cart_contents();

    $response = array(
      'status'       => 'success',
      'cart_content' => $cart_contents,
    );

    self::send_json_with_nonces( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Update Service Type and Time
   *
   * @author WP Scripts
   * @since 1.1
   */
  public static function update_service_time() {

    self::verify_ajax_nonce( 'update-service-time' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::verify_ajax_nonce().

    $service_type = ! empty( $_POST['selected_service'] ) ? wfs_sanitize_service_type( wp_unslash( $_POST['selected_service'] ), wfs_get_default_service_type() ) : wfs_get_default_service_type(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against service allowlist.
    $service_time = ! empty( $_POST['selected_time'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_time'] ) ) : '';

    if ( ! wfs_is_service_type_available( $service_type ) ) {

      $status  = 'error';
      $message = __( 'The selected service is not available. Please choose another service.', 'food-store' );

    } elseif ( ! empty( $service_type ) && ! empty( $service_time ) ) {
      
      setcookie( 'service_type', $service_type, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );
      setcookie( 'service_time', $service_time, time() + 1800, COOKIEPATH, COOKIE_DOMAIN );

      $status = 'success';
      $message = '';

    } else {
      $status = 'error';
      $message = __( 'Please select a service time.', 'food-store' );
    }

    $response = array(
      'status'        => $status,
      'service_type'  => wfs_get_service_label($service_type),
      'service_time'  => $service_time,
      'message'       => $message
    );

    $response = apply_filters( 'wfs_service_details', $response, $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw request passed to the filter for backward compatibility; consumers sanitize what they use.

    self::send_json_with_nonces( $response );
    wp_die();
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Validate Proceed to Checkout
   *
   * @author WP Scripts
   * @since 1.0.10
   */
  public static function validate_proceed_checkout() {

    self::verify_ajax_nonce( 'proceed-checkout' );

    $response = wfs_pre_validate_order();
    $response = apply_filters( 'wfs_validate_proceed_checkout', $response );

    wp_send_json( $response );
    wp_die();
  }

  /**
   * Prepare Service date and Time options
   *
   * @author WP Scripts
   * @since 1.1.4
   */
  public static function render_service_options() {

    self::verify_ajax_nonce( 'service-options' );

    // Only extensions build service options; don't echo the request back when none is hooked.
    if ( ! has_filter( 'wfs_service_options' ) ) {
      wp_send_json( array() );
    }

    $get_response = apply_filters( 'wfs_service_options', $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Nonce verified in self::verify_ajax_nonce(); raw request passed to the filter for backward compatibility; consumers sanitize what they use.
    
    wp_send_json( $get_response );
    wp_die();
  }


  /**
   * Add Addon Category
   *
   * @author WP Scripts
   * @since 1.4
   */
  public static function add_addon_category() {

    check_ajax_referer( 'wfs-admin-addons', 'security' );

    ob_start();

    if ( !current_user_can( 'edit_products' ) || !isset( $_POST['product_id'] ) ) {
      wp_die( -1 );
    }

    $product_id    = absint( $_POST['product_id'] );

    include 'admin/views/html-product-new-addon-category.php';
    wp_die();
  }

  /**
   * Add Addon Row
   *
   * @author WP Scripts
   * @since 1.4
   */
  public static function add_addon_row() {

    check_ajax_referer( 'wfs-admin-addons', 'security' );

    ob_start();

    if ( !current_user_can( 'edit_products' ) || !isset( $_POST['product_id'] ) ) {
      wp_die( -1 );
    }

    $product_id    = absint( $_POST['product_id'] );

    include 'admin/views/html-product-new-addon.php';
    wp_die();
  }


  /**
   * Load Addon Child
   *
   * @author WP Scripts
   * @since 1.4
   */
  public static function load_addon_child() {

    check_ajax_referer( 'wfs-admin-addons', 'security' );

    ob_start();

    if ( !current_user_can( 'edit_products' ) || !isset( $_POST['product_id'] ) ) {
      wp_die( -1 );
    }

    $product_id       = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : NULL;
    $parent_addon_id  = isset( $_POST['parent_addon_id'] ) ? absint( $_POST['parent_addon_id'] ) : NULL;

    include 'admin/views/html-parent-child-addon.php';
    wp_die();
  }
}

WFS_AJAX::init();