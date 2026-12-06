<?php
/**
 * Storefront line for the 30-day lowest price.
 *
 * Shown only when display is on and the calculator status is ok, attested,
 * or perishable. Emails stay off. Variable parents have no line of their own.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Markup, shortcode, and placement.
 */
class Sidrena_Cijena_Lowest_Display {

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Inside a WooCommerce email.
	 *
	 * @var bool
	 */
	private $in_email = false;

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
	 * Shortcode, cart line, and the email guard. Price HTML is wired from the frontend class.
	 */
	private function __construct() {
		add_shortcode( 'sidrena-najniza-cijena', array( $this, 'shortcode' ) );
		add_shortcode( 'sidrena_najniza_cijena', array( $this, 'shortcode' ) );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'append_to_cart_item' ), 20, 3 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 9998, 2 );
		add_filter( 'woocommerce_sale_flash', array( $this, 'filter_sale_flash' ), 999, 3 );
		add_filter( 'woocommerce_available_variation', array( $this, 'add_variation_data' ), 15, 3 );
		add_action( 'woocommerce_email_header', array( $this, 'enter_email' ), 1 );
		add_action( 'woocommerce_email_footer', array( $this, 'leave_email' ), 999 );
	}

	/**
	 * Mark the request as an email render.
	 */
	public function enter_email() {
		$this->in_email = true;
	}

	/**
	 * Email body is finished.
	 */
	public function leave_email() {
		$this->in_email = false;
	}

	/**
	 * [sidrena-najniza-cijena id="" prikaz="" label=""]
	 * [sidrena_najniza_cijena] calls the same method.
	 *
	 * Explicit placement: the auto-display switch is ignored. Empty unless the
	 * reference status is ok, attested, or perishable.
	 *
	 * @param array<string, mixed>|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts   = shortcode_atts(
			array(
				'id'     => '',
				'prikaz' => '',
				'label'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			'sidrena-najniza-cijena'
		);
		$prikaz = sanitize_key( (string) $atts['prikaz'] );
		if ( 'iznos' !== $prikaz ) {
			$prikaz = '';
		}

		$item_id = absint( trim( (string) $atts['id'] ) );
		$product = $this->resolve( $item_id ? $item_id : null );
		if ( ! $product || ! $this->visible( $product ) ) {
			return '';
		}

		$result = Sidrena_Cijena_Lowest::instance()->get( $product );
		if ( ! in_array( $result['status'], array( 'ok', 'attested', 'perishable' ), true ) ) {
			return '';
		}

		if ( null === $result['value'] || ! function_exists( 'wc_price' ) ) {
			return '';
		}

		$value = wp_kses_post( wc_price( (float) $result['value'] ) );
		if ( 'iznos' === $prikaz ) {
			return $value;
		}

		$label = trim( (string) $atts['label'] );
		if ( '' === $label ) {
			$label = $this->label();
		}

		$rok = '';
		if ( 'perishable' === $result['status'] && '' !== $result['use_by'] ) {
			$rok = '<span class="sidrena-najniza__rok">' . esc_html(
				sprintf(
					/* translators: %s formatted use-by date */
					__( 'Krajnji rok uporabe: %s', 'mjdd-sidrena-cijena' ),
					$this->format_use_by( $result['use_by'] )
				)
			) . '</span>';
		}

		return '<p class="sidrena-najniza"><span class="sidrena-najniza__label">' . esc_html( $label ) . '</span> <span class="sidrena-najniza__value">' . $value . '</span>' . $rok . '</p>';
	}

	/**
	 * Template helper. Echoes nothing when display is off or the reference is not provable.
	 *
	 * @param WC_Product|int|null $product Product, ID, or the current product.
	 * @return string
	 */
	public function html_for( $product = null ) {
		$resolved = $this->resolve( $product );
		if ( ! $resolved || ! $this->visible( $resolved ) ) {
			return '';
		}

		return $this->line_html( $resolved );
	}

	/**
	 * Append the line to price HTML when this placement is enabled.
	 *
	 * @param string          $html    Price HTML.
	 * @param WC_Product|null $product Product.
	 * @param string|null     $place   single|loop|blocks|cart. Null detects it.
	 * @return string
	 */
	public function append_for_product( $html, $product = null, $place = null ) {
		if ( ! is_string( $html ) || '' === $html || $this->skip_context() ) {
			return $html;
		}

		if ( false !== strpos( $html, 'sidrena-najniza' ) ) {
			return $html;
		}

		if ( ! $product instanceof WC_Product ) {
			$product = $this->current_product();
		}

		if ( ! $product instanceof WC_Product ) {
			return $html;
		}

		if ( null === $place || '' === $place ) {
			$place = $this->detect_place( $product );
		}

		if ( ! $this->place_allowed( $place ) ) {
			return $html;
		}

		$line = $this->line_html( $product );
		if ( '' === $line ) {
			return $html;
		}

		return $this->insert_line( $html, $line );
	}

	/**
	 * Variation JSON: the line, and the same line inside price_html.
	 *
	 * @param array      $data      Variation payload.
	 * @param WC_Product $product   Parent. Unused; the variation carries the price.
	 * @param WC_Product $variation Variation.
	 * @return array
	 */
	public function add_variation_data( $data, $product, $variation ) {
		unset( $product );

		if ( ! is_array( $data ) ) {
			return $data;
		}

		if ( $variation instanceof WC_Product ) {
			$percent = $this->sale_percent( $variation );
			if ( null !== $percent ) {
				$data['sidrena_sale_percent'] = $percent;
			}
		}

		$line = '';
		if ( $variation instanceof WC_Product && $this->place_allowed( 'single' ) && ! $this->skip_context() ) {
			$line = $this->line_html( $variation );
		}

		$data['sidrena_najniza_html'] = $line;
		if ( '' === $line ) {
			return $data;
		}

		$price = isset( $data['price_html'] ) ? (string) $data['price_html'] : '';
		if ( false === strpos( $price, 'sidrena-najniza' ) ) {
			$data['price_html'] = $this->insert_line( $price, $line );
		}

		return $data;
	}

	/**
	 * Cart line. Off unless the cart place is enabled.
	 *
	 * @param string $price_html    Cart price HTML.
	 * @param array  $cart_item     Cart item.
	 * @param string $cart_item_key Key. Unused.
	 * @return string
	 */
	public function append_to_cart_item( $price_html, $cart_item, $cart_item_key ) {
		unset( $cart_item_key );

		$product = null;
		if ( is_array( $cart_item ) && isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
			$product = $cart_item['data'];
		}

		return $this->append_for_product( $price_html, $product, 'cart' );
	}

	/**
	 * The line itself. Empty unless display is on and the status may be shown.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	public function line_html( $product ) {
		if ( ! $product instanceof WC_Product || ! $this->display_on() ) {
			return '';
		}

		$result = Sidrena_Cijena_Lowest::instance()->get( $product );
		if ( ! in_array( $result['status'], array( 'ok', 'attested', 'perishable' ), true ) ) {
			return '';
		}

		if ( null === $result['value'] || ! function_exists( 'wc_price' ) ) {
			return '';
		}

		$value = wp_kses_post( wc_price( (float) $result['value'] ) );
		$rok   = '';
		if ( 'perishable' === $result['status'] && '' !== $result['use_by'] ) {
			$rok = '<span class="sidrena-najniza__rok">' . esc_html(
				sprintf(
					/* translators: %s formatted use-by date */
					__( 'Krajnji rok uporabe: %s', 'mjdd-sidrena-cijena' ),
					$this->format_use_by( $result['use_by'] )
				)
			) . '</span>';
		}

		return '<p class="sidrena-najniza"><span class="sidrena-najniza__label">' . esc_html( $this->label() ) . '</span> <span class="sidrena-najniza__value">' . $value . '</span>' . $rok . '</p>';
	}

	/**
	 * @param string $html Existing markup.
	 * @param string $line Lowest-price markup.
	 * @return string
	 */
	private function insert_line( $html, $line ) {
		if ( '' === $html ) {
			return $line;
		}

		$order = (string) Sidrena_Cijena_Lowest_Settings::instance()->get( 'order', 'after_bazna' );
		if ( 'before_bazna' === $order ) {
			$at = $this->element_offset( $html, 'sidrena-cijena' );
			if ( null !== $at ) {
				return substr( $html, 0, $at ) . $line . substr( $html, $at );
			}
		} else {
			$end = $this->element_end( $html, 'sidrena-cijena' );
			if ( null !== $end ) {
				return substr( $html, 0, $end ) . $line . substr( $html, $end );
			}
		}

		$lowest = $this->element_offset( $html, 'lowest_price' );
		if ( null !== $lowest ) {
			return substr( $html, 0, $lowest ) . $line . substr( $html, $lowest );
		}

		return $html . $line;
	}

	/**
	 * Byte offset of the opening tag that carries the class.
	 *
	 * @param string $html  Markup.
	 * @param string $class Class token.
	 * @return int|null
	 */
	private function element_offset( $html, $class ) {
		$match = $this->match_open_tag( $html, $class );
		if ( null === $match ) {
			return null;
		}

		return $match['offset'];
	}

	/**
	 * Byte offset just after the matching close tag.
	 *
	 * @param string $html  Markup.
	 * @param string $class Class token.
	 * @return int|null
	 */
	private function element_end( $html, $class ) {
		$match = $this->match_open_tag( $html, $class );
		if ( null === $match ) {
			return null;
		}

		$tag    = $match['tag'];
		$offset = $match['offset'] + strlen( $match['token'] );
		$depth  = 1;
		$length = strlen( $html );

		while ( $offset < $length && $depth > 0 ) {
			$found = preg_match( '/<\/?' . $tag . '\b[^>]*>/i', $html, $token, PREG_OFFSET_CAPTURE, $offset );
			if ( 1 !== $found ) {
				return null;
			}

			$piece = $token[0][0];
			$at    = (int) $token[0][1];
			if ( '/' === substr( $piece, 1, 1 ) ) {
				$depth--;
				if ( 0 === $depth ) {
					return $at + strlen( $piece );
				}
			} elseif ( '/' !== substr( $piece, -2, 1 ) ) {
				$depth++;
			}

			$offset = $at + strlen( $piece );
		}

		return null;
	}

	/**
	 * @param string $html  Markup.
	 * @param string $class Class token.
	 * @return array{tag:string,token:string,offset:int}|null
	 */
	private function match_open_tag( $html, $class ) {
		$pattern = '/<(span|p|div)\b[^>]*\bclass=(["\'])[^"\']*\b' . preg_quote( $class, '/' ) . '\b[^"\']*\2[^>]*>/i';
		if ( 1 !== preg_match( $pattern, $html, $match, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		return array(
			'tag'    => strtolower( $match[1][0] ),
			'token'  => $match[0][0],
			'offset' => (int) $match[0][1],
		);
	}

	/**
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function detect_place( $product ) {
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'cart';
		}

		global $woocommerce_loop;
		if ( is_array( $woocommerce_loop ) && ! empty( $woocommerce_loop['loop'] ) ) {
			return 'loop';
		}

		if ( function_exists( 'is_product' ) && is_product() ) {
			$queried = (int) get_queried_object_id();
			if ( $queried === (int) $product->get_id() || $queried === (int) $product->get_parent_id() ) {
				return 'single';
			}
		}

		return 'loop';
	}

	/**
	 * @param string $place Placement key.
	 * @return bool
	 */
	private function place_allowed( $place ) {
		if ( ! $this->display_on() ) {
			return false;
		}

		if ( 'shortcode' === $place ) {
			return true;
		}

		return Sidrena_Cijena_Lowest_Settings::instance()->place_enabled( $place );
	}

	/**
	 * @return bool
	 */
	private function display_on() {
		return Sidrena_Cijena_Lowest_Settings::instance()->is_display_enabled();
	}

	/**
	 * Emails, feeds, the REST API, and wp-admin do not get the line.
	 *
	 * @return bool
	 */
	private function skip_context() {
		if ( $this->in_email || $this->email_filter_running() ) {
			return true;
		}

		if ( is_admin() && ! wp_doing_ajax() && ! $this->is_elementor_preview() ) {
			return true;
		}

		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return true;
		}

		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * @return bool
	 */
	private function email_filter_running() {
		if ( empty( $GLOBALS['wp_current_filter'] ) || ! is_array( $GLOBALS['wp_current_filter'] ) ) {
			return false;
		}

		foreach ( $GLOBALS['wp_current_filter'] as $filter ) {
			if ( is_string( $filter ) && false !== strpos( $filter, 'woocommerce_email' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return bool
	 */
	private function is_elementor_preview() {
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		return isset( $_GET['action'] ) && 'elementor' === $_GET['action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * @return string
	 */
	private function label() {
		$settings = Sidrena_Cijena_Lowest_Settings::instance();
		$label    = $settings->get( 'label' );
		$label    = is_string( $label ) ? $label : '';
		$default  = Sidrena_Cijena_Lowest_Settings::defaults()['label'];
		if ( '' === $label || $label === $default ) {
			return __( 'Najniža cijena u zadnjih 30 dana:', 'mjdd-sidrena-cijena' );
		}

		return $label;
	}

	/**
	 * @param string $value Y-m-d or an already displayable date.
	 * @return string
	 */
	private function format_use_by( $value ) {
		$value = trim( (string) $value );
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match ) ) {
			return $match[3] . '.' . $match[2] . '.' . $match[1] . '.';
		}

		return $value;
	}

	/**
	 * @param WC_Product|int|null $product Product, ID, or null for the current product.
	 * @return WC_Product|null
	 */
	private function resolve( $product ) {
		if ( $product instanceof WC_Product ) {
			return $product;
		}

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$loaded = wc_get_product( (int) $product );
			return $loaded instanceof WC_Product ? $loaded : null;
		}

		return $this->current_product();
	}

	/**
	 * @return WC_Product|null
	 */
	private function current_product() {
		global $product;

		if ( $product instanceof WC_Product ) {
			return $product;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$resolved = wc_get_product( get_the_ID() );
			if ( $resolved instanceof WC_Product ) {
				return $resolved;
			}
		}

		return null;
	}

	/**
	 * Draft, private, and locked products stay hidden from people who cannot see them.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return bool
	 */
	private function visible( $product ) {
		$ids = array( (int) $product->get_id() );
		if ( $product->get_parent_id() ) {
			$ids[] = (int) $product->get_parent_id();
		}

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof WP_Post ) {
				return false;
			}

			if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $id ) ) {
				return false;
			}

			if ( post_password_required( $post ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Replace the struck-through regular price when align_strike is on.
	 *
	 * Runs for simple products and for a selected variation's price HTML.
	 * Emails, wp-admin, and feeds stay unchanged.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function filter_price_html( $html, $product ) {
		if ( ! is_string( $html ) || ! $product instanceof WC_Product ) {
			return $html;
		}

		return $this->align_price_html( $html, $product );
	}

	/**
	 * Sale badge percentage from the reference. The onsale element stays.
	 *
	 * A sale price that is not under the reference loses the percentage.
	 *
	 * @param string     $html    Badge HTML.
	 * @param WP_Post    $post    Product post. Unused.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function filter_sale_flash( $html, $post, $product ) {
		unset( $post );

		if ( ! is_string( $html ) || ! $product instanceof WC_Product ) {
			return $html;
		}

		$percent = $this->sale_percent( $product );
		if ( null === $percent ) {
			return $html;
		}

		return $this->badge_html( $html, $percent );
	}

	/**
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function align_price_html( $html, $product ) {
		if ( ! $this->align_enabled() || $this->skip_context() ) {
			return $html;
		}

		$reference = $this->proven_reference( $product );
		if ( null === $reference ) {
			return $html;
		}

		$html    = $this->replace_first_del( $html, $reference );
		$percent = $this->percent_from( $reference, $product );
		if ( null === $percent || false === stripos( $html, 'onsale' ) ) {
			return $html;
		}

		return $this->badge_html( $html, $percent );
	}

	/**
	 * @return bool
	 */
	private function align_enabled() {
		return 'yes' === (string) Sidrena_Cijena_Lowest_Settings::instance()->get( 'align_strike' );
	}

	/**
	 * Reference for ok, attested, or perishable. Null otherwise.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return float|null
	 */
	private function proven_reference( $product ) {
		$result = Sidrena_Cijena_Lowest::instance()->get( $product );
		if ( ! in_array( $result['status'], array( 'ok', 'attested', 'perishable' ), true ) ) {
			return null;
		}

		if ( null === $result['value'] || ! is_numeric( $result['value'] ) ) {
			return null;
		}

		return (float) $result['value'];
	}

	/**
	 * Whole percent, or 0 when the sale price is not under the reference.
	 * Null when alignment does not apply.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return int|null
	 */
	private function sale_percent( $product ) {
		if ( ! $this->align_enabled() || $this->skip_context() ) {
			return null;
		}

		$reference = $this->proven_reference( $product );
		if ( null === $reference ) {
			return null;
		}

		return $this->percent_from( $reference, $product );
	}

	/**
	 * @param float      $reference Reference display price.
	 * @param WC_Product $product   Product.
	 * @return int|null
	 */
	private function percent_from( $reference, $product ) {
		if ( $reference <= 0 ) {
			return null;
		}

		$sale = $this->shown_price( $product );
		if ( null === $sale ) {
			return null;
		}

		if ( ( $reference - $sale ) <= Sidrena_Cijena_Lowest::EPS ) {
			return 0;
		}

		$percent = (int) round( ( ( $reference - $sale ) / $reference ) * 100 );
		if ( $percent < 1 ) {
			return 1;
		}

		return $percent;
	}

	/**
	 * Price the customer sees for the current product.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	private function shown_price( $product ) {
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$shown = wc_get_price_to_display( $product );
			if ( is_numeric( $shown ) ) {
				return (float) $shown;
			}
		}

		$price = $product->get_price();
		if ( ! is_numeric( $price ) ) {
			return null;
		}

		return (float) $price;
	}

	/**
	 * First del is WooCommerce's struck-through regular price.
	 *
	 * @param string $html      Price HTML.
	 * @param float  $reference Reference amount.
	 * @return string
	 */
	private function replace_first_del( $html, $reference ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return $html;
		}

		$open = stripos( $html, '<del' );
		if ( false === $open ) {
			return $html;
		}

		$gt = strpos( $html, '>', $open );
		if ( false === $gt ) {
			return $html;
		}

		$close = stripos( $html, '</del>', $gt );
		if ( false === $close ) {
			return $html;
		}

		$amount = wp_kses_post( wc_price( (float) $reference ) );

		return substr( $html, 0, $gt + 1 ) . $amount . substr( $html, $close );
	}

	/**
	 * Keep the theme's onsale tag. The inner text becomes the reference percent.
	 *
	 * @param string $html    Markup that contains class onsale.
	 * @param int    $percent 0 strips the percentage.
	 * @return string
	 */
	private function badge_html( $html, $percent ) {
		$pattern = '/(<([a-z0-9]+)\b[^>]*\bclass=(["\'])[^"\']*\bonsale\b[^"\']*\3[^>]*>)(.*?)(<\/\2>)/is';
		if ( 1 !== preg_match( $pattern, $html, $match ) ) {
			return $html;
		}

		$inner   = $this->inner_with_percent( $match[4], (int) $percent );
		$updated = $match[1] . $inner . $match[5];
		$pos     = strpos( $html, $match[0] );
		if ( false === $pos ) {
			return $html;
		}

		return substr( $html, 0, $pos ) . $updated . substr( $html, $pos + strlen( $match[0] ) );
	}

	/**
	 * @param string $inner   Inner HTML of the badge.
	 * @param int    $percent Whole percent, or 0 for none.
	 * @return string
	 */
	private function inner_with_percent( $inner, $percent ) {
		if ( $percent < 1 ) {
			$clean = preg_replace( '/-?\d+(?:[.,]\d+)?\s*%/', '', $inner );
			if ( ! is_string( $clean ) ) {
				return $inner;
			}

			if ( '' === trim( wp_strip_all_tags( $clean ) ) ) {
				return esc_html__( 'Akcija', 'mjdd-sidrena-cijena' );
			}

			return $clean;
		}

		return esc_html( '-' . (int) $percent . '%' );
	}
}
