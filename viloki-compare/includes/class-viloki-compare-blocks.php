<?php
/**
 * Gutenberg blocks (metadata in blocks/<name>/block.json, editor UI in build/blocks.js):
 *
 *   viloki/compare-button    compare button of the current product
 *   viloki/compare           comparison table, same as the [viloki_compare] shortcode
 *   viloki/compare-counter   icon + number of products, linking to the compare page
 *
 * All three print cache-safe placeholders filled in the browser.
 *
 * Block Hooks insert the button after WooCommerce's "Add to cart" button in product
 * templates, and optionally the counter into the header.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_Blocks {

    /** @var Viloki_Compare_Frontend */
    private $frontend;

    public function __construct( Viloki_Compare_Frontend $frontend ) {
        $this->frontend = $frontend;
        add_action( 'init', array( $this, 'register' ) );
        add_filter( 'hooked_block_types', array( $this, 'hooked_blocks' ), 11, 4 ); // after the wishlist button (10)
    }

    public function register() {
        $asset = include VILOKI_COMPARE_DIR . 'build/blocks.asset.php';

        // Handles referenced by block.json ("editorScript", "editorStyle")
        wp_register_script( 'viloki-compare-blocks', VILOKI_COMPARE_URL . 'build/blocks.js', $asset['dependencies'], $asset['version'], true );
        wp_localize_script( 'viloki-compare-blocks', 'viloki_compare_blocks', array(
            'table_label'  => __( 'Product comparison', 'viloki-compare' ),
            'table_help'   => __( "The products in the visitor's compare list are shown here.", 'viloki-compare' ),
            'button_help'  => __( 'Shows the compare button of the current product. Use it in a product template or the single product template.', 'viloki-compare' ),
            'counter_help' => __( 'The number shown here is an example; visitors see the number of products in their compare list.', 'viloki-compare' ),
        ) );
        wp_register_style( 'viloki-compare-blocks-editor', VILOKI_COMPARE_URL . 'assets/css/blocks-editor.css', array(), VILOKI_COMPARE_VERSION );

        // Title / description given here too, so they are translated from the plugin's .mo file
        register_block_type( VILOKI_COMPARE_DIR . 'blocks/compare-button', array(
            'title'           => __( 'Compare button', 'viloki-compare' ),
            'description'     => __( 'Compare button for the current product.', 'viloki-compare' ),
            'render_callback' => array( $this, 'render_button' ),
        ) );
        register_block_type( VILOKI_COMPARE_DIR . 'blocks/compare', array(
            'title'           => __( 'Product comparison', 'viloki-compare' ),
            'description'     => __( "Table comparing the products in the visitor's compare list.", 'viloki-compare' ),
            'render_callback' => array( $this, 'render_table' ),
        ) );
        register_block_type( VILOKI_COMPARE_DIR . 'blocks/compare-counter', array(
            'title'           => __( 'Compare counter', 'viloki-compare' ),
            'description'     => __( 'Icon with the number of products in the compare list, linking to the compare page.', 'viloki-compare' ),
            'render_callback' => array( $this, 'render_counter' ),
        ) );
    }

    public function render_button( $attributes, $content, $block ) {
        // Product templates pass the product as context; the single product template relies
        // on the global product
        $product_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
        if ( ! $product_id ) {
            $global     = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
            $product_id = $global instanceof WC_Product ? $global->get_id() : (int) get_the_ID();
        }

        $product = $product_id ? wc_get_product( $product_id ) : null;
        $html    = $product ? $this->frontend->get_block_button_html( $product ) : '';

        return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
    }

    public function render_table() {
        return '<div ' . get_block_wrapper_attributes() . '>' . $this->frontend->render_table() . '</div>';
    }

    public function render_counter() {
        return '<div ' . get_block_wrapper_attributes() . '>'
            . '<a class="viloki-compare-counter" href="' . esc_url( Viloki_Compare_Settings::page_url() ) . '" aria-label="' . esc_attr__( 'Compare products', 'viloki-compare' ) . '">'
            . '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 4v6h-6M1 20v-6h6M3.51 9a9 9 0 0 1 14.83-3.35L23 10M20.49 15a9 9 0 0 1-14.83 3.35L1 14"></path></svg>'
            . '<span data-viloki-compare-counter="1"></span>'
            . '</a></div>';
    }

    /**
     * @param string[]                        $hooked   Block types hooked at this position.
     * @param string                          $position before / after / first_child / last_child.
     * @param string                          $anchor   Anchor block type.
     * @param array|WP_Post|WP_Block_Template $context  Template, template part, pattern or post.
     */
    public function hooked_blocks( $hooked, $position, $anchor, $context ) {
        if ( 'after' !== $position ) {
            return $hooked;
        }

        // Product templates (shop, categories...), but like the classic hook not related
        // products on a product page
        if (
            'woocommerce/product-button' === $anchor
            && 'product' !== Viloki_Compare_Settings::get( 'show_in' )
            && ! $this->is_related_products( $context )
        ) {
            $hooked[] = 'viloki/compare-button';
        }

        // Header: after the navigation. Off by default.
        if (
            'core/navigation' === $anchor
            && '1' === (string) Viloki_Compare_Settings::get( 'header_counter' )
            && $this->is_header( $context )
            && false === strpos( $this->context_content( $context ), 'wp:viloki/compare-counter' )
        ) {
            $hooked[] = 'viloki/compare-counter';
        }

        return $hooked;
    }

    private function is_related_products( $context ) {
        if ( $context instanceof WP_Block_Template ) {
            return 0 === strpos( $context->slug, 'single-product' );
        }
        return is_array( $context ) && isset( $context['slug'] ) && false !== strpos( $context['slug'], 'related-products' );
    }

    private function is_header( $context ) {
        if ( $context instanceof WP_Block_Template ) {
            return 'header' === $context->area;
        }
        // Patterns used as headers (e.g. Twenty Twenty-Five)
        return is_array( $context ) && (
            in_array( 'core/template-part/header', isset( $context['blockTypes'] ) ? (array) $context['blockTypes'] : array(), true )
            || in_array( 'header', isset( $context['categories'] ) ? (array) $context['categories'] : array(), true )
        );
    }

    private function context_content( $context ) {
        if ( is_array( $context ) ) {
            return isset( $context['content'] ) ? (string) $context['content'] : '';
        }
        if ( $context instanceof WP_Block_Template ) {
            return (string) $context->content;
        }
        return $context instanceof WP_Post ? (string) $context->post_content : '';
    }
}
