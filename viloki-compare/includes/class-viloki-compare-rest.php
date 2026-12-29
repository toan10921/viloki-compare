<?php
/**
 * REST API for the compare list.
 *
 *   GET    /wp-json/viloki/v1/compare[?embed=products]
 *   POST   /wp-json/viloki/v1/compare/items          { "product_id": 123 }
 *   DELETE /wp-json/viloki/v1/compare/items/123
 *   GET    /wp-json/viloki/v1/compare/products?ids=1,2,3   fixed table: [viloki_compare ids="1,2,3"]
 *
 * The endpoints are public: they only touch the current visitor's own list and only return
 * products everybody can see. Logged-in users must send the "X-WP-Nonce" header (wp_rest
 * nonce), otherwise WordPress handles the request as a guest one. Guests send no nonce, so
 * cached pages keep working. Responses are never cached.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_REST {

    const NAMESPACE_V1 = 'viloki/v1';

    /** @var Viloki_Compare_Storage */
    private $storage;

    public function __construct( Viloki_Compare_Storage $storage ) {
        $this->storage = $storage;
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        $product_id = array(
            'type'     => 'integer',
            'required' => true,
            'minimum'  => 1,
        );

        register_rest_route( self::NAMESPACE_V1, '/compare', array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => array( $this, 'get_list' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'embed' => array(
                    'type' => 'string',
                    'enum' => array( 'products' ),
                ),
            ),
        ) );

        register_rest_route( self::NAMESPACE_V1, '/compare/items', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array( $this, 'add_item' ),
            'permission_callback' => '__return_true',
            'args'                => array( 'product_id' => $product_id ),
        ) );

        register_rest_route( self::NAMESPACE_V1, '/compare/items/(?P<product_id>\d+)', array(
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => array( $this, 'remove_item' ),
            'permission_callback' => '__return_true',
            'args'                => array( 'product_id' => $product_id ),
        ) );

        register_rest_route( self::NAMESPACE_V1, '/compare/products', array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => array( $this, 'get_products' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'ids' => array(
                    'type'     => 'array',
                    'items'    => array( 'type' => 'integer' ),
                    'required' => true,
                    'maxItems' => Viloki_Compare_Settings::MAX_ITEMS,
                ),
            ),
        ) );
    }

    public function get_list( WP_REST_Request $request ) {
        $data = $this->state();
        if ( 'products' === $request['embed'] ) {
            $data += $this->table( $data['items'] );
        }
        return $this->respond( $data );
    }

    public function add_item( WP_REST_Request $request ) {
        $result = $this->storage->add( $request['product_id'] );
        return is_wp_error( $result ) ? $result : $this->respond( $this->state(), 201 );
    }

    public function remove_item( WP_REST_Request $request ) {
        $this->storage->remove( $request['product_id'] );
        return $this->respond( $this->state() );
    }

    public function get_products( WP_REST_Request $request ) {
        return $this->respond( $this->table( wp_parse_id_list( $request['ids'] ) ) );
    }

    private function state() {
        $items = $this->storage->get_items();
        return array(
            'items'     => $items,
            'count'     => count( $items ),
            'max_items' => Viloki_Compare_Settings::max_items(),
        );
    }

    /**
     * Everything needed to draw the table: title, rows (fields) and columns (products).
     */
    private function table( array $product_ids ) {
        // WooCommerce doesn't load the customer for REST requests; prices may depend on it
        // (taxes by location, prices by role...)
        if ( function_exists( 'wc_load_cart' ) && null === WC()->customer ) {
            wc_load_cart();
        }

        $active = Viloki_Compare_Settings::active_fields();
        $fields = array();
        foreach ( $active as $key => $label ) {
            $fields[] = array(
                'key'   => $key,
                'label' => $label,
            );
        }

        $products = array();
        foreach ( $product_ids as $product_id ) {
            $product = Viloki_Compare_Storage::get_public_product( $product_id );
            if ( $product ) {
                $products[] = $this->prepare_product( $product, array_keys( $active ) );
            }
        }

        return array(
            'title'    => Viloki_Compare_Settings::get( 'table_title' ),
            'fields'   => $fields,
            'products' => $products,
        );
    }

    private function prepare_product( WC_Product $product, array $field_keys ) {
        $can_ajax = $product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock();

        $cells = array();
        foreach ( $field_keys as $key ) {
            // Drawn by React from the data below
            if ( ! in_array( $key, array( 'image', 'title', 'add-to-cart' ), true ) ) {
                $cells[ $key ] = $this->cell_html( $product, $key );
            }
        }

        $size = 'thumbnail' === Viloki_Compare_Settings::get( 'image_format' ) ? 'thumbnail' : 'full';

        return array(
            'id'         => $product->get_id(),
            'name'       => $product->get_name(),
            'permalink'  => $product->get_permalink(),
            'image_html' => in_array( 'image', $field_keys, true ) ? $product->get_image( $size ) : '',
            'cells'      => (object) $cells,
            'cart'       => array(
                'ajax'     => $can_ajax, // can be added without choosing options
                'external' => $product->is_type( 'external' ),
                // add_to_cart_url() of a simple product is relative to the current request,
                // i.e. to this REST route: build it from the product page instead
                'url'      => $can_ajax ? add_query_arg( 'add-to-cart', $product->get_id(), $product->get_permalink() ) : $product->add_to_cart_url(),
                'text'     => $product->add_to_cart_text(),
            ),
        );
    }

    /**
     * Safe HTML of one table cell.
     */
    private function cell_html( WC_Product $product, $key ) {
        switch ( $key ) {
            case 'price':
            case 'repeat-price':
                $html = '<div class="viloki-compare-price">' . $product->get_price_html() . '</div>';
                break;

            case 'description':
                $text = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
                $html = esc_html( wp_trim_words( strip_shortcodes( $text ), 20 ) );
                break;

            case 'sku':
                $html = esc_html( $product->get_sku() );
                break;

            case 'availability':
                $availability = $product->get_availability();
                $html         = sprintf(
                    '<span class="viloki-compare-stock %s">%s</span>',
                    esc_attr( $availability['class'] ),
                    // WooCommerce gives no text for "in stock" without stock management
                    $availability['availability'] ? wp_kses_post( $availability['availability'] ) : esc_html__( 'In stock', 'viloki-compare' )
                );
                break;

            case 'weight':
                $html = $product->has_weight() ? esc_html( wc_format_weight( $product->get_weight() ) ) : '';
                break;

            case 'dimensions':
                $html = $product->has_dimensions() ? esc_html( html_entity_decode( wc_format_dimensions( $product->get_dimensions( false ) ) ) ) : '';
                break;

            case 'brand':
                $brands = get_the_terms( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(), 'product_brand' );
                $html   = is_array( $brands ) ? esc_html( implode( ', ', wp_list_pluck( $brands, 'name' ) ) ) : '';
                break;

            case 'rating':
                $html = wc_get_rating_html( $product->get_average_rating() );
                break;

            default: // product attribute
                $html = esc_html( $product->get_attribute( $key ) );
        }

        return '' === (string) $html ? '-' : $html;
    }

    private function respond( array $data, $status = 200 ) {
        $response = new WP_REST_Response( $data, $status );
        $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
        return $response;
    }
}
