<?php
/**
 * Record WooCommerce price changes and seed history after upgrade.
 *
 * The daily hook is sidrena_cijena_history_sweep. Plain uninstall keeps the
 * history table and its options. The full data purge removes them.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks, cron sweep, and the resumable initial seed.
 */
class Sidrena_Cijena_History_Recorder {

	const SWEEP_HOOK = 'sidrena_cijena_history_sweep';

	const OFFSET_OPTION = 'sidrena_cijena_history_sweep_offset';

	const SEED_DONE_OPTION = 'sidrena_cijena_history_seed_done';

	const RERECORD_OPTION = 'sidrena_cijena_history_rerecord';

	const TAX_RESET_OPTION = 'sidrena_cijena_history_tax_reset';

	const LOCK_KEY = 'sidrena_cijena_history_sweep_lock';

	const BATCH_SIZE = 200;

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Product IDs whose price meta changed during this request.
	 *
	 * @var array<int, int>
	 */
	private $queue = array();

	/**
	 * IDs already passed to the history table in this request.
	 *
	 * @var array<int, bool>
	 */
	private $recorded = array();

	/**
	 * Sale schedule timestamps read before Woo clears them on save.
	 *
	 * @var array<int, array{from:int, to:int}>
	 */
	private $prior_sale_dates = array();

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
	 * Schedule the daily sweep and start the seed. Activation only.
	 */
	public static function activate() {
		self::ensure_scheduled();
		self::start_seed();
	}

	/**
	 * Queue the first seed pass. A finished seed is left alone.
	 */
	public static function start_seed() {
		if ( 'yes' === get_option( self::SEED_DONE_OPTION ) ) {
			return;
		}

		if ( false === get_option( self::OFFSET_OPTION, false ) ) {
			add_option( self::OFFSET_OPTION, 0, '', false );
		}

		self::ensure_scheduled();
		self::kick( 10 );
	}

	/**
	 * Daily cron callback.
	 */
	public static function run_sweep() {
		self::instance()->sweep();
	}

	/**
	 * Wire hooks. Cron is registered even when recording is paused.
	 */
	private function __construct() {
		add_action( 'woocommerce_before_product_object_save', array( $this, 'capture_sale_dates' ), 1, 1 );
		add_action( 'woocommerce_after_product_object_save', array( $this, 'on_product_save' ), 30, 1 );
		add_action( 'added_post_meta', array( $this, 'on_meta_change' ), 10, 4 );
		add_action( 'updated_post_meta', array( $this, 'on_meta_change' ), 10, 4 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta_delete' ), 10, 4 );
		add_action( 'shutdown', array( $this, 'reconcile' ), 20 );
		add_action( 'wc_after_products_starting_sales', array( $this, 'on_sales_starting' ), 10, 1 );
		add_action( 'wc_after_products_ending_sales', array( $this, 'on_sales_ending' ), 10, 1 );
		add_action( self::SWEEP_HOOK, array( __CLASS__, 'run_sweep' ) );

		add_action( 'update_option_woocommerce_prices_include_tax', array( $this, 'on_tax_option_change' ), 10, 2 );
		add_action( 'update_option_woocommerce_tax_display_shop', array( $this, 'on_tax_option_change' ), 10, 2 );
		add_action( 'update_option_woocommerce_tax_display_cart', array( $this, 'on_tax_option_change' ), 10, 2 );
		add_action( 'update_option_woocommerce_calc_taxes', array( $this, 'on_tax_option_change' ), 10, 2 );

		self::ensure_scheduled();
		if ( $this->should_resume() ) {
			self::kick( 10 );
		}
	}

	/**
	 * Remember the schedule stored in the database before this save replaces it.
	 *
	 * WooCommerce clears _sale_price_dates_from / _to while starting or ending
	 * a scheduled sale, so the later hook can no longer read them.
	 *
	 * @param WC_Product $product Product about to be saved.
	 */
	public function capture_sale_dates( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$id = $product->get_id();
		if ( $id < 1 ) {
			return;
		}

		$this->prior_sale_dates[ $id ] = array(
			'from' => $this->sale_meta_timestamp( $id, '_sale_price_dates_from' ),
			'to'   => $this->sale_meta_timestamp( $id, '_sale_price_dates_to' ),
		);
	}

	/**
	 * Record a product save. Variable parents are skipped; their children are recorded.
	 *
	 * @param WC_Product $product Saved product.
	 */
	public function on_product_save( $product ) {
		if ( ! $product instanceof WC_Product || ! $this->recording_enabled() ) {
			return;
		}

		if ( $product->is_type( 'grouped' ) ) {
			return;
		}

		if ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof WC_Product ) {
					$this->record_product( $child, $this->scheduled_record_time( $child ) );
				}
			}
			return;
		}

		$this->record_product( $product, $this->scheduled_record_time( $product ) );
	}

	/**
	 * Queue a price-meta write. Reconciled on shutdown so direct meta updates are kept.
	 *
	 * @param int    $meta_id    Meta row ID.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value New value.
	 */
	public function on_meta_change( $meta_id, $object_id, $meta_key, $meta_value ) {
		unset( $meta_id, $meta_value );
		$this->queue_price_meta( $object_id, $meta_key );
	}

	/**
	 * Queue a price-meta delete.
	 *
	 * @param array<int, int>|int $meta_ids   Deleted meta IDs.
	 * @param int                 $object_id  Post ID.
	 * @param string              $meta_key   Meta key.
	 * @param mixed               $meta_value Old value.
	 */
	public function on_meta_delete( $meta_ids, $object_id, $meta_key, $meta_value ) {
		unset( $meta_ids, $meta_value );
		$this->queue_price_meta( $object_id, $meta_key );
	}

	/**
	 * Write queued products once meta updates for this request have settled.
	 */
	public function reconcile() {
		if ( array() === $this->queue || ! $this->recording_enabled() ) {
			return;
		}

		$ids         = $this->queue;
		$this->queue = array();

		foreach ( $ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			if ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child instanceof WC_Product ) {
						$this->record_product( $child, null );
					}
				}
				continue;
			}

			if ( $product->is_type( 'grouped' ) ) {
				continue;
			}

			$this->record_product( $product, null );
		}
	}

	/**
	 * Sale start. The timestamp is the schedule Woo just cleared.
	 *
	 * @param array<int, int> $product_ids Products whose sale started.
	 */
	public function on_sales_starting( $product_ids ) {
		$this->record_scheduled_ids( $product_ids, 'from' );
	}

	/**
	 * Sale end. The timestamp is the schedule Woo just cleared.
	 *
	 * @param array<int, int> $product_ids Products whose sale ended.
	 */
	public function on_sales_ending( $product_ids ) {
		$this->record_scheduled_ids( $product_ids, 'to' );
	}

	/**
	 * Display or storage tax changed, so customer-facing prices must be rewritten.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $value     New option value.
	 */
	public function on_tax_option_change( $old_value = null, $value = null ) {
		unset( $old_value, $value );

		if ( ! $this->recording_enabled() ) {
			return;
		}

		if ( Sidrena_Cijena_History::DB_VERSION !== (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' ) ) {
			return;
		}

		update_option( self::TAX_RESET_OPTION, 'yes', false );
		update_option( self::RERECORD_OPTION, 'yes', false );
		self::kick( 5 );
	}

	/**
	 * One batch. The seed chains until the catalog is done; the daily run then
	 * checks one batch per day. A tax change walks the catalog again.
	 */
	public function sweep() {
		if ( ! $this->recording_enabled() ) {
			return;
		}

		if ( Sidrena_Cijena_History::DB_VERSION !== (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' ) ) {
			return;
		}

		if ( get_transient( self::LOCK_KEY ) ) {
			self::kick( 30 );
			return;
		}

		set_transient( self::LOCK_KEY, 1, 5 * MINUTE_IN_SECONDS );

		try {
			$this->sweep_batch();
		} catch ( Throwable $exception ) {
			Sidrena_Cijena_Plugin::log_exception( $exception );
		} finally {
			delete_transient( self::LOCK_KEY );
		}
	}

	/**
	 * Process BATCH_SIZE products after the stored cursor.
	 */
	private function sweep_batch() {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 );
		}
		ignore_user_abort( true );

		$reset = 'yes' === get_option( self::TAX_RESET_OPTION );
		if ( $reset ) {
			delete_option( self::TAX_RESET_OPTION );
			$offset = 0;
		} else {
			$offset = absint( get_option( self::OFFSET_OPTION, 0 ) );
		}

		$seed     = 'yes' !== get_option( self::SEED_DONE_OPTION );
		$rerecord = 'yes' === get_option( self::RERECORD_OPTION );
		$source   = $seed ? 'seed' : 'live';
		$ids      = self::ids_after( $offset, self::BATCH_SIZE );

		if ( null === $ids ) {
			if ( $reset ) {
				update_option( self::TAX_RESET_OPTION, 'yes', false );
			}
			self::kick( 60 );
			return;
		}

		if ( array() === $ids ) {
			$this->finish_pass( $seed );
			return;
		}

		$last = $offset;
		foreach ( $ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product instanceof WC_Product ) {
				Sidrena_Cijena_History::instance()->record( $product, $source, null );
			}
			$last = (int) $product_id;
		}

		update_option( self::OFFSET_OPTION, $last, false );

		$more = self::ids_after( $last, 1 );
		if ( null === $more ) {
			self::kick( 60 );
			return;
		}

		if ( array() === $more ) {
			$this->finish_pass( $seed );
			return;
		}

		if ( $seed || $rerecord ) {
			self::kick( 15 );
		}
	}

	/**
	 * The cursor wrapped. Keep chaining when a tax reset landed mid-pass.
	 *
	 * @param bool $seed Whether this pass is the initial seed.
	 */
	private function finish_pass( $seed ) {
		update_option( self::OFFSET_OPTION, 0, false );

		if ( $seed ) {
			update_option( self::SEED_DONE_OPTION, 'yes', false );
		}

		if ( 'yes' === get_option( self::TAX_RESET_OPTION ) ) {
			self::kick( 15 );
			return;
		}

		delete_option( self::RERECORD_OPTION );
	}

	/**
	 * @param WC_Product $product Product.
	 * @param int|null   $at      Scheduled unix UTC, or null for now.
	 */
	private function record_product( $product, $at ) {
		$id = $product->get_id();
		if ( $id < 1 ) {
			return;
		}

		// Shutdown can skip a product already stored in this request.
		// A scheduled timestamp still has to run: record() moves that split back.
		if ( null === $at && isset( $this->recorded[ $id ] ) ) {
			return;
		}

		$this->recorded[ $id ] = true;
		Sidrena_Cijena_History::instance()->record( $product, 'live', $at );
	}

	/**
	 * @param array<int, int>|mixed $product_ids IDs from WooCommerce.
	 * @param string                $which       from|to.
	 */
	private function record_scheduled_ids( $product_ids, $which ) {
		if ( ! is_array( $product_ids ) || ! $this->recording_enabled() ) {
			return;
		}

		foreach ( $product_ids as $product_id ) {
			$product_id = absint( $product_id );
			$product    = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			if ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child instanceof WC_Product ) {
						$this->record_product( $child, $this->captured_timestamp( absint( $child_id ), $which ) );
					}
				}
				continue;
			}

			if ( $product->is_type( 'grouped' ) ) {
				continue;
			}

			$this->record_product( $product, $this->captured_timestamp( $product_id, $which ) );
		}
	}

	/**
	 * @param int    $product_id Product ID.
	 * @param string $which      from|to.
	 * @return int|null
	 */
	private function captured_timestamp( $product_id, $which ) {
		if ( ! isset( $this->prior_sale_dates[ $product_id ][ $which ] ) ) {
			return null;
		}

		$stamp = (int) $this->prior_sale_dates[ $product_id ][ $which ];
		if ( $stamp < 1 ) {
			return null;
		}

		return $stamp;
	}

	/**
	 * Use the scheduled instant when this save is Woo starting or ending that sale.
	 *
	 * @param WC_Product $product Saved product.
	 * @return int|null
	 */
	private function scheduled_record_time( $product ) {
		$id = $product->get_id();
		if ( $id < 1 || ! isset( $this->prior_sale_dates[ $id ] ) ) {
			return null;
		}

		$prior = $this->prior_sale_dates[ $id ];
		$now   = time();

		$from_cleared = $prior['from'] > 0 && null === $product->get_date_on_sale_from();
		$to_cleared   = $prior['to'] > 0 && null === $product->get_date_on_sale_to();

		if ( $to_cleared && $prior['to'] <= $now && ! $product->is_on_sale() ) {
			return (int) $prior['to'];
		}

		if ( $from_cleared && $prior['from'] <= $now && $product->is_on_sale() ) {
			return (int) $prior['from'];
		}

		return null;
	}

	/**
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 */
	private function queue_price_meta( $object_id, $meta_key ) {
		if ( ! in_array( (string) $meta_key, self::price_meta_keys(), true ) || ! $this->recording_enabled() ) {
			return;
		}

		$object_id = absint( $object_id );
		if ( $object_id < 1 ) {
			return;
		}

		$this->queue[ $object_id ] = $object_id;
	}

	/**
	 * @param int $product_id Product ID.
	 * @param string $meta_key Sale date meta key.
	 * @return int
	 */
	private function sale_meta_timestamp( $product_id, $meta_key ) {
		$raw = get_post_meta( $product_id, $meta_key, true );
		if ( '' === $raw || null === $raw || ! is_numeric( $raw ) ) {
			return 0;
		}

		return (int) $raw;
	}

	/**
	 * @return bool
	 */
	private function recording_enabled() {
		return Sidrena_Cijena_Lowest_Settings::instance()->is_recording();
	}

	/**
	 * An unfinished seed or tax rewrite should keep moving if cron was interrupted.
	 *
	 * @return bool
	 */
	private function should_resume() {
		if ( ! $this->recording_enabled() ) {
			return false;
		}

		if ( Sidrena_Cijena_History::DB_VERSION !== (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' ) ) {
			return false;
		}

		if ( 'yes' !== get_option( self::SEED_DONE_OPTION ) ) {
			return true;
		}

		return 'yes' === get_option( self::RERECORD_OPTION );
	}

	/**
	 * @return array<int, string>
	 */
	private static function price_meta_keys() {
		return array(
			'_price',
			'_regular_price',
			'_sale_price',
			'_sale_price_dates_from',
			'_sale_price_dates_to',
		);
	}

	/**
	 * Priced products and variations after a cursor. Variable and grouped parents are omitted.
	 *
	 * @param int $after_id Last processed ID.
	 * @param int $limit    Maximum rows.
	 * @return array<int, int>|null Null when the query failed.
	 */
	private static function ids_after( $after_id, $limit ) {
		global $wpdb;

		$after_id = absint( $after_id );
		$limit    = max( 1, min( 500, absint( $limit ) ) );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID
				FROM {$wpdb->posts} p
				WHERE p.ID > %d
					AND p.post_status IN ('publish', 'private', 'inherit')
					AND p.post_type IN ('product', 'product_variation')
					AND p.ID NOT IN (
						SELECT tr.object_id
						FROM {$wpdb->term_relationships} tr
						INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
						INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
						WHERE tt.taxonomy = 'product_type'
							AND t.slug IN ('variable', 'variable-subscription', 'grouped')
					)
				ORDER BY p.ID ASC
				LIMIT %d",
				$after_id,
				$limit
			)
		);

		if ( ! is_array( $ids ) || '' !== $wpdb->last_error ) {
			return null;
		}

		return array_map( 'absint', $ids );
	}

	/**
	 * Make sure the recurring daily event exists. Single-event seed runs are separate.
	 */
	public static function ensure_scheduled() {
		if ( self::has_daily_event() ) {
			return;
		}

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::SWEEP_HOOK );
	}

	/**
	 * @return bool
	 */
	private static function has_daily_event() {
		if ( ! function_exists( '_get_cron_array' ) ) {
			return false !== wp_next_scheduled( self::SWEEP_HOOK );
		}

		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return false;
		}

		foreach ( $crons as $hooks ) {
			if ( empty( $hooks[ self::SWEEP_HOOK ] ) || ! is_array( $hooks[ self::SWEEP_HOOK ] ) ) {
				continue;
			}

			foreach ( $hooks[ self::SWEEP_HOOK ] as $event ) {
				if ( isset( $event['schedule'] ) && 'daily' === $event['schedule'] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Queue a one-off sweep if nothing is already due soon.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function kick( $delay = 10 ) {
		$delay = max( 1, absint( $delay ) );
		$when  = time() + $delay;
		$next  = wp_next_scheduled( self::SWEEP_HOOK );
		if ( $next && $next <= $when + 60 ) {
			return;
		}

		wp_schedule_single_event( $when, self::SWEEP_HOOK );
	}
}
