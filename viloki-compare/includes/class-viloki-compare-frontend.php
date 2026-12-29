<?php
/**
 * Compare buttons, [viloki_compare] shortcode and scripts.
 *
 * PHP prints the same neutral placeholders for every visitor, so pages can be fully
 * cached. build/frontend.js (source: src/frontend/) loads the visitor's list through the
 * REST API and draws the buttons, the popup and the table.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_Frontend {

    /** @var array<int,bool> Products whose single-page button was already printed. */
    private $single_rendered = array();

    /** @var int Product of the last "Compare button" block rendered (see add_compare_to_loop). */
    private $last_block_product = 0;

    public function __construct() {
        add_shortcode( 'viloki_compare', array( $this, 'render_table' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'template_redirect', array( $this, 'handle_full_screen_view' ) );

        // Shop / category pages
        add_action( 'woocommerce_after_shop_loop_item', array( $this, 'add_compare_to_loop' ), 15 );

        // Single product page, after the wishlist button
        add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'add_compare_to_single' ), 35 );

        // WooCommerce prints no add-to-cart form (so the hook above doesn't fire) for
        // out-of-stock or non-purchasable products: show the button after the stock notice
        add_action( 'init', array( $this, 'register_single_fallback' ), 99 );
    }

    public function register_single_fallback() {
        foreach ( array_keys( wc_get_product_types() ) as $type ) {
            add_action( 'woocommerce_' . $type . '_add_to_cart', array( $this, 'add_compare_to_single' ), 32 );
        }
    }

    public function enqueue_scripts() {
        wp_enqueue_style( 'viloki-compare-style', VILOKI_COMPARE_URL . 'assets/css/style.css', array(), VILOKI_COMPARE_VERSION );

        $asset = include VILOKI_COMPARE_DIR . 'build/frontend.asset.php';
        wp_enqueue_script( 'viloki-compare-frontend', VILOKI_COMPARE_URL . 'build/frontend.js', $asset['dependencies'], $asset['version'], true );

        // Nothing here depends on the visitor, except the nonce of logged-in users (guests'
        // pages may be cached, and WordPress rejects a stale nonce)
        wp_add_inline_script( 'viloki-compare-frontend', 'window.viloki_compare_vars = ' . wp_json_encode( array(
            'rest_url'      => esc_url_raw( rest_url( Viloki_Compare_REST::NAMESPACE_V1 . '/' ) ),
            'rest_nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
            'store_api_url' => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
            'style'         => Viloki_Compare_Settings::get( 'style' ),
            'label'         => $this->button_label(),
            'trigger'       => Viloki_Compare_Settings::get( 'trigger' ),
            'i18n'          => array(
                'added'         => __( 'Product added to comparison!', 'viloki-compare' ),
                'view'          => __( 'View comparison', 'viloki-compare' ),
                'full'          => Viloki_Compare_Storage::full_message(),
                'empty'         => __( 'No products selected for comparison.', 'viloki-compare' ),
                'loading'       => __( 'Loading…', 'viloki-compare' ),
                'load_error'    => __( 'Could not load the comparison.', 'viloki-compare' ),
                'retry'         => __( 'Try again', 'viloki-compare' ),
                'error'         => __( 'Something went wrong. Please try again.', 'viloki-compare' ),
                /* translators: %s: product name */
                'remove'        => __( 'Remove %s from comparison', 'viloki-compare' ),
                'close'         => __( 'Close', 'viloki-compare' ),
                'added_to_cart' => __( 'Product added to cart successfully!', 'viloki-compare' ),
                'cart_error'    => __( 'Could not add the product to your cart.', 'viloki-compare' ),
            ),
        ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
    }

    private function button_label() {
        $label = (string) Viloki_Compare_Settings::get( 'label' );
        return '' !== $label ? $label : __( 'Compare', 'viloki-compare' );
    }

    /* ------------------------------------------------------------------
     * Buttons
     * ------------------------------------------------------------------ */

    public function add_compare_to_loop() {
        global $product;

        // Not in related products / upsells of a product page
        if ( ! $product instanceof WC_Product || 'product' === Viloki_Compare_Settings::get( 'show_in' ) || is_product() ) {
            return;
        }

        // Block themes: WooCommerce fires this hook from a render_block filter, right after
        // each product of a product template. Skip it if the "Compare button" block was just
        // rendered for that product.
        if ( doing_filter( 'render_block' ) && $this->last_block_product === $product->get_id() ) {
            $this->last_block_product = 0;
            return;
        }

        echo $this->get_button_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in get_button_html()
    }

    public function add_compare_to_single() {
        global $product;

        if ( ! $product instanceof WC_Product || 'shop' === Viloki_Compare_Settings::get( 'show_in' ) ) {
            return;
        }
        if ( $this->claim_single( $product->get_id() ) ) {
            echo $this->get_button_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in get_button_html()
        }
    }

    /**
     * Button for the "Compare button" block. On a product page the main product gets one
     * button only: whichever of the block and the hooks comes first.
     */
    public function get_block_button_html( WC_Product $product ) {
        $product_id = $product->get_id();
        if ( is_product() && get_queried_object_id() === $product_id && ! $this->claim_single( $product_id ) ) {
            return '';
        }
        $this->last_block_product = $product_id;
        return $this->get_button_html( $product );
    }

    /**
     * True the first time it is called for a product.
     */
    private function claim_single( $product_id ) {
        if ( isset( $this->single_rendered[ $product_id ] ) ) {
            return false;
        }
        $this->single_rendered[ $product_id ] = true;
        return true;
    }

    private function get_button_html( WC_Product $product ) {
        // Drafts (previews), private and password protected products can't be compared
        if ( ! Viloki_Compare_Storage::get_public_product( $product->get_id() ) ) {
            return '';
        }
        return sprintf(
            '<div class="viloki-compare-button-container viloki-compare-style-%s" data-viloki-compare-button="%d"></div>',
            esc_attr( Viloki_Compare_Settings::get( 'style' ) ),
            $product->get_id()
        );
    }

    /* ------------------------------------------------------------------
     * Table
     * ------------------------------------------------------------------ */

    /**
     * [viloki_compare] shows the visitor's list, [viloki_compare ids="1,2,3"] a fixed table.
     */
    public function render_table( $atts = array() ) {
        $atts = shortcode_atts( array( 'ids' => '' ), $atts, 'viloki_compare' );
        $ids  = array_slice( array_filter( wp_parse_id_list( $atts['ids'] ) ), 0, Viloki_Compare_Settings::MAX_ITEMS );

        return sprintf(
            '<div class="viloki-compare-root" data-viloki-compare-table="%s"><p class="viloki-compare-message">%s</p><noscript><p class="viloki-compare-message">%s</p></noscript></div>',
            esc_attr( implode( ',', $ids ) ),
            esc_html__( 'Loading…', 'viloki-compare' ),
            esc_html__( 'Please enable JavaScript to compare products.', 'viloki-compare' )
        );
    }

    /**
     * /?viloki_compare=1: the table alone on the screen, used when there is no compare page.
     */
    public function handle_full_screen_view() {
        if ( ! isset( $_GET['viloki_compare'] ) || '1' !== $_GET['viloki_compare'] ) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        add_filter( 'show_admin_bar', '__return_false' );
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            <?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
                <title><?php esc_html_e( 'Compare products', 'viloki-compare' ); ?></title>
            <?php endif; ?>
            <?php wp_head(); ?>
        </head>
        <body <?php body_class( 'viloki-compare-full-screen' ); ?>>
            <a class="viloki-compare-close" href="<?php echo esc_url( home_url( '/' ) ); ?>" onclick="if (history.length > 1) { history.back(); return false; }" aria-label="<?php esc_attr_e( 'Close', 'viloki-compare' ); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"></path></svg>
            </a>
            <div class="viloki-compare-content"><?php echo $this->render_table(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render_table() ?></div>
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
        exit;
    }
}
