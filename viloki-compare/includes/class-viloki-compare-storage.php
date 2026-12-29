<?php
/**
 * The visitor's compare list.
 *
 * Guests:          cookie "viloki_compare_list" (comma separated product IDs).
 * Logged-in users: user meta "_viloki_compare_list" (array of product IDs).
 *
 * When a guest logs in, the cookie items are merged into the user meta. If the list is
 * longer than the maximum, the most recent items are kept.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_Storage {

    const COOKIE_NAME = 'viloki_compare_list';
    const META_KEY    = '_viloki_compare_list';

    public function __construct() {
        add_action( 'wp_login', array( $this, 'merge_guest_items_on_login' ), 10, 2 );
    }

    /**
     * Product IDs in the current visitor's list (oldest first). Products that are no
     * longer public are left out, so they don't count towards the maximum.
     *
     * @return int[]
     */
    public function get_items() {
        $user_id = get_current_user_id();
        $guest   = $this->read_cookie();

        if ( ! $user_id ) {
            return $this->normalize( $guest );
        }

        // A logged-in user may still carry a guest cookie (e.g. from a cached page): merge it once
        if ( $guest && ! headers_sent() ) {
            $this->merge_into_user( $user_id, $guest );
        }
        return $this->normalize( $this->read_meta( $user_id ) );
    }

    /**
     * Add a product. Adding an existing item changes nothing.
     *
     * @return true|WP_Error
     */
    public function add( $product_id ) {
        $product_id = (int) $product_id;

        if ( ! self::get_public_product( $product_id ) ) {
            return new WP_Error( 'viloki_compare_invalid_product', __( 'This product is not available.', 'viloki-compare' ), array( 'status' => 400 ) );
        }

        $items = $this->get_items();
        if ( in_array( $product_id, $items, true ) ) {
            return true;
        }

        if ( count( $items ) >= Viloki_Compare_Settings::max_items() ) {
            return new WP_Error( 'viloki_compare_full', self::full_message(), array( 'status' => 409 ) );
        }

        $items[] = $product_id;
        $this->save( $items );
        return true;
    }

    /**
     * Remove a product. Removing a missing item changes nothing.
     */
    public function remove( $product_id ) {
        $items = $this->get_items();
        if ( in_array( (int) $product_id, $items, true ) ) {
            $this->save( array_values( array_diff( $items, array( (int) $product_id ) ) ) );
        }
    }

    public static function full_message() {
        /* translators: %d: maximum number of products */
        return sprintf( __( 'You can compare up to %d products. Please remove one first.', 'viloki-compare' ), Viloki_Compare_Settings::max_items() );
    }

    public function merge_guest_items_on_login( $user_login, $user ) {
        $guest = $this->read_cookie();
        if ( $guest && $user instanceof WP_User ) {
            $this->merge_into_user( $user->ID, $guest );
        }
    }

    /**
     * The product, if every visitor may see it (published, no password), or null.
     */
    public static function get_public_product( $product_id ) {
        $product = $product_id > 0 ? wc_get_product( $product_id ) : null;
        if ( ! $product || ! self::is_public_post( $product->get_id() ) ) {
            return null;
        }
        // A variation is as public as its parent
        if ( $product->is_type( 'variation' ) && ! self::is_public_post( $product->get_parent_id() ) ) {
            return null;
        }
        return $product;
    }

    private static function is_public_post( $post_id ) {
        $post = get_post( $post_id );
        return $post && 'publish' === $post->post_status && '' === $post->post_password;
    }

    private function merge_into_user( $user_id, array $guest ) {
        update_user_meta( $user_id, self::META_KEY, $this->normalize( array_merge( $this->read_meta( $user_id ), $guest ) ) );
        $this->write_cookie( array() );
    }

    private function save( array $items ) {
        $user_id = get_current_user_id();
        if ( $user_id ) {
            update_user_meta( $user_id, self::META_KEY, $items );
        } else {
            $this->write_cookie( $items );
        }
    }

    private function read_cookie() {
        if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
            return array();
        }
        // Visitors can edit the cookie: never look up more products than a list can hold
        return array_slice( wp_parse_id_list( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ), 0, Viloki_Compare_Settings::MAX_ITEMS );
    }

    private function read_meta( $user_id ) {
        $items = get_user_meta( $user_id, self::META_KEY, true );
        return is_array( $items ) ? wp_parse_id_list( $items ) : array();
    }

    private function write_cookie( array $items ) {
        $value = implode( ',', $items );

        if ( $value ) {
            $_COOKIE[ self::COOKIE_NAME ] = $value; // keep the current request consistent
        } else {
            unset( $_COOKIE[ self::COOKIE_NAME ] );
        }

        if ( headers_sent() ) {
            return;
        }
        setcookie( self::COOKIE_NAME, $value, array(
            'expires'  => $items ? time() + 7 * DAY_IN_SECONDS : time() - YEAR_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ) );
    }

    /**
     * Unique, public products; the most recent ones if there are too many.
     *
     * @return int[]
     */
    private function normalize( array $items ) {
        $items = array_filter( array_unique( $items ), array( __CLASS__, 'get_public_product' ) );
        return array_slice( array_values( $items ), -Viloki_Compare_Settings::max_items() );
    }
}
