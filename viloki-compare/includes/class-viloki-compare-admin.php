<?php
/**
 * Settings page and automatic creation of the compare page.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Viloki_Compare_Admin {

    const OPTION_GROUP = 'viloki_compare_option_group';
    const MENU_SLUG    = 'viloki-compare';

    /** @var string */
    private $page_hook = '';

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_init', array( $this, 'maybe_create_compare_page' ) );
    }

    public function add_menu() {
        $this->page_hook = add_menu_page(
            __( 'Viloki Compare', 'viloki-compare' ),
            __( 'Viloki Compare', 'viloki-compare' ),
            'manage_options',
            self::MENU_SLUG,
            array( $this, 'render_page' ),
            'dashicons-products',
            56
        );
    }

    public function enqueue_scripts( $hook ) {
        if ( $hook !== $this->page_hook ) {
            return;
        }
        wp_enqueue_style( 'viloki-compare-admin', VILOKI_COMPARE_URL . 'assets/css/admin.css', array(), VILOKI_COMPARE_VERSION );
        wp_enqueue_script( 'viloki-compare-admin', VILOKI_COMPARE_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable' ), VILOKI_COMPARE_VERSION, true );
    }

    public function register_settings() {
        register_setting( self::OPTION_GROUP, Viloki_Compare_Settings::OPTION_NAME, array(
            'sanitize_callback' => array( $this, 'sanitize_options' ),
        ) );
    }

    /**
     * Runs on every update of the option, not only when the form is saved. The form sends
     * "_tab" (and "_reset" for the reset button): only that tab's settings are replaced.
     * Without "_tab" the input is the complete option (update_option() in this plugin, and
     * WordPress calling this a second time when it creates the option).
     */
    public function sanitize_options( $input ) {
        $input = is_array( $input ) ? $input : array();

        if ( ! isset( $input['_tab'] ) ) {
            return $this->clean( $input );
        }

        $saved = get_option( Viloki_Compare_Settings::OPTION_NAME );
        $saved = is_array( $saved ) ? $saved : array();
        $tab   = Viloki_Compare_Settings::defaults( (string) $input['_tab'] );

        if ( isset( $input['_reset'] ) ) {
            return $this->clean( array_diff_key( $saved, $tab ) );
        }

        // Unchecked checkboxes are not sent
        if ( 'tables' === $input['_tab'] ) {
            $input += array( 'fields' => array() );
        } else {
            $input += array( 'header_counter' => '0' );
        }
        $allowed = $tab + array( 'compare_page_id' => 0 );
        return $this->clean( array_merge( $saved, array_intersect_key( $input, $allowed ) ) );
    }

    /**
     * Keep known settings only, with valid values.
     */
    private function clean( array $options ) {
        $choices = array(
            'style'          => array( 'button', 'link', 'checkbox' ),
            'show_in'        => array( 'shop', 'product', 'both' ),
            'trigger'        => array( 'add', 'click' ),
            'header_counter' => array( '0', '1' ),
            'image_format'   => array( 'original', 'thumbnail' ),
        );

        $clean = array();
        foreach ( $options as $key => $value ) {
            if ( isset( $choices[ $key ] ) ) {
                if ( in_array( $value, $choices[ $key ], true ) ) {
                    $clean[ $key ] = $value;
                }
            } elseif ( 'label' === $key || 'table_title' === $key ) {
                $clean[ $key ] = sanitize_text_field( $value );
            } elseif ( 'max_items' === $key ) {
                $clean[ $key ] = Viloki_Compare_Settings::clamp_max_items( $value );
            } elseif ( 'compare_page_id' === $key ) {
                $clean[ $key ] = absint( $value );
            } elseif ( 'fields' === $key || 'field_order' === $key ) {
                $clean[ $key ] = array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) $value ) ) ) );
            }
        }
        return $clean;
    }

    /**
     * Create the compare page once; again only if it was deleted or trashed.
     */
    public function maybe_create_compare_page() {
        // admin_init also runs for visitors' admin-ajax.php requests
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $page_id = (int) Viloki_Compare_Settings::get( 'compare_page_id' );
        $status  = $page_id ? get_post_status( $page_id ) : false;
        if ( $status && 'trash' !== $status ) {
            return;
        }

        $page_id = $this->find_compare_page();
        if ( ! $page_id ) {
            $page_id = wp_insert_post( array(
                'post_title'     => __( 'Compare', 'viloki-compare' ),
                'post_name'      => 'compare',
                'post_content'   => '[viloki_compare]',
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'comment_status' => 'closed',
            ) );
        }

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            $options                    = get_option( Viloki_Compare_Settings::OPTION_NAME );
            $options                    = is_array( $options ) ? $options : array();
            $options['compare_page_id'] = $page_id;
            update_option( Viloki_Compare_Settings::OPTION_NAME, $options );
        }
    }

    /**
     * A published page that already shows the table (shortcode or block), or 0.
     */
    private function find_compare_page() {
        foreach ( array( '[viloki_compare]', '<!-- wp:viloki/compare ' ) as $content ) {
            $pages = get_posts( array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                's'              => $content,
                'sentence'       => true,
                'search_columns' => array( 'post_content' ),
                'numberposts'    => 1,
                'fields'         => 'ids',
            ) );
            if ( $pages ) {
                return (int) $pages[0];
            }
        }
        return 0;
    }

    /* ------------------------------------------------------------------
     * Settings page
     * ------------------------------------------------------------------ */

    public function render_page() {
        $tabs = array(
            'general' => array( __( 'General settings', 'viloki-compare' ), 'dashicons-admin-settings' ),
            'tables'  => array( __( 'Comparison tables', 'viloki-compare' ), 'dashicons-editor-table' ),
        );
        $active = isset( $_GET['tab'] ) && 'tables' === $_GET['tab'] ? 'tables' : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
        ?>
        <div class="wrap viloki-compare-admin">
            <h1 class="viloki-compare-admin-header">
                <span class="viloki-compare-logo">Viloki</span>
                <span class="viloki-compare-plugin-name">Compare</span>
            </h1>
            <?php settings_errors(); ?>

            <div class="viloki-compare-settings">
                <nav class="viloki-compare-nav">
                    <?php foreach ( $tabs as $tab => $info ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $tab ) ); ?>" class="viloki-compare-nav-tab <?php echo $tab === $active ? 'is-active' : ''; ?>">
                            <span class="dashicons <?php echo esc_attr( $info[1] ); ?>"></span> <?php echo esc_html( $info[0] ); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <form class="viloki-compare-form" method="post" action="options.php">
                    <?php settings_fields( self::OPTION_GROUP ); ?>
                    <input type="hidden" name="<?php echo esc_attr( $this->name( '_tab' ) ); ?>" value="<?php echo esc_attr( $active ); ?>">
                    <?php
                    if ( 'tables' === $active ) {
                        $this->render_table_settings();
                    } else {
                        $this->render_general_settings();
                    }
                    ?>
                    <div class="viloki-compare-submit">
                        <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Options', 'viloki-compare' ); ?></button>
                        <button type="submit" class="button viloki-compare-reset" formnovalidate name="<?php echo esc_attr( $this->name( '_reset' ) ); ?>" value="1"
                            data-confirm="<?php esc_attr_e( 'Reset the settings of this tab to their defaults?', 'viloki-compare' ); ?>"><?php esc_html_e( 'Reset Defaults', 'viloki-compare' ); ?></button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }

    private function render_general_settings() {
        ?>
        <div class="viloki-compare-section-title">
            <h2><?php esc_html_e( 'General settings', 'viloki-compare' ); ?></h2>
            <p><?php esc_html_e( 'Set the general behavior of the plugin.', 'viloki-compare' ); ?></p>
        </div>

        <div class="viloki-compare-row">
            <div class="viloki-compare-row-label"><?php esc_html_e( '"Compare" button', 'viloki-compare' ); ?></div>
            <div class="viloki-compare-row-fields">
                <?php
                $this->radio( 'style', __( 'Compare style', 'viloki-compare' ), array(
                    'button'   => __( 'Button', 'viloki-compare' ),
                    'link'     => __( 'Textual link', 'viloki-compare' ),
                    'checkbox' => __( 'Checkbox', 'viloki-compare' ),
                ) );
                $this->text( 'label', __( 'Link/Button label', 'viloki-compare' ) );
                $this->radio( 'show_in', __( 'Show compare in:', 'viloki-compare' ), array(
                    'shop'    => __( 'Shop page', 'viloki-compare' ),
                    'product' => __( 'Product pages', 'viloki-compare' ),
                    'both'    => __( 'Both', 'viloki-compare' ),
                ) );
                $this->radio( 'trigger', __( 'Show table when:', 'viloki-compare' ), array(
                    'click' => __( 'The user clicks "View comparison" or the button of an added product', 'viloki-compare' ),
                    'add'   => __( 'The user adds a product to the list', 'viloki-compare' ),
                ) );
                ?>
            </div>
        </div>

        <div class="viloki-compare-row">
            <div class="viloki-compare-row-label"><?php esc_html_e( 'Compare list', 'viloki-compare' ); ?></div>
            <div class="viloki-compare-row-fields">
                <div class="viloki-compare-field">
                    <label class="viloki-compare-field-label" for="viloki-compare-max-items"><?php esc_html_e( 'Maximum number of products', 'viloki-compare' ); ?></label>
                    <input type="number" class="small-text" id="viloki-compare-max-items" name="<?php echo esc_attr( $this->name( 'max_items' ) ); ?>" required
                        min="<?php echo esc_attr( Viloki_Compare_Settings::MIN_ITEMS ); ?>" max="<?php echo esc_attr( Viloki_Compare_Settings::MAX_ITEMS ); ?>"
                        value="<?php echo esc_attr( Viloki_Compare_Settings::max_items() ); ?>">
                    <p class="description">
                        <?php
                        /* translators: 1: smallest allowed value, 2: largest allowed value */
                        echo esc_html( sprintf( __( 'How many products a customer can compare at once (%1$d to %2$d).', 'viloki-compare' ), Viloki_Compare_Settings::MIN_ITEMS, Viloki_Compare_Settings::MAX_ITEMS ) );
                        ?>
                    </p>
                </div>
                <div class="viloki-compare-field">
                    <label class="viloki-compare-field-label" for="viloki-compare-page"><?php esc_html_e( 'Compare page', 'viloki-compare' ); ?></label>
                    <?php
                    wp_dropdown_pages( array(
                        'id'          => 'viloki-compare-page',
                        'name'        => esc_attr( $this->name( 'compare_page_id' ) ),
                        'selected'    => (int) Viloki_Compare_Settings::get( 'compare_page_id' ),
                        'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
                    ) );
                    ?>
                    <p class="description"><?php esc_html_e( 'The page must contain the [viloki_compare] shortcode or the "Product comparison" block.', 'viloki-compare' ); ?></p>
                </div>
                <div class="viloki-compare-field">
                    <label>
                        <input type="checkbox" name="<?php echo esc_attr( $this->name( 'header_counter' ) ); ?>" value="1" <?php checked( Viloki_Compare_Settings::get( 'header_counter' ), '1' ); ?>>
                        <?php esc_html_e( 'Add the compare counter to the header (block themes)', 'viloki-compare' ); ?>
                    </label>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_table_settings() {
        $enabled = (array) Viloki_Compare_Settings::get( 'fields' );
        ?>
        <div class="viloki-compare-section-title">
            <h2><?php esc_html_e( 'Comparison tables', 'viloki-compare' ); ?></h2>
            <p><?php esc_html_e( 'Configure the options for the comparison tables displayed in your shop.', 'viloki-compare' ); ?></p>
        </div>

        <div class="viloki-compare-row">
            <div class="viloki-compare-row-label"><?php esc_html_e( 'Table options', 'viloki-compare' ); ?></div>
            <div class="viloki-compare-row-fields">
                <?php $this->text( 'table_title', __( 'Table title', 'viloki-compare' ) ); ?>
            </div>
        </div>

        <div class="viloki-compare-row">
            <div class="viloki-compare-row-label"><?php esc_html_e( 'Table content', 'viloki-compare' ); ?></div>
            <div class="viloki-compare-row-fields">
                <span class="viloki-compare-field-label"><?php esc_html_e( 'In comparison table show:', 'viloki-compare' ); ?></span>
                <p class="description"><?php esc_html_e( 'Select the fields to be displayed in the comparison table and arrange them by dragging and dropping (WooCommerce attributes are also included).', 'viloki-compare' ); ?></p>
                <?php if ( ! $enabled ) : ?>
                    <p class="viloki-compare-hint"><?php esc_html_e( 'No field is selected yet: the table only shows product names.', 'viloki-compare' ); ?></p>
                <?php endif; ?>

                <ul class="viloki-compare-sortable">
                    <?php foreach ( Viloki_Compare_Settings::available_fields() as $key => $label ) : ?>
                        <li class="viloki-compare-sortable-item">
                            <span class="viloki-compare-drag dashicons dashicons-move" aria-hidden="true"></span>
                            <span class="viloki-compare-sortable-label"><?php echo esc_html( $label ); ?></span>
                            <input type="hidden" name="<?php echo esc_attr( $this->name( 'field_order' ) ); ?>[]" value="<?php echo esc_attr( $key ); ?>">
                            <label class="viloki-compare-toggle">
                                <input type="checkbox" name="<?php echo esc_attr( $this->name( 'fields' ) ); ?>[]" value="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" <?php checked( in_array( $key, $enabled, true ) ); ?>>
                                <span class="viloki-compare-slider"></span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="viloki-compare-row">
            <div class="viloki-compare-row-label"><?php esc_html_e( 'Image format', 'viloki-compare' ); ?></div>
            <div class="viloki-compare-row-fields">
                <?php
                $this->radio( 'image_format', __( 'Product image', 'viloki-compare' ), array(
                    'original'  => __( 'Use original format', 'viloki-compare' ),
                    'thumbnail' => __( 'Use thumbnail', 'viloki-compare' ),
                ) );
                ?>
            </div>
        </div>
        <?php
    }

    private function name( $key ) {
        return Viloki_Compare_Settings::OPTION_NAME . '[' . $key . ']';
    }

    private function radio( $key, $title, array $choices ) {
        ?>
        <fieldset class="viloki-compare-field">
            <legend class="viloki-compare-field-label"><?php echo esc_html( $title ); ?></legend>
            <?php foreach ( $choices as $value => $label ) : ?>
                <label class="viloki-compare-radio">
                    <input type="radio" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( Viloki_Compare_Settings::get( $key ), $value ); ?>>
                    <?php echo esc_html( $label ); ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <?php
    }

    private function text( $key, $title ) {
        ?>
        <div class="viloki-compare-field">
            <label class="viloki-compare-field-label" for="<?php echo esc_attr( 'viloki-compare-' . $key ); ?>"><?php echo esc_html( $title ); ?></label>
            <input type="text" class="regular-text" id="<?php echo esc_attr( 'viloki-compare-' . $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="<?php echo esc_attr( Viloki_Compare_Settings::get( $key ) ); ?>">
        </div>
        <?php
    }
}
