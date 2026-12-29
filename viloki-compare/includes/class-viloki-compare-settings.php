<?php
/**
 * Plugin settings (option "viloki_compare_options") and the fields of the comparison table.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_Settings {

    const OPTION_NAME = 'viloki_compare_options';

    /** The number of products must stay reasonable: the guest list lives in a cookie. */
    const MIN_ITEMS = 2;
    const MAX_ITEMS = 20;

    /**
     * Default values, grouped by settings tab ("Reset Defaults" resets one tab).
     * compare_page_id is not here: resetting must not forget the page.
     */
    public static function defaults( $tab = '' ) {
        $defaults = array(
            'general' => array(
                'style'          => 'button', // button, link, checkbox
                'label'          => __( 'Compare', 'viloki-compare' ),
                'show_in'        => 'both',   // shop, product, both
                'trigger'        => 'add',    // add, click
                'max_items'      => 4,
                'header_counter' => '0',
            ),
            'tables'  => array(
                'table_title'  => __( 'Compare products', 'viloki-compare' ),
                'image_format' => 'original', // original, thumbnail
                // enabled field keys
                'fields'       => array( 'image', 'title', 'price', 'description', 'availability', 'add-to-cart', 'rating' ),
                'field_order'  => array(),    // every field key, in display order
            ),
        );

        if ( $tab ) {
            return isset( $defaults[ $tab ] ) ? $defaults[ $tab ] : array();
        }
        return array_merge( $defaults['general'], $defaults['tables'] );
    }

    public static function get( $key ) {
        $options = get_option( self::OPTION_NAME );
        if ( is_array( $options ) && isset( $options[ $key ] ) ) {
            return $options[ $key ];
        }
        $defaults = self::defaults();
        return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
    }

    public static function max_items() {
        return self::clamp_max_items( self::get( 'max_items' ) );
    }

    public static function clamp_max_items( $value ) {
        return min( self::MAX_ITEMS, max( self::MIN_ITEMS, (int) $value ) );
    }

    /**
     * All fields the table can show, key => label, in the order set by the admin.
     * Store attributes use their taxonomy (e.g. "pa_color") as key.
     */
    public static function available_fields() {
        $fields = array(
            'image'        => __( 'Image', 'viloki-compare' ),
            'title'        => __( 'Title', 'viloki-compare' ),
            'price'        => __( 'Price', 'viloki-compare' ),
            'description'  => __( 'Description', 'viloki-compare' ),
            'sku'          => __( 'SKU', 'viloki-compare' ),
            'availability' => __( 'Availability', 'viloki-compare' ),
            'weight'       => __( 'Weight', 'viloki-compare' ),
            'dimensions'   => __( 'Dimensions', 'viloki-compare' ),
        );
        if ( taxonomy_exists( 'product_brand' ) ) { // WooCommerce 9.6+
            $fields['brand'] = __( 'Brand', 'viloki-compare' );
        }
        foreach ( wc_get_attribute_taxonomies() as $attribute ) {
            $fields[ wc_attribute_taxonomy_name( $attribute->attribute_name ) ] = $attribute->attribute_label;
        }
        $fields += array(
            'add-to-cart'  => __( 'Add to cart', 'viloki-compare' ),
            'rating'       => __( 'Rating', 'viloki-compare' ),
            'repeat-price' => __( 'Repeat price', 'viloki-compare' ),
        );

        // Saved order first, then fields that are new since the last save
        $ordered = array();
        foreach ( (array) self::get( 'field_order' ) as $key ) {
            if ( isset( $fields[ $key ] ) ) {
                $ordered[ $key ] = $fields[ $key ];
            }
        }
        return $ordered + $fields;
    }

    /**
     * Fields enabled by the admin, key => label, in display order.
     */
    public static function active_fields() {
        return array_intersect_key( self::available_fields(), array_flip( (array) self::get( 'fields' ) ) );
    }

    /**
     * ID of the published compare page, or 0.
     */
    public static function page_id() {
        $page_id = (int) self::get( 'compare_page_id' );
        return ( $page_id && 'publish' === get_post_status( $page_id ) ) ? $page_id : 0;
    }

    /**
     * URL of the compare page, or of the built-in full screen view when there is no page.
     */
    public static function page_url() {
        $page_id = self::page_id();
        return $page_id ? get_permalink( $page_id ) : add_query_arg( 'viloki_compare', '1', home_url( '/' ) );
    }
}
