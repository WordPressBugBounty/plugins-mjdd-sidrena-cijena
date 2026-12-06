<?php
/**
 * Settings for the 30-day lowest price (separate from sidrena_cijena_settings).
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option sidrena_najniza_settings. Defaults match the 2.0 brief.
 */
class Sidrena_Cijena_Lowest_Settings {

	const OPTION_KEY = 'sidrena_najniza_settings';

	const MIN_KEEP_DAYS = 60;

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private $settings = null;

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
	 * Default option values.
	 *
	 * Recording is on and storefront display is off, so an upgrade does not
	 * change what customers see.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'record'         => 'yes',
			'display'        => 'no',
			'unmarked_drops' => 'yes',
			'places'         => array(
				'single' => 'yes',
				'loop'   => 'yes',
				'blocks' => 'yes',
				'cart'   => 'no',
			),
			'label'          => 'Najniža cijena u zadnjih 30 dana:',
			'order'          => 'after_bazna',
			'align_strike'   => 'no',
			'keep_days'      => 400,
		);
	}

	/**
	 * Write defaults on first activation. Does not overwrite a saved option.
	 */
	public static function add_defaults() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		}
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback when the key is unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$settings = $this->all();

		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * Stored values merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		if ( null !== $this->settings ) {
			return $this->settings;
		}

		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$settings = wp_parse_args( $stored, self::defaults() );
		$places   = isset( $settings['places'] ) && is_array( $settings['places'] ) ? $settings['places'] : array();
		$settings['places'] = wp_parse_args( $places, self::defaults()['places'] );

		$this->settings = $settings;

		return $this->settings;
	}

	/**
	 * Price history should be written.
	 *
	 * @return bool
	 */
	public function is_recording() {
		return 'yes' === $this->get( 'record' );
	}

	/**
	 * Storefront line is allowed. Off until a later phase turns it on.
	 *
	 * @return bool
	 */
	public function is_display_enabled() {
		return 'yes' === $this->get( 'display' );
	}

	/**
	 * Whether one storefront placement is enabled.
	 *
	 * @param string $place single|loop|blocks|cart.
	 * @return bool
	 */
	public function place_enabled( $place ) {
		$places = $this->get( 'places' );
		if ( ! is_array( $places ) || ! array_key_exists( $place, $places ) ) {
			return false;
		}

		return 'yes' === $places[ $place ];
	}

	/**
	 * How long intervals are kept. Never below the legal minimum.
	 *
	 * @return int
	 */
	public function keep_days() {
		$days = absint( $this->get( 'keep_days' ) );
		if ( $days < self::MIN_KEEP_DAYS ) {
			return self::MIN_KEEP_DAYS;
		}

		return $days;
	}

	/**
	 * Replace the option. Missing keys fall back to defaults, so pass a full set.
	 *
	 * @param array<string, mixed> $settings Raw values.
	 * @return array<string, mixed>
	 */
	public function save( $settings ) {
		$clean = $this->sanitize( is_array( $settings ) ? $settings : array() );
		update_option( self::OPTION_KEY, $clean, false );
		$this->settings = $clean;

		return $clean;
	}

	/**
	 * @param array<string, mixed> $settings Raw values.
	 * @return array<string, mixed>
	 */
	private function sanitize( $settings ) {
		$defaults  = self::defaults();
		$places_in = isset( $settings['places'] ) && is_array( $settings['places'] ) ? $settings['places'] : array();
		$places    = array();
		foreach ( array( 'single', 'loop', 'blocks', 'cart' ) as $place ) {
			$places[ $place ] = ( isset( $places_in[ $place ] ) && 'yes' === $places_in[ $place ] ) ? 'yes' : 'no';
		}

		$order = isset( $settings['order'] ) ? (string) $settings['order'] : $defaults['order'];
		if ( ! in_array( $order, array( 'after_bazna', 'before_bazna' ), true ) ) {
			$order = $defaults['order'];
		}

		$label = isset( $settings['label'] ) ? sanitize_text_field( (string) $settings['label'] ) : $defaults['label'];
		if ( '' === $label ) {
			$label = $defaults['label'];
		}

		$keep = isset( $settings['keep_days'] ) ? absint( $settings['keep_days'] ) : (int) $defaults['keep_days'];
		if ( $keep < self::MIN_KEEP_DAYS ) {
			$keep = self::MIN_KEEP_DAYS;
		}

		return array(
			'record'         => ( isset( $settings['record'] ) && 'yes' === $settings['record'] ) ? 'yes' : 'no',
			'display'        => ( isset( $settings['display'] ) && 'yes' === $settings['display'] ) ? 'yes' : 'no',
			'unmarked_drops' => ( isset( $settings['unmarked_drops'] ) && 'yes' === $settings['unmarked_drops'] ) ? 'yes' : 'no',
			'places'         => $places,
			'label'          => $label,
			'order'          => $order,
			'align_strike'   => ( isset( $settings['align_strike'] ) && 'yes' === $settings['align_strike'] ) ? 'yes' : 'no',
			'keep_days'      => $keep,
		);
	}
}
