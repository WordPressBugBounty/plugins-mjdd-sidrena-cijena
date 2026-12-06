<?php
/**
 * Price intervals for the 30-day lowest price.
 *
 * One open row per product (valid_to = 0). A real price change closes it and
 * opens the next interval. The same applied price does not open a new row;
 * only regular/sale flags are updated. Zero-length rows are deleted.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Table {$wpdb->prefix}sidrena_price_history.
 */
class Sidrena_Cijena_History {

	const DB_VERSION = '2.0.0';

	const DB_OPTION = 'sidrena_cijena_db_version';

	/**
	 * Set to 1 after adjacent identical rows have been merged once.
	 */
	const MERGED_OPTION = 'sidrena_cijena_history_merged';

	/**
	 * Last product id finished by the resumable merge. Removed when the pass ends.
	 */
	const MERGE_CURSOR = 'sidrena_cijena_history_merge_after';

	/**
	 * Products merged on one request.
	 */
	const MERGE_BATCH = 500;

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Re-entry guard. Recording must not write product meta.
	 *
	 * @var bool
	 */
	private static $recording = false;

	/**
	 * Product whose intervals are being written.
	 *
	 * @var int
	 */
	private $pending_product_id = 0;

	/**
	 * Whether this record() call changed an interval or its sale flags.
	 *
	 * @var bool
	 */
	private $history_changed = false;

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
	 * Create or update the table when the stored db version differs.
	 */
	public static function maybe_upgrade() {
		Sidrena_Cijena_Lowest_Settings::add_defaults();

		$stored = (string) get_option( self::DB_OPTION, '' );
		if ( self::DB_VERSION !== $stored ) {
			if ( ! self::install() ) {
				return;
			}
			Sidrena_Cijena_History_Recorder::start_seed();
		}

		self::maybe_merge_identical();
	}

	/**
	 * Collapse adjacent identical rows once. Each request handles one batch.
	 */
	private static function maybe_merge_identical() {
		if ( 1 === (int) get_option( self::MERGED_OPTION, 0 ) ) {
			return;
		}

		if ( self::DB_VERSION !== (string) get_option( self::DB_OPTION, '' ) ) {
			return;
		}

		self::instance()->merge_identical_batch();
	}

	/**
	 * dbDelta install. Safe to run more than once.
	 *
	 * @return bool Whether the table exists afterwards.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL auto_increment,
  product_id bigint(20) unsigned NOT NULL,
  valid_from bigint(20) unsigned NOT NULL,
  valid_to bigint(20) unsigned NOT NULL default 0,
  price decimal(19,4) NOT NULL,
  price_display decimal(19,4) NOT NULL,
  tax_basis varchar(12) NOT NULL,
  is_sale tinyint(1) NULL,
  regular_price decimal(19,4) NULL,
  sale_price decimal(19,4) NULL,
  source varchar(16) NOT NULL,
  source_ref varchar(64) NULL,
  actor_user_id bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY product_time (product_id,valid_from,valid_to),
  UNIQUE KEY src (source,source_ref)
) {$charset};";

		dbDelta( $sql );

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found !== $table ) {
			return false;
		}

		update_option( self::DB_OPTION, self::DB_VERSION, false );

		return true;
	}

	/**
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'sidrena_price_history';
	}

	/**
	 * Close the previous interval when the applied price changed, and open a new one.
	 *
	 * Variable parents and grouped products are skipped. An empty price closes
	 * the open interval and does not start a new one.
	 *
	 * @param WC_Product|int $product Product or ID. Variations use their own ID.
	 * @param string         $source  live|seed|borko|igor1|ecijene.
	 * @param int|null       $at      Unix UTC. Null means now.
	 * @return bool
	 */
	public function record( $product, $source = 'live', $at = null ) {
		if ( self::$recording ) {
			return false;
		}

		self::$recording          = true;
		$this->history_changed    = false;
		$this->pending_product_id = 0;

		try {
			$written = $this->write_record( $product, $source, $at );
		} catch ( Throwable $exception ) {
			Sidrena_Cijena_Plugin::log_exception( $exception );
			$written = false;
		}

		$changed_id               = $this->pending_product_id;
		$changed                  = $this->history_changed;
		$this->pending_product_id = 0;
		$this->history_changed    = false;
		self::$recording          = false;

		// The cached 30-day result is stale once an interval or sale flag moves.
		if ( $changed && $changed_id > 0 ) {
			delete_post_meta( $changed_id, '_sidrena_najnizi_30' );
		}

		return $written;
	}

	/**
	 * Intervals that overlap [from, to). Open rows (valid_to = 0) run to the end.
	 *
	 * @param int $product_id Product or variation ID.
	 * @param int $from       Window start, unix UTC, inclusive.
	 * @param int $to         Window end, unix UTC, exclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public function rows_in_window( $product_id, $from, $to ) {
		global $wpdb;

		$product_id = absint( $product_id );
		$from       = (int) $from;
		$to         = (int) $to;
		if ( $product_id < 1 || $to <= $from ) {
			return array();
		}

		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE product_id = %d AND valid_from < %d AND ( valid_to = 0 OR valid_to > %d ) ORDER BY valid_from ASC, id ASC",
				$product_id,
				$to,
				$from
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Earliest valid_from, or 0 when the product has no rows.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	public function first_seen( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return 0;
		}

		$table = self::table_name();
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(valid_from) FROM {$table} WHERE product_id = %d",
				$product_id
			)
		);

		if ( null === $value || '' === $value ) {
			return 0;
		}

		return (int) $value;
	}

	/**
	 * Start of the contiguous interval chain that reaches the current open row.
	 *
	 * A gap means earlier rows are not proof. Returns 0 when there is no history.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	public function coverage_start( $product_id ) {
		$rows = $this->all_rows( $product_id );
		if ( array() === $rows ) {
			return 0;
		}

		$index = count( $rows ) - 1;
		$open  = $this->open_row( $product_id );
		if ( is_array( $open ) ) {
			foreach ( $rows as $i => $row ) {
				if ( (int) $row['id'] === (int) $open['id'] ) {
					$index = (int) $i;
					break;
				}
			}
		}

		$start = (int) $rows[ $index ]['valid_from'];
		for ( $i = $index; $i > 0; $i-- ) {
			$prev_to  = (int) $rows[ $i - 1 ]['valid_to'];
			$cur_from = (int) $rows[ $i ]['valid_from'];
			if ( $prev_to > 0 && $prev_to < $cur_from ) {
				break;
			}
			$start = (int) $rows[ $i - 1 ]['valid_from'];
		}

		return $start;
	}

	/**
	 * The current interval, or null.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return array<string, mixed>|null
	 */
	public function open_row( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return null;
		}

		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE product_id = %d AND valid_to = 0 ORDER BY valid_from DESC, id DESC LIMIT 1",
				$product_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param WC_Product|int $product Product or ID.
	 * @param string         $source  Source tag.
	 * @param int|null       $at      Unix UTC.
	 * @return bool
	 */
	private function write_record( $product, $source, $at ) {
		if ( self::DB_VERSION !== (string) get_option( self::DB_OPTION, '' ) ) {
			return false;
		}

		if ( ! Sidrena_Cijena_Lowest_Settings::instance()->is_recording() ) {
			return false;
		}

		$product = $this->resolve_product( $product );
		if ( ! $product || $this->is_skipped_type( $product ) ) {
			return false;
		}

		$product_id = $product->get_id();
		if ( $product_id < 1 ) {
			return false;
		}

		$this->pending_product_id = $product_id;

		$at     = $this->normalize_time( $at );
		$source = $this->normalize_source( $source );
		$snap   = $this->snapshot( $product );

		$this->collapse_open_rows( $product_id );
		$open = $this->open_row( $product_id );

		if ( null === $snap ) {
			if ( is_array( $open ) && $at > (int) $open['valid_from'] ) {
				$this->close_row( $open, $at );
			}
			return false;
		}

		if ( is_array( $open ) ) {
			if ( $this->same_price( $open, $snap ) ) {
				// Only a split opened in this request can move backward to a
				// scheduled instant. An older row is not rewritten.
				if ( $at < (int) $open['valid_from'] && (int) $open['valid_from'] >= time() - 180 ) {
					$this->rewind_split( $open, $at );
				}
				$this->maybe_update_annotations( $open, $snap );
				return true;
			}

			// A scheduled time before the open row would overlap history we
			// already stored. Keep the change, but start it now.
			if ( $at < (int) $open['valid_from'] ) {
				$at = time();
			}

			if ( $at === (int) $open['valid_from'] ) {
				$this->delete_row( (int) $open['id'] );
			} else {
				$this->close_row( $open, $at );
			}
		} else {
			$at = $this->avoid_overlap( $product_id, $at );
		}

		// A neighbor that already ends at this instant, with the same applied
		// price, is lengthened instead of storing a second copy.
		if ( $this->extend_touching_identical( $product_id, $at, $snap ) ) {
			return true;
		}

		return $this->insert_row( $product_id, $at, $snap, $source );
	}

	/**
	 * @param WC_Product|int $product Product or ID.
	 * @return WC_Product|null
	 */
	private function resolve_product( $product ) {
		if ( $product instanceof WC_Product ) {
			return $product;
		}

		if ( ! is_numeric( $product ) || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$loaded = wc_get_product( (int) $product );

		return $loaded instanceof WC_Product ? $loaded : null;
	}

	/**
	 * Parents have no price of their own. Children are recorded separately.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private function is_skipped_type( $product ) {
		return $product->is_type( 'variable' )
			|| $product->is_type( 'variable-subscription' )
			|| $product->is_type( 'grouped' );
	}

	/**
	 * @param int|null $at Unix UTC or null.
	 * @return int
	 */
	private function normalize_time( $at ) {
		$now = time();
		if ( null === $at || '' === $at || ! is_numeric( $at ) ) {
			return $now;
		}

		$at = (int) $at;
		if ( $at < 1 || $at > $now + 120 ) {
			return $now;
		}

		return $at;
	}

	/**
	 * @param string $source Requested source.
	 * @return string
	 */
	private function normalize_source( $source ) {
		$source  = is_string( $source ) ? $source : '';
		$allowed = array( 'live', 'seed', 'borko', 'igor1', 'ecijene' );
		if ( ! in_array( $source, $allowed, true ) ) {
			return 'live';
		}

		return $source;
	}

	/**
	 * Applied price and the price shown to the customer.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>|null Null when the product has no price.
	 */
	private function snapshot( $product ) {
		$price = $this->format_decimal( $product->get_price() );
		if ( null === $price ) {
			return null;
		}

		$display = $price;
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$shown = $this->format_decimal( wc_get_price_to_display( $product ) );
			if ( null !== $shown ) {
				$display = $shown;
			}
		}

		return array(
			'price'         => $price,
			'price_display' => $display,
			'tax_basis'     => $this->tax_basis(),
			'is_sale'       => $product->is_on_sale() ? 1 : 0,
			'regular_price' => $this->format_decimal( $product->get_regular_price() ),
			'sale_price'    => $this->format_decimal( $product->get_sale_price() ),
		);
	}

	/**
	 * How the stored product price is entered: incl, excl, or none.
	 *
	 * The importer must use this same helper. Taxes off is none, not incl.
	 *
	 * @return string
	 */
	public function tax_basis() {
		if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
			return 'none';
		}

		if ( function_exists( 'wc_prices_include_tax' ) && wc_prices_include_tax() ) {
			return 'incl';
		}

		return 'excl';
	}

	/**
	 * @param mixed $value Raw amount.
	 * @return string|null Four decimal places, or null when empty.
	 */
	private function format_decimal( $value ) {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		return number_format( (float) $value, 4, '.', '' );
	}

	/**
	 * Applied price, display price, and tax basis. Sale flags are not a new interval.
	 *
	 * @param array<string, mixed> $row  Stored row.
	 * @param array<string, mixed> $snap Fresh snapshot.
	 * @return bool
	 */
	private function same_price( $row, $snap ) {
		return $this->dec_eq( $row['price'], $snap['price'] )
			&& $this->dec_eq( $row['price_display'], $snap['price_display'] )
			&& (string) $row['tax_basis'] === (string) $snap['tax_basis'];
	}

	/**
	 * @param mixed $stored Database value.
	 * @param mixed $new    Snapshot value.
	 * @return bool
	 */
	private function dec_eq( $stored, $new ) {
		return self::decimal_eq( $stored, $new );
	}

	/**
	 * @param mixed $stored Database value.
	 * @param mixed $new    Snapshot value.
	 * @return bool
	 */
	private static function decimal_eq( $stored, $new ) {
		$stored_empty = null === $stored || '' === $stored;
		$new_empty    = null === $new || '' === $new;
		if ( $stored_empty || $new_empty ) {
			return $stored_empty && $new_empty;
		}

		return abs( (float) $stored - (float) $new ) < 0.00005;
	}

	/**
	 * @param mixed $stored Database flag.
	 * @param mixed $new    Snapshot flag.
	 * @return bool
	 */
	private function flag_eq( $stored, $new ) {
		return self::flag_match( $stored, $new );
	}

	/**
	 * @param mixed $stored Database flag.
	 * @param mixed $new    Snapshot flag.
	 * @return bool
	 */
	private static function flag_match( $stored, $new ) {
		$stored_empty = null === $stored || '' === $stored;
		$new_empty    = null === $new || '' === $new;
		if ( $stored_empty || $new_empty ) {
			return $stored_empty && $new_empty;
		}

		return (int) $stored === (int) $new;
	}

	/**
	 * Same price shown to the customer, tax basis, and sale flags.
	 *
	 * The stored Woo price is ignored: two touching rows with these fields
	 * equal are one interval.
	 *
	 * @param array<string, mixed> $left  Row or snapshot.
	 * @param array<string, mixed> $right Row or snapshot.
	 * @return bool
	 */
	public static function same_applied( $left, $right ) {
		if ( ! is_array( $left ) || ! is_array( $right ) ) {
			return false;
		}

		$left_basis  = isset( $left['tax_basis'] ) ? (string) $left['tax_basis'] : '';
		$right_basis = isset( $right['tax_basis'] ) ? (string) $right['tax_basis'] : '';
		if ( $left_basis !== $right_basis ) {
			return false;
		}

		return self::decimal_eq( isset( $left['price_display'] ) ? $left['price_display'] : null, isset( $right['price_display'] ) ? $right['price_display'] : null )
			&& self::flag_match( isset( $left['is_sale'] ) ? $left['is_sale'] : null, isset( $right['is_sale'] ) ? $right['is_sale'] : null )
			&& self::decimal_eq( isset( $left['regular_price'] ) ? $left['regular_price'] : null, isset( $right['regular_price'] ) ? $right['regular_price'] : null )
			&& self::decimal_eq( isset( $left['sale_price'] ) ? $left['sale_price'] : null, isset( $right['sale_price'] ) ? $right['sale_price'] : null );
	}

	/**
	 * Keep a single open row. Older open rows are closed at the newest start.
	 *
	 * @param int $product_id Product ID.
	 */
	private function collapse_open_rows( $product_id ) {
		global $wpdb;

		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, valid_from FROM {$table} WHERE product_id = %d AND valid_to = 0 ORDER BY valid_from ASC, id ASC",
				$product_id
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
			return;
		}

		$keep      = array_pop( $rows );
		$keep_from = (int) $keep['valid_from'];
		foreach ( $rows as $row ) {
			if ( (int) $row['valid_from'] >= $keep_from ) {
				$this->delete_row( (int) $row['id'] );
			} else {
				$this->set_valid_to( (int) $row['id'], $keep_from );
			}
		}
	}

	/**
	 * Move a split that was written at cron time back to the scheduled instant.
	 *
	 * Only when the previous interval ends exactly where the open one starts,
	 * so an unobserved earlier price is never invented.
	 *
	 * @param array<string, mixed> $open Open row.
	 * @param int                  $at   Earlier unix UTC.
	 */
	private function rewind_split( $open, $at ) {
		global $wpdb;

		$open_from = (int) $open['valid_from'];
		if ( $at < 1 || $at >= $open_from ) {
			return;
		}

		$table = self::table_name();
		$prev  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, valid_from FROM {$table} WHERE product_id = %d AND id <> %d AND valid_to = %d ORDER BY id DESC LIMIT 1",
				(int) $open['product_id'],
				(int) $open['id'],
				$open_from
			),
			ARRAY_A
		);

		if ( ! is_array( $prev ) || (int) $prev['valid_from'] >= $at ) {
			return;
		}

		$this->set_valid_to( (int) $prev['id'], $at );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET valid_from = %d WHERE id = %d",
				$at,
				(int) $open['id']
			)
		);
	}

	/**
	 * @param array<string, mixed> $open Open row.
	 * @param int                  $at   Close timestamp.
	 */
	private function close_row( $open, $at ) {
		if ( (int) $open['valid_from'] >= $at ) {
			$this->delete_row( (int) $open['id'] );
			return;
		}

		$this->set_valid_to( (int) $open['id'], $at );
	}

	/**
	 * @param int $row_id Row ID.
	 * @param int $at     New valid_to.
	 */
	private function set_valid_to( $row_id, $at ) {
		global $wpdb;

		$table = self::table_name();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET valid_to = %d WHERE id = %d",
				$at,
				$row_id
			)
		);
		$this->mark_changed();
	}

	/**
	 * @param int $row_id Row ID.
	 */
	private function delete_row( $row_id ) {
		global $wpdb;

		$table = self::table_name();
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE id = %d",
				$row_id
			)
		);
		$this->mark_changed();
	}

	/**
	 * Do not start an interval inside a row that already ended later.
	 *
	 * @param int $product_id Product ID.
	 * @param int $at         Requested start.
	 * @return int
	 */
	private function avoid_overlap( $product_id, $at ) {
		global $wpdb;

		$table  = self::table_name();
		$latest = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT valid_to FROM {$table} WHERE product_id = %d ORDER BY valid_from DESC, id DESC LIMIT 1",
				$product_id
			),
			ARRAY_A
		);

		if ( ! is_array( $latest ) ) {
			return $at;
		}

		$end = (int) $latest['valid_to'];
		if ( $end > $at ) {
			return $end;
		}

		return $at;
	}

	/**
	 * @param array<string, mixed> $row  Stored row.
	 * @param array<string, mixed> $snap Fresh snapshot.
	 */
	private function maybe_update_annotations( $row, $snap ) {
		$same = $this->flag_eq( $row['is_sale'], $snap['is_sale'] )
			&& $this->dec_eq( $row['regular_price'], $snap['regular_price'] )
			&& $this->dec_eq( $row['sale_price'], $snap['sale_price'] );
		if ( $same ) {
			return;
		}

		$this->mark_changed();

		global $wpdb;

		$table  = self::table_name();
		$sets   = array();
		$params = array();

		if ( null === $snap['is_sale'] ) {
			$sets[] = 'is_sale = NULL';
		} else {
			$sets[]   = 'is_sale = %d';
			$params[] = (int) $snap['is_sale'];
		}

		if ( null === $snap['regular_price'] ) {
			$sets[] = 'regular_price = NULL';
		} else {
			$sets[]   = 'regular_price = %s';
			$params[] = $snap['regular_price'];
		}

		if ( null === $snap['sale_price'] ) {
			$sets[] = 'sale_price = NULL';
		} else {
			$sets[]   = 'sale_price = %s';
			$params[] = $snap['sale_price'];
		}

		$params[] = (int) $row['id'];
		$sql     = "UPDATE {$table} SET " . implode( ', ', $sets ) . ' WHERE id = %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are built above; values go through prepare.
		$wpdb->query( $wpdb->prepare( $sql, ...$params ) );
	}

	/**
	 * @param int                  $product_id Product ID.
	 * @param int                  $at         valid_from.
	 * @param array<string, mixed> $snap       Price snapshot.
	 * @param string               $source     Source tag.
	 * @return bool
	 */
	private function insert_row( $product_id, $at, $snap, $source ) {
		global $wpdb;

		$actor  = get_current_user_id();
		$table  = self::table_name();
		$fields = array(
			'product_id'    => array( (int) $product_id, '%d' ),
			'valid_from'    => array( (int) $at, '%d' ),
			'valid_to'      => array( 0, '%d' ),
			'price'         => array( $snap['price'], '%s' ),
			'price_display' => array( $snap['price_display'], '%s' ),
			'tax_basis'     => array( $snap['tax_basis'], '%s' ),
			'is_sale'       => array( $snap['is_sale'], null === $snap['is_sale'] ? null : '%d' ),
			'regular_price' => array( $snap['regular_price'], null === $snap['regular_price'] ? null : '%s' ),
			'sale_price'    => array( $snap['sale_price'], null === $snap['sale_price'] ? null : '%s' ),
			'source'        => array( $source, '%s' ),
			'source_ref'    => array( null, null ),
			'actor_user_id' => array( $actor > 0 ? (int) $actor : null, $actor > 0 ? '%d' : null ),
		);

		$names  = array();
		$marks  = array();
		$params = array();
		foreach ( $fields as $name => $pair ) {
			$names[] = $name;
			if ( null === $pair[1] ) {
				$marks[] = 'NULL';
				continue;
			}
			$marks[]  = $pair[1];
			$params[] = $pair[0];
		}

		$sql = "INSERT INTO {$table} (" . implode( ', ', $names ) . ') VALUES (' . implode( ', ', $marks ) . ')';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are assembled above, values are passed to prepare.
		$result = $wpdb->query( $wpdb->prepare( $sql, ...$params ) );

		if ( false !== $result ) {
			$this->mark_changed();
		} elseif ( '' !== $wpdb->last_error && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error(
				'Bazna cijena history: ' . $wpdb->last_error,
				array( 'source' => 'sidrena-cijena' )
			);
		}

		return false !== $result;
	}

	/**
	 * Remember that this record() call changed stored history.
	 */
	private function mark_changed() {
		$this->history_changed = true;
	}

	/**
	 * @param int $product_id Product ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function all_rows( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return array();
		}

		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, valid_from, valid_to FROM {$table} WHERE product_id = %d ORDER BY valid_from ASC, id ASC",
				$product_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Reopen a row that already ends where the new interval would start.
	 *
	 * Recording always opens the current interval (valid_to = 0). Extending
	 * is skipped when a later row would be covered by that open end.
	 *
	 * @param int                  $product_id Product ID.
	 * @param int                  $at         New valid_from.
	 * @param array<string, mixed> $snap       Price snapshot.
	 * @return bool
	 */
	private function extend_touching_identical( $product_id, $at, $snap ) {
		global $wpdb;

		$at = (int) $at;
		if ( $at < 1 ) {
			return false;
		}

		$table = self::table_name();
		$later = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE product_id = %d AND valid_from >= %d LIMIT 1",
				$product_id,
				$at
			)
		);
		if ( null !== $later && '' !== $later ) {
			return false;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, price_display, tax_basis, is_sale, regular_price, sale_price FROM {$table} WHERE product_id = %d AND valid_to = %d ORDER BY id ASC",
				$product_id,
				$at
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return false;
		}

		foreach ( $rows as $row ) {
			if ( ! self::same_applied( $row, $snap ) ) {
				continue;
			}

			$this->set_valid_to( (int) $row['id'], 0 );
			return true;
		}

		return false;
	}

	/**
	 * One batch of the one-off merge. Sets the flag when nothing remains.
	 */
	private function merge_identical_batch() {
		global $wpdb;

		$table = self::table_name();
		$after = (int) get_option( self::MERGE_CURSOR, 0 );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT product_id FROM {$table} WHERE product_id > %d ORDER BY product_id ASC LIMIT %d",
				$after,
				self::MERGE_BATCH
			)
		);

		if ( ! is_array( $ids ) || '' !== (string) $wpdb->last_error ) {
			return;
		}

		if ( array() === $ids ) {
			$this->finish_merge();
			return;
		}

		foreach ( $ids as $product_id ) {
			$this->merge_product_rows( (int) $product_id );
		}

		$last = (int) $ids[ count( $ids ) - 1 ];
		if ( count( $ids ) < self::MERGE_BATCH ) {
			$this->finish_merge();
			return;
		}

		update_option( self::MERGE_CURSOR, $last, false );
	}

	/**
	 * Mark the merge finished and drop the cursor.
	 */
	private function finish_merge() {
		update_option( self::MERGED_OPTION, 1, false );
		delete_option( self::MERGE_CURSOR );
	}

	/**
	 * Join identical rows that touch or overlap. A gap is left alone.
	 *
	 * @param int $product_id Product ID.
	 */
	private function merge_product_rows( $product_id ) {
		global $wpdb;

		if ( $product_id < 1 ) {
			return;
		}

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, valid_from, valid_to, price_display, tax_basis, is_sale, regular_price, sale_price FROM {$table} WHERE product_id = %d ORDER BY valid_from ASC, id ASC",
				$product_id
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
			return;
		}

		$i     = 0;
		$guard = 0;
		while ( $i < count( $rows ) - 1 ) {
			$guard++;
			if ( $guard > 10000 ) {
				return;
			}

			if ( ! self::rows_join( $rows[ $i ], $rows[ $i + 1 ] ) ) {
				$i++;
				continue;
			}

			$new_to = self::joined_end( $rows[ $i ]['valid_to'], $rows[ $i + 1 ]['valid_to'] );
			$kept   = (int) $rows[ $i ]['id'];
			$drop   = (int) $rows[ $i + 1 ]['id'];

			if ( (int) $rows[ $i ]['valid_to'] !== $new_to ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
				$updated = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET valid_to = %d WHERE id = %d",
						$new_to,
						$kept
					)
				);
				if ( false === $updated ) {
					$i++;
					continue;
				}
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
			$deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE id = %d",
					$drop
				)
			);
			if ( false === $deleted ) {
				$i++;
				continue;
			}

			$rows[ $i ]['valid_to'] = $new_to;
			array_splice( $rows, $i + 1, 1 );
		}
	}

	/**
	 * Identical rows with no gap between them.
	 *
	 * @param array<string, mixed> $prev Earlier row.
	 * @param array<string, mixed> $next Later row.
	 * @return bool
	 */
	private static function rows_join( $prev, $next ) {
		if ( ! self::same_applied( $prev, $next ) ) {
			return false;
		}

		$start = isset( $next['valid_from'] ) ? (int) $next['valid_from'] : 0;
		if ( $start < 1 ) {
			return false;
		}

		$end = isset( $prev['valid_to'] ) ? (int) $prev['valid_to'] : 0;
		if ( 0 === $end ) {
			return true;
		}

		return $end >= $start;
	}

	/**
	 * @param mixed $left  Earlier valid_to. 0 means open.
	 * @param mixed $right Later valid_to. 0 means open.
	 * @return int
	 */
	private static function joined_end( $left, $right ) {
		$left  = (int) $left;
		$right = (int) $right;
		if ( 0 === $left || 0 === $right ) {
			return 0;
		}

		return $left > $right ? $left : $right;
	}
}
