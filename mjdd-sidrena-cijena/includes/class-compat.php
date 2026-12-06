<?php
/**
 * Theme and builder compatibility for frontend price display.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks and selectors for popular builders / themes.
 */
class Sidrena_Cijena_Compat {

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register builder-specific PHP filters.
	 */
	private function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'dismiss_coexistence_notice' ) );
			add_action( 'admin_notices', array( $this, 'coexistence_notice' ) );
		}

		$show_bazna   = Sidrena_Cijena_Settings::instance()->is_auto_display_enabled();
		$show_najniza = class_exists( 'Sidrena_Cijena_Lowest_Settings', false )
			&& Sidrena_Cijena_Lowest_Settings::instance()->is_display_enabled();
		if ( ! $show_bazna && ! $show_najniza ) {
			return;
		}

		add_filter( 'et_module_shortcode_output', array( $this, 'filter_divi_module' ), 20, 2 );
		add_filter( 'et_pb_wc_price_shortcode_output', array( $this, 'append_html' ), 20 );
		add_filter( 'render_block', array( $this, 'filter_price_block' ), 20, 2 );
		add_filter( 'do_shortcode_tag', array( $this, 'filter_price_shortcode' ), 20, 3 );
		add_filter( 'bricks/element/render', array( $this, 'filter_bricks_element' ), 20, 2 );
		add_filter( 'fl_builder_render_module_content', array( $this, 'filter_beaver_module' ), 20, 2 );
		add_filter( 'fusion_element_woo_price_content', array( $this, 'append_html' ), 20 );
		add_filter( 'elementor/widget/render_content', array( $this, 'filter_elementor_family' ), 25, 2 );
	}

	/**
	 * A plugin that prints the .lowest_price line is active (Media X or Igor).
	 *
	 * @return bool
	 */
	public static function lowest_price_plugin_active() {
		foreach ( self::detected_lowest_price_plugins() as $plugin ) {
			if ( in_array( $plugin['key'], array( 'borko3', 'borko2', 'igor' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Human label for the detected 30-day plugin that prints .lowest_price.
	 *
	 * @return string
	 */
	public static function lowest_price_plugin_label() {
		$plugins = self::detected_lowest_price_plugins();
		foreach ( array( 'borko3', 'borko2', 'igor' ) as $key ) {
			foreach ( $plugins as $plugin ) {
				if ( $plugin['key'] === $key ) {
					return $plugin['name'];
				}
			}
		}

		if ( ! empty( $plugins ) ) {
			return $plugins[0]['name'];
		}

		return __( 'WooCommerce Lowest Price', 'mjdd-sidrena-cijena' );
	}

	/**
	 * Other lowest-price plugins that are loaded. Does not deactivate any of them.
	 *
	 * Each item is array{key:string,name:string,version:string}.
	 * Keys: borko3, borko2, igor, ecijene, devnet.
	 *
	 * @return array<int, array{key:string,name:string,version:string}>
	 */
	public static function detected_lowest_price_plugins() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$cached = self::find_lowest_price_plugins();

		return $cached;
	}

	/**
	 * Insert sidrena HTML once: after the current price, before the 30-day line.
	 *
	 * Media X 2.x wraps get_price_html in an extra span.price and appends
	 * .lowest_price. Igor 1.x uses .lowest_price / .actual_price. Without this,
	 * Sidrena both appends after the wrapper and JS-injects into the inner
	 * .price, so the line appears twice.
	 *
	 * @param string $content      Existing price markup.
	 * @param string $sidrena_html Sidrena markup.
	 * @return string
	 */
	public static function merge_price_html( $content, $sidrena_html ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		if ( ! is_string( $sidrena_html ) || '' === $sidrena_html ) {
			return $content;
		}

		if ( false !== strpos( $content, 'sidrena-cijena' ) ) {
			return $content;
		}

		$before_lowest = self::insert_before_lowest_price_line( $content, $sidrena_html );
		if ( null !== $before_lowest ) {
			return $before_lowest;
		}

		if ( preg_match( '/<(?:span|div|p)[^>]*\bactual_price\b/i', $content ) ) {
			return $content . $sidrena_html;
		}

		$replaced = preg_replace(
			'/(<(?:p|div|span)[^>]*\bclass=(["\'])[^"\']*(?:(?<=["\'\s])price(?=["\'\s]))[^"\']*\2[^>]*>)(.*?)(<\/(?:p|div|span)>)/s',
			'$1$3' . $sidrena_html . '$4',
			$content,
			1
		);

		if ( is_string( $replaced ) && $replaced !== $content ) {
			return $replaced;
		}

		return $content . $sidrena_html;
	}

	/**
	 * Place sidrena immediately before .lowest_price when a current price already exists.
	 *
	 * @param string $content      Price markup.
	 * @param string $sidrena_html Sidrena markup.
	 * @return string|null
	 */
	private static function insert_before_lowest_price_line( $content, $sidrena_html ) {
		if ( ! preg_match( '/<(?:span|div|p)[^>]*\blowest_price\b/i', $content, $match, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		$lowest_pos = isset( $match[0][1] ) ? (int) $match[0][1] : -1;
		if ( $lowest_pos < 1 ) {
			return null;
		}

		$before = substr( $content, 0, $lowest_pos );
		$has_current_price = (
			false !== stripos( $before, 'woocommerce-Price-amount' )
			|| false !== stripos( $before, '<ins' )
			|| false !== stripos( $before, '<del' )
			|| false !== stripos( $before, 'actual_price' )
		);

		if ( ! $has_current_price ) {
			return null;
		}

		$replaced = preg_replace(
			'/(?:<br\s*\/?>\s*)?(<(?:span|div|p)[^>]*\blowest_price\b[^>]*>)/i',
			$sidrena_html . '$1',
			$content,
			1
		);

		return ( is_string( $replaced ) && $replaced !== $content ) ? $replaced : null;
	}

	/**
	 * CSS selectors used by the frontend injector (single-product widgets).
	 *
	 * @return array<int, string>
	 */
	public static function price_selectors() {
		return array(
			'.elementor-widget-woocommerce-product-price p.price',
			'.elementor-widget-woocommerce-product-price .price',
			'.elementor-widget-jet-single-price .price',
			'.jet-woo-product-price .price',
			'.jet-single-price .price',
			'.et_pb_wc_price .price',
			'.et_pb_module.et_pb_wc_price p.price',
			'.oxy-product-price .price',
			'.oxy-woo-element .price',
			'.ct-woo-product-price .price',
			'.brxe-product-price .price',
			'.brxe-woocommerce-product-price .price',
			'.fl-module-woocommerce-product-price .price',
			'.fl-woo-price .price',
			'.bde-woocommerce-product-price .price',
			'.breakdance-woocommerce-product-price .price',
			'.brz-woo-price .price',
			'.fusion-tb-woo-price .price',
			'.fusion-woo-price-tb .price',
			'.wd-single-price .price',
			'.wd-product-price .price',
			'.product-page-price',
			'.product-info .price-wrapper .price',
			'.shopengine-product-price .price',
			'.wpb_wrapper > p.price',
			'.vc_woo_product_price .price',
			'.wc-block-components-product-price',
			'.wp-block-woocommerce-product-price .price',
			'.summary > p.price',
			'.entry-summary > p.price',
			'.product-summary > p.price',
			'.single-product-summary .price',
		);
	}

	/**
	 * Roots to observe for late JS price rewrites.
	 *
	 * @return array<int, string>
	 */
	public static function watch_roots() {
		return array(
			'.elementor-widget-woocommerce-product-price',
			'.elementor-widget-jet-single-price',
			'.jet-single-price',
			'.et_pb_wc_price',
			'.oxy-product-price',
			'.brxe-product-price',
			'.fl-module-woocommerce-product-price',
			'.fusion-tb-woo-price',
			'.wd-single-price',
			'.shopengine-product-price',
			'.wc-block-components-product-price',
			'.wp-block-woocommerce-product-price',
			'.summary',
			'.entry-summary',
		);
	}

	/**
	 * Divi 4 Woo Product Price module.
	 *
	 * @param string $output      Module HTML.
	 * @param string $render_slug Module slug.
	 * @return string
	 */
	public function filter_divi_module( $output, $render_slug ) {
		if ( 'et_pb_wc_price' !== $render_slug ) {
			return $output;
		}

		return $this->insert_into_price_markup( $output );
	}

	/**
	 * Gutenberg / Divi 5 / Woo blocks named like product-price.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block data.
	 * @return string
	 */
	public function filter_price_block( $content, $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( '' === $name ) {
			return $content;
		}

		$known = array(
			'woocommerce/product-price',
			'divi/wc-product-price',
		);

		if ( ! in_array( $name, $known, true ) && false === strpos( $name, 'product-price' ) ) {
			return $content;
		}

		return $this->insert_into_price_markup( $content );
	}

	/**
	 * WooCommerce / WPBakery price shortcodes.
	 *
	 * @param string       $output Shortcode HTML.
	 * @param string       $tag    Tag.
	 * @param array|string $attr   Attributes.
	 * @return string
	 */
	public function filter_price_shortcode( $output, $tag, $attr ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$tags = array(
			'product_price',
			'woocommerce_product_price',
			'woodmart_product_price',
		);

		if ( ! in_array( $tag, $tags, true ) ) {
			return $output;
		}

		return $this->insert_into_price_markup( $output );
	}

	/**
	 * Bricks Product Price element.
	 *
	 * @param string $html    Element HTML.
	 * @param object $element Element instance.
	 * @return string
	 */
	public function filter_bricks_element( $html, $element ) {
		$name = '';
		if ( is_object( $element ) && isset( $element->name ) ) {
			$name = (string) $element->name;
		}

		if ( 'product-price' !== $name && 'woocommerce-product-price' !== $name ) {
			return $html;
		}

		return $this->insert_into_price_markup( $html );
	}

	/**
	 * Beaver Builder WooCommerce price module.
	 *
	 * @param string $out    Module HTML.
	 * @param object $module Module instance.
	 * @return string
	 */
	public function filter_beaver_module( $out, $module ) {
		$slug = '';
		if ( is_object( $module ) && isset( $module->slug ) ) {
			$slug = (string) $module->slug;
		}

		if ( false === strpos( $slug, 'price' ) || false === strpos( $slug, 'woo' ) ) {
			return $out;
		}

		return $this->insert_into_price_markup( $out );
	}

	/**
	 * Extra Elementor-family price widgets (JetWooBuilder, ShopEngine, AE).
	 *
	 * @param string $content Widget HTML.
	 * @param object $widget  Widget.
	 * @return string
	 */
	public function filter_elementor_family( $content, $widget ) {
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
			return $content;
		}

		$name  = $widget->get_name();
		$match = array(
			'jet-single-price',
			'jet-woo-builder-archive-product-price',
			'shopengine-product-price',
			'ae-woo-price',
			'woocommerce-product-price',
		);

		if ( ! in_array( $name, $match, true ) && false === strpos( $name, 'product-price' ) && false === strpos( $name, 'single-price' ) ) {
			return $content;
		}

		return $this->insert_into_price_markup( $content );
	}

	/**
	 * Append sidrena HTML if the string is not empty and does not already contain it.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	public function append_html( $html ) {
		return $this->insert_into_price_markup( $html );
	}

	/**
	 * Put sidrena markup inside the first .price paragraph, or append.
	 *
	 * @param string $content Markup.
	 * @return string
	 */
	private function insert_into_price_markup( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		if ( Sidrena_Cijena_Settings::instance()->is_auto_display_enabled() && false === strpos( $content, 'sidrena-cijena' ) ) {
			$html = Sidrena_Cijena_Frontend::instance()->get_html_for_context();
			if ( '' !== $html ) {
				$content = self::merge_price_html( $content, $html );
			}
		}

		if ( class_exists( 'Sidrena_Cijena_Lowest_Display', false ) ) {
			$content = Sidrena_Cijena_Lowest_Display::instance()->append_for_product( $content, null, null );
		}

		return $content;
	}

	/**
	 * User meta that hides the coexistence notice until the set of plugins or the display mode changes.
	 */
	const COEXIST_DISMISS_META = 'sidrena_cijena_coexist_dismiss';

	/**
	 * Forget the notice for this user only. Other plugins stay active.
	 */
	public function dismiss_coexistence_notice() {
		if ( ! isset( $_GET['sidrena_cijena_dismiss_coexist'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		check_admin_referer( 'sidrena_cijena_dismiss_coexist' );

		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return;
		}

		update_user_meta( $user_id, self::COEXIST_DISMISS_META, self::coexistence_signature() );
		wp_safe_redirect( remove_query_arg( array( 'sidrena_cijena_dismiss_coexist', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Sidrena screens and the plugins screen. Info when Sidrena's own line is off,
	 * warning when both lines would show. Never deactivates the other plugin.
	 */
	public function coexistence_notice() {
		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		if ( ! $this->is_coexistence_screen() ) {
			return;
		}

		$plugins = self::detected_lowest_price_plugins();
		if ( array() === $plugins ) {
			return;
		}

		$user_id = get_current_user_id();
		$stored  = $user_id > 0 ? (string) get_user_meta( $user_id, self::COEXIST_DISMISS_META, true ) : '';
		if ( '' !== $stored && $stored === self::coexistence_signature() ) {
			return;
		}

		$names = array();
		foreach ( $plugins as $plugin ) {
			$names[] = $plugin['name'];
		}
		$label   = implode( ', ', $names );
		$display = class_exists( 'Sidrena_Cijena_Lowest_Settings', false )
			&& Sidrena_Cijena_Lowest_Settings::instance()->is_display_enabled();

		if ( $display ) {
			$class = 'notice notice-warning is-dismissible';
			$text  = sprintf(
				/* translators: %s: other lowest-price plugin names */
				__( 'Dvije linije najniže cijene: Sidrena i %s. Isključite prikaz najniže cijene u drugom dodatku.', 'mjdd-sidrena-cijena' ),
				$label
			);
		} else {
			$class = 'notice notice-info is-dismissible';
			$text  = sprintf(
				/* translators: %s: other lowest-price plugin names */
				__( 'Aktivan je dodatak za najnižu cijenu (%s). Povijest cijena može se uvesti u Sidrenu.', 'mjdd-sidrena-cijena' ),
				$label
			);
		}

		$dismiss = wp_nonce_url(
			add_query_arg( 'sidrena_cijena_dismiss_coexist', '1' ),
			'sidrena_cijena_dismiss_coexist'
		);

		echo '<div class="' . esc_attr( $class ) . '"><p>';
		echo esc_html( $text );
		echo ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Sakrij', 'mjdd-sidrena-cijena' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * @return array<int, array{key:string,name:string,version:string}>
	 */
	private static function find_lowest_price_plugins() {
		$found = array();

		$has_version = defined( 'WPLP_VERSION' );
		$version     = $has_version ? trim( (string) WPLP_VERSION ) : '';
		$is_v3       = $has_version && '' !== $version && version_compare( $version, '3', '>=' );
		$is_older    = $has_version && '' !== $version && version_compare( $version, '3', '<' );
		$mediax      = $has_version
			|| defined( 'WPLP_FILE' )
			|| class_exists( '\Lowest_Price\Frontend\WPLP_Frontend', false );

		$modules = false;
		if ( $mediax && ! $is_v3 && ! $is_older ) {
			$modules = null !== get_option( 'wplp_modules', null );
		}

		if ( $mediax && ( $is_v3 || $modules ) ) {
			$found[] = array(
				'key'     => 'borko3',
				'name'    => __( 'Usklađenost cijena za WooCommerce (Media X)', 'mjdd-sidrena-cijena' ),
				'version' => $version,
			);
		} elseif ( $mediax ) {
			$found[] = array(
				'key'     => 'borko2',
				'name'    => __( 'Najniža cijena (Media X 2.x)', 'mjdd-sidrena-cijena' ),
				'version' => $version,
			);
		} elseif ( class_exists( 'Lowest_Price', false ) || function_exists( 'lowest_price' ) ) {
			$found[] = array(
				'key'     => 'igor',
				'name'    => __( 'Lowest Price (Igor)', 'mjdd-sidrena-cijena' ),
				'version' => '',
			);
		}

		if ( self::ecijene_active() ) {
			$found[] = array(
				'key'     => 'ecijene',
				'name'    => __( 'eCijene', 'mjdd-sidrena-cijena' ),
				'version' => '',
			);
		}

		if ( self::devnet_active() ) {
			$dev_version = defined( 'PRODUCT_PRICE_HISTORY_VERSION' ) ? (string) PRODUCT_PRICE_HISTORY_VERSION : '';
			$found[]     = array(
				'key'     => 'devnet',
				'name'    => __( 'Product Price History (Devnet)', 'mjdd-sidrena-cijena' ),
				'version' => $dev_version,
			);
		}

		return $found;
	}

	/**
	 * @return bool
	 */
	private static function ecijene_active() {
		if ( function_exists( 'ecijene_cijena' ) || class_exists( '\ECijene\Plugin', false ) ) {
			return true;
		}

		return self::plugin_basename_active( 'ecijene/ecijene.php' );
	}

	/**
	 * @return bool
	 */
	private static function devnet_active() {
		if ( defined( 'PRODUCT_PRICE_HISTORY_VERSION' ) || defined( 'DEVNET_PPH_NAME' ) ) {
			return true;
		}

		return self::plugin_basename_active( 'product-price-history/product-price-history.php' )
			|| self::plugin_basename_active( 'product-price-history-pro/product-price-history.php' );
	}

	/**
	 * @param string $basename plugin-dir/plugin-file.php.
	 * @return bool
	 */
	private static function plugin_basename_active( $basename ) {
		$plugins = get_option( 'active_plugins', array() );
		if ( is_array( $plugins ) && in_array( $basename, $plugins, true ) ) {
			return true;
		}

		if ( ! is_multisite() ) {
			return false;
		}

		$network = get_site_option( 'active_sitewide_plugins', array() );

		return is_array( $network ) && isset( $network[ $basename ] );
	}

	/**
	 * Changes when display is switched on or another plugin appears, so a dismissed info notice does not hide the warning.
	 *
	 * @return string
	 */
	private static function coexistence_signature() {
		$keys = array();
		foreach ( self::detected_lowest_price_plugins() as $plugin ) {
			$keys[] = $plugin['key'];
		}
		sort( $keys );

		$mode = 'import';
		if ( class_exists( 'Sidrena_Cijena_Lowest_Settings', false ) && Sidrena_Cijena_Lowest_Settings::instance()->is_display_enabled() ) {
			$mode = 'display';
		}

		return $mode . '|' . implode( ',', $keys );
	}

	/**
	 * @return bool
	 */
	private function is_coexistence_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		if ( 'plugins' === $screen->base || 'plugins' === $screen->id || 'plugins-network' === $screen->id ) {
			return true;
		}

		$id = isset( $screen->id ) ? (string) $screen->id : '';

		return false !== strpos( $id, 'sidrena-cijena' );
	}
}
