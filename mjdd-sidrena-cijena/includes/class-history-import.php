<?php
/**
 * Import price intervals from another plugin's table.
 *
 * Idempotent via UNIQUE(source, source_ref). Live and seed rows are left as
 * they are; an imported interval is trimmed so it does not cover their time.
 * A piece that only touches an identical row extends that row and is not inserted.
 * Rows from price_history_original and post meta _lowest_price_30_days are
 * never read.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detect Borko, Igor, and eCijene history and copy it in batches.
 */
class Sidrena_Cijena_History_Import {

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Cached detect() payload.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private $detected = null;

	/**
	 * Column map for the interval-shaped price_history table.
	 *
	 * @var array<string, string>|null
	 */
	private $borko_map = null;

	/**
	 * Column map for the 5-column price_history table.
	 *
	 * @var array<string, string>|null
	 */
	private $igor_map = null;

	/**
	 * Column map for ecijene_price_events.
	 *
	 * @var array<string, mixed>|null
	 */
	private $ecijene_map = null;

	/**
	 * Existing intervals that win over the import, per product and source.
	 *
	 * @var array<string, array<int, array{0:int,1:int}>>
	 */
	private $blockers = array();

	/**
	 * Intervals inserted earlier in this request.
	 *
	 * @var array<int, array<int, array{0:int,1:int}>>
	 */
	private $extra_blockers = array();

	/**
	 * source|source_ref keys already stored or simulated.
	 *
	 * @var array<string, bool>
	 */
	private $known_refs = array();

	/**
	 * Tax basis for this request.
	 *
	 * @var string|null
	 */
	private $tax_basis = null;

	/**
	 * Rows inserted or extended in this request, including identity fields.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private $staged = array();

	/**
	 * Insert id from the last successful insert_row().
	 *
	 * @var int
	 */
	private $last_insert_id = 0;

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
	 * Sources that can be imported, with row counts.
	 *
	 * Keys are borko, igor, and ecijene. available is false when the table
	 * or the expected columns are missing. The two price_history shapes are
	 * mutually exclusive.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function detect() {
		if ( null !== $this->detected ) {
			return $this->detected;
		}

		$history = $this->external_table( 'price_history' );
		$columns = $this->show_columns( $history );
		$mapped  = $this->map_price_history( $columns );

		$borko_rows = 0;
		$igor_rows  = 0;
		$this->borko_map = null;
		$this->igor_map  = null;

		if ( is_array( $mapped ) && '' !== $history ) {
			$mapped['table'] = $history;
			$count           = $this->count_rows( $history );
			if ( 'borko' === $mapped['kind'] ) {
				$this->borko_map = $mapped;
				$borko_rows      = $count;
			} else {
				$this->igor_map = $mapped;
				$igor_rows      = $count;
			}
		}

		$events  = $this->external_table( 'ecijene_price_events' );
		$ecijene = $this->map_ecijene( $this->show_columns( $events ) );
		$ecijene_rows = 0;
		$this->ecijene_map = null;
		if ( is_array( $ecijene ) && '' !== $events ) {
			$ecijene['table']    = $events;
			$this->ecijene_map   = $ecijene;
			$ecijene_rows        = $this->count_rows( $events );
		}

		$this->detected = array(
			'borko'   => array(
				'key'       => 'borko',
				'available' => null !== $this->borko_map,
				'rows'      => $borko_rows,
				'label'     => __( 'Usklađenost cijena (Media X) — price_history', 'mjdd-sidrena-cijena' ),
			),
			'igor'    => array(
				'key'       => 'igor',
				'available' => null !== $this->igor_map,
				'rows'      => $igor_rows,
				'label'     => __( 'Lowest Price (Igor) / Borko 2.x — price_history', 'mjdd-sidrena-cijena' ),
			),
			'ecijene' => array(
				'key'       => 'ecijene',
				'available' => null !== $this->ecijene_map,
				'rows'      => $ecijene_rows,
				'label'     => __( 'eCijene — ecijene_price_events', 'mjdd-sidrena-cijena' ),
			),
		);

		return $this->detected;
	}

	/**
	 * Copy one batch. Safe to call again with the returned next_offset.
	 *
	 * @param string $source  borko|igor|ecijene.
	 * @param bool   $dry_run Count without writing when true.
	 * @param int    $batch   Rows (borko) or products (igor, ecijene) per call.
	 * @param int    $offset  Offset into that sequence.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	public function import( $source, $dry_run, $batch, $offset ) {
		$source  = is_string( $source ) ? strtolower( trim( $source ) ) : '';
		$dry_run = (bool) $dry_run;
		$batch   = (int) $batch;
		$offset  = (int) $offset;
		if ( $batch < 1 ) {
			$batch = 200;
		}
		if ( $batch > 1000 ) {
			$batch = 1000;
		}
		if ( $offset < 0 ) {
			$offset = 0;
		}

		if ( 'igor1' === $source ) {
			$source = 'igor';
		}

		if ( ! in_array( $source, array( 'borko', 'igor', 'ecijene' ), true ) ) {
			return $this->stopped( $offset, 'unknown_source' );
		}

		if ( ! $this->sidrena_table_ready() ) {
			return $this->stopped( $offset, 'no_table' );
		}

		$found = $this->detect();
		if ( empty( $found[ $source ]['available'] ) ) {
			return $this->stopped( $offset, 'unavailable' );
		}

		if ( 'borko' === $source ) {
			return $this->import_borko( $dry_run, $batch, $offset );
		}

		if ( 'igor' === $source ) {
			return $this->import_events( $this->igor_map, 'igor1', 'i', false, $dry_run, $batch, $offset );
		}

		return $this->import_events( $this->ecijene_map, 'ecijene', 'e', true, $dry_run, $batch, $offset );
	}

	/**
	 * Rows, products, and how many products reach back at least 30 days.
	 *
	 * @return array{rows:int,products:int,open:int,coverage_30d:int,sources:array<string,array{rows:int,products:int}>}
	 */
	public function stats() {
		$empty = array(
			'rows'          => 0,
			'products'      => 0,
			'open'          => 0,
			'coverage_30d'  => 0,
			'sources'       => array(),
		);

		$table = $this->sidrena_table();
		if ( '' === $table || ! $this->table_exists( $table ) ) {
			return $empty;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$empty['rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$empty['products'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table}" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$empty['open'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE valid_to = 0" );

		$window = 2592000;
		if ( class_exists( 'Sidrena_Cijena_Lowest', false ) ) {
			$window = (int) Sidrena_Cijena_Lowest::WINDOW;
		}
		$cutoff = time() - $window;
		if ( $cutoff < 0 ) {
			$cutoff = 0;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table; the cutoff is a placeholder.
		$covered = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM ( SELECT product_id FROM {$table} GROUP BY product_id HAVING MIN(valid_from) > 0 AND MIN(valid_from) <= %d ) sidrena_coverage",
				$cutoff
			)
		);
		$empty['coverage_30d'] = (int) $covered;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$sources = $wpdb->get_results( "SELECT source, COUNT(*) AS row_count, COUNT(DISTINCT product_id) AS product_count FROM {$table} GROUP BY source", ARRAY_A );
		if ( is_array( $sources ) ) {
			foreach ( $sources as $row ) {
				$name = isset( $row['source'] ) ? (string) $row['source'] : '';
				if ( '' === $name ) {
					continue;
				}
				$empty['sources'][ $name ] = array(
					'rows'     => isset( $row['row_count'] ) ? (int) $row['row_count'] : 0,
					'products' => isset( $row['product_count'] ) ? (int) $row['product_count'] : 0,
				);
			}
		}

		return $empty;
	}

	/**
	 * Drop time already covered by other intervals. Half-open [from, to); 0 is open.
	 *
	 * @param int                              $from     Start, unix UTC.
	 * @param int                              $to       End, or 0 when the interval is still open.
	 * @param array<int, array{0:int,1:int}>   $blockers Intervals that win.
	 * @return array<int, array{0:int,1:int}>
	 */
	public static function trim_against( $from, $to, $blockers ) {
		$from = (int) $from;
		$to   = (int) $to;
		if ( $from < 1 || ( 0 !== $to && $to <= $from ) ) {
			return array();
		}

		$pieces = array( array( $from, $to ) );
		if ( ! is_array( $blockers ) ) {
			return $pieces;
		}

		foreach ( $blockers as $blocker ) {
			if ( ! is_array( $blocker ) || ! isset( $blocker[0], $blocker[1] ) ) {
				continue;
			}

			$block_from = (int) $blocker[0];
			$block_to   = (int) $blocker[1];
			if ( $block_from < 1 || ( 0 !== $block_to && $block_to <= $block_from ) ) {
				continue;
			}

			$next = array();
			foreach ( $pieces as $piece ) {
				$start     = (int) $piece[0];
				$end       = (int) $piece[1];
				$end_at    = ( 0 === $end ) ? PHP_INT_MAX : $end;
				$block_end = ( 0 === $block_to ) ? PHP_INT_MAX : $block_to;

				if ( $start >= $block_end || $block_from >= $end_at ) {
					$next[] = array( $start, $end );
					continue;
				}

				if ( $start < $block_from ) {
					$next[] = array( $start, $block_from );
				}

				if ( 0 !== $block_to && $block_to < $end_at ) {
					$next[] = array( $block_to, $end );
				}
			}

			$pieces = $next;
			if ( array() === $pieces ) {
				break;
			}
		}

		return $pieces;
	}

	/**
	 * @param bool $dry_run Count only.
	 * @param int  $batch   Row count.
	 * @param int  $offset  Row offset.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	private function import_borko( $dry_run, $batch, $offset ) {
		global $wpdb;

		$map   = $this->borko_map;
		$table = $map['table'];
		$cols  = array( $map['id'], $map['product'], $map['price'], $map['time'] );
		foreach ( array( 'end', 'type', 'regular', 'sale', 'actor' ) as $key ) {
			if ( '' !== $map[ $key ] ) {
				$cols[] = $map[ $key ];
			}
		}
		$cols = array_unique( $cols );
		$list = implode( ', ', array_map( array( $this, 'ident' ), $cols ) );
		$id   = $this->ident( $map['id'] );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers were checked against SHOW COLUMNS.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$list} FROM {$table} ORDER BY {$id} ASC LIMIT %d OFFSET %d",
				$batch,
				$offset
			),
			ARRAY_A
		);

		$counts   = $this->blank_counts( $offset );
		$affected = array();
		if ( ! is_array( $rows ) ) {
			if ( '' !== $wpdb->last_error ) {
				$counts['reasons']['db_error'] = 1;
			}
			return $counts;
		}

		foreach ( $rows as $row ) {
			$counts['read']++;
			$this->consume_borko_row( $row, $map, $dry_run, $counts, $affected );
		}

		return $this->finish( $counts, $offset, count( $rows ), $batch, $dry_run, $affected );
	}

	/**
	 * @param array<string, mixed>          $row      Source row.
	 * @param array<string, string>         $map      Column map.
	 * @param bool                          $dry_run  Count only.
	 * @param array<string, mixed>          $counts   Running totals.
	 * @param array<int, bool>              $affected Product ids to refresh.
	 */
	private function consume_borko_row( $row, $map, $dry_run, &$counts, &$affected ) {
		$source_id = isset( $row[ $map['id'] ] ) ? (string) $row[ $map['id'] ] : '';
		if ( '' === $source_id || ! ctype_digit( $source_id ) ) {
			$this->bump( $counts, 'bad_id' );
			return;
		}

		$product_id = isset( $row[ $map['product'] ] ) ? (int) $row[ $map['product'] ] : 0;
		if ( $product_id < 1 ) {
			$this->bump( $counts, 'bad_product' );
			return;
		}

		$from = $this->parse_time( isset( $row[ $map['time'] ] ) ? $row[ $map['time'] ] : null );
		if ( $from < 1 ) {
			$this->bump( $counts, 'unknown_start' );
			return;
		}

		$to = 0;
		if ( '' !== $map['end'] ) {
			$to = $this->parse_time( isset( $row[ $map['end'] ] ) ? $row[ $map['end'] ] : null );
		}
		if ( 0 !== $to && $to <= $from ) {
			$this->bump( $counts, 'zero_length' );
			return;
		}

		$price = $this->format_decimal( isset( $row[ $map['price'] ] ) ? $row[ $map['price'] ] : null );
		if ( null === $price ) {
			$this->bump( $counts, 'empty_price' );
			return;
		}

		$type    = '';
		if ( '' !== $map['type'] && isset( $row[ $map['type'] ] ) ) {
			$type = strtolower( (string) $row[ $map['type'] ] );
		}
		$is_sale = ( 'sale' === $type ) ? 1 : 0;
		$regular = ( '' !== $map['regular'] ) ? $this->format_decimal( isset( $row[ $map['regular'] ] ) ? $row[ $map['regular'] ] : null ) : null;
		$sale    = ( '' !== $map['sale'] ) ? $this->format_decimal( isset( $row[ $map['sale'] ] ) ? $row[ $map['sale'] ] : null ) : null;
		$actor   = 0;
		if ( '' !== $map['actor'] && isset( $row[ $map['actor'] ] ) && is_numeric( $row[ $map['actor'] ] ) ) {
			$actor = (int) $row[ $map['actor'] ];
		}

		$this->commit_interval( $product_id, $from, $to, $price, $is_sale, $regular, $sale, $actor, 'borko', 'b', $source_id, $dry_run, $counts, $affected );
	}

	/**
	 * Turn consecutive events into intervals, one product group per step.
	 *
	 * @param array<string, mixed> $map      Column map including table.
	 * @param string               $source   borko|igor1|ecijene stored value.
	 * @param string               $prefix   b, i, or e.
	 * @param bool                 $cents    Divide integer/cent amounts by 100.
	 * @param bool                 $dry_run  Count only.
	 * @param int                  $batch    Groups per call.
	 * @param int                  $offset   Group offset.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	private function import_events( $map, $source, $prefix, $cents, $dry_run, $batch, $offset ) {
		$counts   = $this->blank_counts( $offset );
		$affected = array();
		$groups   = $this->event_groups( $map, $batch, $offset );
		if ( null === $groups ) {
			$counts['reasons']['db_error'] = 1;
			return $counts;
		}

		foreach ( $groups as $group ) {
			$this->import_event_group( $map, $group, $source, $prefix, $cents, $dry_run, $counts, $affected );
		}

		return $this->finish( $counts, $offset, count( $groups ), $batch, $dry_run, $affected );
	}

	/**
	 * @param array<string, mixed> $map    Column map.
	 * @param int                  $batch  Limit.
	 * @param int                  $offset Offset.
	 * @return array<int, array{product_id:int,variation_id:int}>|null Null on SQL error.
	 */
	private function event_groups( $map, $batch, $offset ) {
		global $wpdb;

		$table   = $map['table'];
		$product = $this->ident( $map['product'] );

		if ( '' === $map['variation'] ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers were checked against SHOW COLUMNS.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT {$product} FROM {$table} ORDER BY {$product} ASC LIMIT %d OFFSET %d",
					$batch,
					$offset
				)
			);
			if ( ! is_array( $ids ) || '' !== $wpdb->last_error ) {
				return null;
			}
			$groups = array();
			foreach ( $ids as $id ) {
				$groups[] = array(
					'product_id'   => (int) $id,
					'variation_id' => 0,
				);
			}
			return $groups;
		}

		$variation = $this->ident( $map['variation'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers were checked against SHOW COLUMNS.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$product} AS product_id, IFNULL({$variation}, 0) AS variation_id FROM {$table} GROUP BY {$product}, IFNULL({$variation}, 0) ORDER BY {$product} ASC, IFNULL({$variation}, 0) ASC LIMIT %d OFFSET %d",
				$batch,
				$offset
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return null;
		}

		$groups = array();
		foreach ( $rows as $row ) {
			$groups[] = array(
				'product_id'   => isset( $row['product_id'] ) ? (int) $row['product_id'] : 0,
				'variation_id' => isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0,
			);
		}

		return $groups;
	}

	/**
	 * @param array<string, mixed>     $map       Column map.
	 * @param array{product_id:int,variation_id:int} $group Group key.
	 * @param string                   $source    Stored source.
	 * @param string                   $prefix    Ref prefix.
	 * @param bool                     $cents     Scale the amount.
	 * @param bool                     $dry_run   Count only.
	 * @param array<string, mixed>     $counts    Running totals.
	 * @param array<int, bool>         $affected  Product ids to refresh.
	 */
	private function import_event_group( $map, $group, $source, $prefix, $cents, $dry_run, &$counts, &$affected ) {
		$rows = $this->fetch_events( $map, $group['product_id'], $group['variation_id'] );
		if ( null === $rows ) {
			$this->bump( $counts, 'db_error' );
			return;
		}

		$events = array();
		foreach ( $rows as $row ) {
			$counts['read']++;
			$source_id = isset( $row[ $map['id'] ] ) ? (string) $row[ $map['id'] ] : '';
			if ( '' === $source_id || ! ctype_digit( $source_id ) ) {
				$this->bump( $counts, 'bad_id' );
				continue;
			}

			$stamp = $this->parse_time( isset( $row[ $map['time'] ] ) ? $row[ $map['time'] ] : null );
			if ( $stamp < 1 ) {
				$this->bump( $counts, 'unknown_start' );
				continue;
			}

			$raw = isset( $row[ $map['price'] ] ) ? $row[ $map['price'] ] : null;
			if ( $cents && ! empty( $map['cents'] ) && is_numeric( $raw ) ) {
				$raw = (float) $raw / 100;
			}
			$price = $this->format_decimal( $raw );
			if ( null === $price ) {
				$this->bump( $counts, 'empty_price' );
				continue;
			}

			$events[] = array(
				'id'    => (int) $source_id,
				'time'  => $stamp,
				'price' => $price,
			);
		}

		if ( array() === $events ) {
			return;
		}

		usort(
			$events,
			static function ( $left, $right ) {
				if ( $left['time'] === $right['time'] ) {
					if ( $left['id'] === $right['id'] ) {
						return 0;
					}
					return ( $left['id'] < $right['id'] ) ? -1 : 1;
				}
				return ( $left['time'] < $right['time'] ) ? -1 : 1;
			}
		);

		$product_id = $group['variation_id'] > 0 ? $group['variation_id'] : $group['product_id'];
		if ( $product_id < 1 ) {
			$missing = count( $events );
			for ( $i = 0; $i < $missing; $i++ ) {
				$this->bump( $counts, 'bad_product' );
			}
			return;
		}

		$last = count( $events ) - 1;
		foreach ( $events as $index => $event ) {
			$to = 0;
			if ( $index < $last ) {
				$to = (int) $events[ $index + 1 ]['time'];
			}
			if ( 0 !== $to && $to <= (int) $event['time'] ) {
				$this->bump( $counts, 'zero_length' );
				continue;
			}

			$this->commit_interval(
				$product_id,
				(int) $event['time'],
				$to,
				$event['price'],
				null,
				null,
				null,
				0,
				$source,
				$prefix,
				(string) $event['id'],
				$dry_run,
				$counts,
				$affected
			);
		}
	}

	/**
	 * @param array<string, mixed> $map          Column map.
	 * @param int                  $product_id   Parent or simple id.
	 * @param int                  $variation_id Variation id, or 0.
	 * @return array<int, array<string, mixed>>|null
	 */
	private function fetch_events( $map, $product_id, $variation_id ) {
		global $wpdb;

		$table   = $map['table'];
		$cols    = array( $map['id'], $map['product'], $map['price'], $map['time'] );
		if ( '' !== $map['variation'] ) {
			$cols[] = $map['variation'];
		}
		$cols    = array_unique( $cols );
		$list    = implode( ', ', array_map( array( $this, 'ident' ), $cols ) );
		$product = $this->ident( $map['product'] );
		$time    = $this->ident( $map['time'] );
		$id      = $this->ident( $map['id'] );

		if ( '' === $map['variation'] ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers were checked against SHOW COLUMNS.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT {$list} FROM {$table} WHERE {$product} = %d ORDER BY {$time} ASC, {$id} ASC",
					$product_id
				),
				ARRAY_A
			);
		} else {
			$variation = $this->ident( $map['variation'] );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers were checked against SHOW COLUMNS.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT {$list} FROM {$table} WHERE {$product} = %d AND IFNULL({$variation}, 0) = %d ORDER BY {$time} ASC, {$id} ASC",
					$product_id,
					$variation_id
				),
				ARRAY_A
			);
		}

		if ( ! is_array( $rows ) ) {
			return null;
		}

		return $rows;
	}

	/**
	 * Insert one source interval after trimming it against rows that win.
	 *
	 * @param int                  $product_id Product or variation id.
	 * @param int                  $from       Start.
	 * @param int                  $to         End, or 0.
	 * @param string               $price      Decimal amount.
	 * @param int|null             $is_sale    1, 0, or null when the source does not say.
	 * @param string|null          $regular    Regular price, or null.
	 * @param string|null          $sale       Sale price, or null.
	 * @param int                  $actor      User id, or 0.
	 * @param string               $source     Stored source.
	 * @param string               $prefix     b, i, or e.
	 * @param string               $source_id  Source primary key.
	 * @param bool                 $dry_run    Count only.
	 * @param array<string, mixed> $counts     Running totals.
	 * @param array<int, bool>     $affected   Product ids to refresh.
	 */
	private function commit_interval( $product_id, $from, $to, $price, $is_sale, $regular, $sale, $actor, $source, $prefix, $source_id, $dry_run, &$counts, &$affected ) {
		$pieces = self::trim_against( $from, $to, $this->blockers_for( $product_id, $source ) );
		if ( array() === $pieces ) {
			$this->bump( $counts, $this->source_id_known( $source, $prefix, $source_id ) ? 'duplicate' : 'overlap' );
			return;
		}

		$wrote  = 0;
		$merged = 0;
		$errors = 0;
		foreach ( $pieces as $index => $piece ) {
			$ref = $this->fragment_ref( $prefix, $source_id, (int) $index );
			if ( $this->ref_known( $source, $ref ) ) {
				continue;
			}

			if ( $this->absorb_touching( $product_id, (int) $piece[0], (int) $piece[1], $price, $is_sale, $regular, $sale, $dry_run ) ) {
				// The source key is remembered only for this request. The row
				// was not inserted, so the unique key is not involved, and a
				// later run finds the stretched interval and trims to nothing.
				$this->remember_ref( $source, $ref );
				$merged++;
				$affected[ $product_id ] = true;
				continue;
			}

			$inserted_id = 0;
			if ( ! $dry_run ) {
				$saved = $this->insert_row( $product_id, $piece[0], $piece[1], $price, $is_sale, $regular, $sale, $actor, $source, $ref );
				if ( 'duplicate' === $saved ) {
					$this->remember_ref( $source, $ref );
					continue;
				}
				if ( true !== $saved ) {
					$errors++;
					continue;
				}
				$inserted_id = $this->last_insert_id;
			}

			$this->remember_ref( $source, $ref );
			$this->remember_blocker( $product_id, $piece[0], $piece[1] );
			$this->remember_staged( $product_id, (int) $piece[0], (int) $piece[1], $price, $is_sale, $regular, $sale, $inserted_id, $source );
			$wrote++;
			$affected[ $product_id ] = true;
		}

		if ( $merged > 0 ) {
			$this->bump( $counts, 'merged', $merged );
		}

		if ( $wrote > 0 ) {
			$counts['inserted'] += $wrote;
			return;
		}

		if ( $merged > 0 ) {
			return;
		}

		$this->bump( $counts, $errors > 0 ? 'db_error' : 'duplicate' );
	}

	/**
	 * @param int         $product_id Product id.
	 * @param int         $from       Start.
	 * @param int         $to         End or 0.
	 * @param string      $price      Decimal.
	 * @param int|null    $is_sale    Sale flag.
	 * @param string|null $regular    Regular price.
	 * @param string|null $sale       Sale price.
	 * @param int         $actor      User id.
	 * @param string      $source     Source tag.
	 * @param string      $ref        source_ref.
	 * @return bool|string True, false, or duplicate.
	 */
	private function insert_row( $product_id, $from, $to, $price, $is_sale, $regular, $sale, $actor, $source, $ref ) {
		global $wpdb;

		if ( ! in_array( $source, array( 'borko', 'igor1', 'ecijene' ), true ) ) {
			return false;
		}

		$table  = $this->sidrena_table();
		$fields = array(
			'product_id'    => array( (int) $product_id, '%d' ),
			'valid_from'    => array( (int) $from, '%d' ),
			'valid_to'      => array( (int) $to, '%d' ),
			'price'         => array( $price, '%s' ),
			'price_display' => array( $price, '%s' ),
			'tax_basis'     => array( $this->tax_basis(), '%s' ),
			'is_sale'       => array( $is_sale, null === $is_sale ? null : '%d' ),
			'regular_price' => array( $regular, null === $regular ? null : '%s' ),
			'sale_price'    => array( $sale, null === $sale ? null : '%s' ),
			'source'        => array( $source, '%s' ),
			'source_ref'    => array( $ref, '%s' ),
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
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are assembled above; values go through prepare.
		$result = $wpdb->query( $wpdb->prepare( $sql, ...$params ) );
		if ( false === $result && false !== stripos( (string) $wpdb->last_error, 'Duplicate' ) ) {
			return 'duplicate';
		}
		if ( false === $result ) {
			return false;
		}

		$this->last_insert_id = (int) $wpdb->insert_id;

		return true;
	}

	/**
	 * Every interval already stored for the product, plus rows written in this request.
	 *
	 * Live and seed rows win. A repeated import of the same source id finds its
	 * source_ref and is counted as a duplicate instead of a second copy.
	 *
	 * @param int    $product_id Product id.
	 * @param string $source     Source being imported. Separates the cache only.
	 * @return array<int, array{0:int,1:int}>
	 */
	private function blockers_for( $product_id, $source ) {
		$key = $product_id . '|' . $source;
		if ( ! isset( $this->blockers[ $key ] ) ) {
			$this->blockers[ $key ] = $this->load_blockers( $product_id );
		}

		if ( empty( $this->extra_blockers[ $product_id ] ) ) {
			return $this->blockers[ $key ];
		}

		return array_merge( $this->blockers[ $key ], $this->extra_blockers[ $product_id ] );
	}

	/**
	 * @param int $product_id Product id.
	 * @return array<int, array{0:int,1:int}>
	 */
	private function load_blockers( $product_id ) {
		global $wpdb;

		$table = $this->sidrena_table();
		if ( '' === $table || $product_id < 1 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT valid_from, valid_to FROM {$table} WHERE product_id = %d ORDER BY valid_from ASC, id ASC",
				$product_id
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$blockers = array();
		foreach ( $rows as $row ) {
			$blockers[] = array( (int) $row['valid_from'], (int) $row['valid_to'] );
		}

		return $blockers;
	}

	/**
	 * @param int $product_id Product id.
	 * @param int $from       Start.
	 * @param int $to         End or 0.
	 */
	private function remember_blocker( $product_id, $from, $to ) {
		if ( ! isset( $this->extra_blockers[ $product_id ] ) ) {
			$this->extra_blockers[ $product_id ] = array();
		}
		$this->extra_blockers[ $product_id ][] = array( (int) $from, (int) $to );
	}

	/**
	 * @param string $source Stored source.
	 * @param string $ref    source_ref.
	 * @return bool
	 */
	private function ref_known( $source, $ref ) {
		$key = $source . '|' . $ref;
		if ( isset( $this->known_refs[ $key ] ) ) {
			return true;
		}

		global $wpdb;

		$table = $this->sidrena_table();
		if ( '' === $table ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE source = %s AND source_ref = %s LIMIT 1",
				$source,
				$ref
			)
		);
		if ( null === $found || '' === $found ) {
			return false;
		}

		$this->known_refs[ $key ] = true;

		return true;
	}

	/**
	 * True when this source row was stored before, including a split fragment.
	 *
	 * @param string $source    Stored source.
	 * @param string $prefix    b, i, or e.
	 * @param string $source_id Source primary key.
	 * @return bool
	 */
	private function source_id_known( $source, $prefix, $source_id ) {
		if ( $this->ref_known( $source, $this->fragment_ref( $prefix, $source_id, 0 ) ) ) {
			return true;
		}

		return $this->ref_known( $source, $this->fragment_ref( $prefix, $source_id, 1 ) );
	}

	/**
	 * @param string $source Stored source.
	 * @param string $ref    source_ref.
	 */
	private function remember_ref( $source, $ref ) {
		$this->known_refs[ $source . '|' . $ref ] = true;
	}

	/**
	 * First fragment keeps b:123. Further fragments are b:123#2, b:123#3, …
	 *
	 * @param string $prefix    b, i, or e.
	 * @param string $source_id Source primary key.
	 * @param int    $index     Zero-based fragment.
	 * @return string
	 */
	private function fragment_ref( $prefix, $source_id, $index ) {
		if ( 'i' !== $prefix && 'e' !== $prefix ) {
			$prefix = 'b';
		}

		$ref = $prefix . ':' . $source_id;
		if ( $index > 0 ) {
			$ref .= '#' . ( $index + 1 );
		}

		return $ref;
	}

	/**
	 * @param array<string, mixed> $counts Running totals.
	 * @param string               $reason Skip reason.
	 * @param int                  $times  How many rows to count.
	 */
	private function bump( &$counts, $reason, $times = 1 ) {
		$times = (int) $times;
		if ( $times < 1 ) {
			return;
		}

		$counts['skipped'] += $times;
		if ( ! isset( $counts['reasons'][ $reason ] ) ) {
			$counts['reasons'][ $reason ] = 0;
		}
		$counts['reasons'][ $reason ] += $times;
	}

	/**
	 * @param int $offset Current offset.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	private function blank_counts( $offset ) {
		return array(
			'read'        => 0,
			'inserted'    => 0,
			'skipped'     => 0,
			'reasons'     => array(),
			'next_offset' => (int) $offset,
			'done'        => true,
		);
	}

	/**
	 * @param int    $offset Offset.
	 * @param string $reason Why the import cannot run.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	private function stopped( $offset, $reason ) {
		$counts                     = $this->blank_counts( $offset );
		$counts['reasons'][ $reason ] = 1;

		return $counts;
	}

	/**
	 * @param array<string, mixed> $counts   Totals.
	 * @param int                  $offset   Start offset.
	 * @param int                  $fetched  Items handled.
	 * @param int                  $batch    Requested size.
	 * @param bool                 $dry_run  Count only.
	 * @param array<int, bool>     $affected Product ids.
	 * @return array{read:int,inserted:int,skipped:int,reasons:array<string,int>,next_offset:int,done:bool}
	 */
	private function finish( $counts, $offset, $fetched, $batch, $dry_run, $affected ) {
		$counts['next_offset'] = (int) $offset + (int) $fetched;
		$counts['done']        = (int) $fetched < (int) $batch;

		if ( $dry_run ) {
			return $counts;
		}

		foreach ( array_keys( $affected ) as $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id < 1 ) {
				continue;
			}
			if ( class_exists( 'Sidrena_Cijena_Lowest', false ) ) {
				Sidrena_Cijena_Lowest::invalidate( $product_id );
				continue;
			}
			delete_post_meta( $product_id, '_sidrena_najnizi_30' );
		}

		return $counts;
	}

	/**
	 * Quote a column name. The name has already been limited to [A-Za-z0-9_].
	 *
	 * @param string $name Column name.
	 * @return string
	 */
	private function ident( $name ) {
		return '`' . $name . '`';
	}

	/**
	 * @param string $suffix Table name without the WordPress prefix.
	 * @return string Empty when the name is not a safe identifier.
	 */
	private function external_table( $suffix ) {
		global $wpdb;

		$table = $wpdb->prefix . $suffix;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return '';
		}

		return $table;
	}

	/**
	 * @return string
	 */
	private function sidrena_table() {
		if ( ! class_exists( 'Sidrena_Cijena_History', false ) ) {
			return '';
		}

		$table = Sidrena_Cijena_History::table_name();
		if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return '';
		}

		return $table;
	}

	/**
	 * @return bool
	 */
	private function sidrena_table_ready() {
		$table = $this->sidrena_table();

		return '' !== $table && $this->table_exists( $table );
	}

	/**
	 * @param string $table Validated table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return false;
		}

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		return $found === $table;
	}

	/**
	 * @param string $table Validated table name.
	 * @return int
	 */
	private function count_rows( $table ) {
		global $wpdb;

		if ( ! $this->table_exists( $table ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a validated identifier.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * @param string $table Table name, or empty.
	 * @return array<string, array{name:string,type:string,key:string}>
	 */
	private function show_columns( $table ) {
		global $wpdb;

		$map = array();
		if ( '' === $table || ! $this->table_exists( $table ) ) {
			return $map;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a validated identifier.
		$rows = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$field = isset( $row['Field'] ) ? (string) $row['Field'] : '';
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $field ) ) {
				continue;
			}
			$map[ strtolower( $field ) ] = array(
				'name' => $field,
				'type' => isset( $row['Type'] ) ? strtolower( (string) $row['Type'] ) : '',
				'key'  => isset( $row['Key'] ) ? (string) $row['Key'] : '',
			);
		}

		return $map;
	}

	/**
	 * Interval shape (timestamp_end or type) is Borko. The older shape is Igor.
	 *
	 * @param array<string, array{name:string,type:string,key:string}> $columns Columns.
	 * @return array<string, string>|null
	 */
	private function map_price_history( $columns ) {
		if ( ! isset( $columns['product_id'], $columns['price'], $columns['timestamp'] ) ) {
			return null;
		}

		$has_end  = isset( $columns['timestamp_end'] );
		$has_type = isset( $columns['type'] );
		$kind     = ( $has_end || $has_type ) ? 'borko' : 'igor';
		$id = $this->pick_column(
			$columns,
			'borko' === $kind ? array( 'price_history_id', 'id' ) : array( 'id', 'price_history_id' ),
			true
		);
		if ( '' === $id ) {
			return null;
		}

		return array(
			'kind'      => $kind,
			'id'        => $id,
			'product'   => $columns['product_id']['name'],
			'variation' => '',
			'price'     => $columns['price']['name'],
			'time'      => $columns['timestamp']['name'],
			'end'       => $has_end ? $columns['timestamp_end']['name'] : '',
			'type'      => $has_type ? $columns['type']['name'] : '',
			'regular'   => isset( $columns['regular_price'] ) ? $columns['regular_price']['name'] : '',
			'sale'      => isset( $columns['sale_price'] ) ? $columns['sale_price']['name'] : '',
			'actor'     => isset( $columns['actor_user_id'] ) ? $columns['actor_user_id']['name'] : '',
			'cents'     => false,
		);
	}

	/**
	 * @param array<string, array{name:string,type:string,key:string}> $columns Columns.
	 * @return array<string, mixed>|null
	 */
	private function map_ecijene( $columns ) {
		if ( ! isset( $columns['product_id'] ) ) {
			return null;
		}

		$price = $this->pick_price_column( $columns );
		$time = $this->pick_column(
			$columns,
			array( 'created_gmt', 'recorded_gmt', 'created_at', 'recorded_at', 'event_time', 'event_at', 'changed_at', 'timestamp', 'unixtime', 'unix_time', 'date_created', 'created', 'datetime', 'time', 'date' )
		);
		$id   = $this->pick_column( $columns, array( 'id', 'event_id', 'price_event_id' ), true );
		if ( null === $price || '' === $time || '' === $id ) {
			return null;
		}

		$variation = '';
		if ( isset( $columns['variation_id'] ) ) {
			$variation = $columns['variation_id']['name'];
		} elseif ( isset( $columns['variation'] ) ) {
			$variation = $columns['variation']['name'];
		}

		return array(
			'id'        => $id,
			'product'   => $columns['product_id']['name'],
			'variation' => $variation,
			'price'     => $price['name'],
			'cents'     => $this->column_is_cents( $price ),
			'time'      => $time,
		);
	}

	/**
	 * @param array<string, array{name:string,type:string,key:string}> $columns Columns.
	 * @param array<int, string>                                       $prefer  Lower-case names, first hit wins.
	 * @param bool                                                     $primary Use the primary key when none of the names exist.
	 * @return string Actual column name, or empty.
	 */
	private function pick_column( $columns, $prefer, $primary = false ) {
		foreach ( $prefer as $name ) {
			if ( isset( $columns[ $name ] ) ) {
				return $columns[ $name ]['name'];
			}
		}

		if ( ! $primary ) {
			return '';
		}

		foreach ( $columns as $meta ) {
			if ( isset( $meta['key'] ) && 'PRI' === $meta['key'] ) {
				return $meta['name'];
			}
		}

		return '';
	}

	/**
	 * @param array<string, array{name:string,type:string,key:string}> $columns Columns.
	 * @return array{name:string,type:string,key:string}|null
	 */
	private function pick_price_column( $columns ) {
		foreach ( array( 'price_cents', 'amount_cents', 'price_cent', 'cents' ) as $name ) {
			if ( isset( $columns[ $name ] ) ) {
				return $columns[ $name ];
			}
		}

		foreach ( $columns as $lower => $meta ) {
			if ( false !== strpos( $lower, 'cent' ) ) {
				return $meta;
			}
		}

		foreach ( array( 'price', 'amount', 'price_amount', 'value' ) as $name ) {
			if ( isset( $columns[ $name ] ) ) {
				return $columns[ $name ];
			}
		}

		foreach ( $columns as $lower => $meta ) {
			if ( false === strpos( $lower, 'price' ) ) {
				continue;
			}
			if ( false !== strpos( $lower, 'regular' ) || false !== strpos( $lower, 'display' ) ) {
				continue;
			}
			return $meta;
		}

		return null;
	}

	/**
	 * eCijene stores cents in an integer column, or in a column whose name says so.
	 * A decimal price is already in currency units.
	 *
	 * @param array{name:string,type:string,key:string} $column Column.
	 * @return bool
	 */
	private function column_is_cents( $column ) {
		$name = strtolower( $column['name'] );
		if ( false !== strpos( $name, 'cent' ) ) {
			return true;
		}

		$type = $column['type'];

		return 0 === strpos( $type, 'smallint' )
			|| 0 === strpos( $type, 'mediumint' )
			|| 0 === strpos( $type, 'bigint' )
			|| 0 === strpos( $type, 'int' );
	}

	/**
	 * Unix time. Numeric 0, empty, and unparseable values mean "unknown".
	 *
	 * @param mixed $value Raw column value.
	 * @return int
	 */
	private function parse_time( $value ) {
		if ( null === $value || '' === $value ) {
			return 0;
		}

		if ( is_numeric( $value ) ) {
			$stamp = (int) $value;
			if ( $stamp > 100000000000 ) {
				$stamp = (int) floor( $stamp / 1000 );
			}
			return $stamp > 0 ? $stamp : 0;
		}

		$stamp = strtotime( (string) $value );
		if ( false === $stamp || $stamp < 1 ) {
			return 0;
		}

		return (int) $stamp;
	}

	/**
	 * @param mixed $value Raw amount.
	 * @return string|null
	 */
	private function format_decimal( $value ) {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		$number = (float) $value;
		if ( $number < 0 ) {
			return null;
		}

		return number_format( $number, 4, '.', '' );
	}

	/**
	 * Same flag the recorder writes. Taxes off is none.
	 *
	 * @return string
	 */
	private function tax_basis() {
		if ( null !== $this->tax_basis ) {
			return $this->tax_basis;
		}

		$this->tax_basis = Sidrena_Cijena_History::instance()->tax_basis();

		return $this->tax_basis;
	}

	/**
	 * Stretch an identical row that touches this piece, and skip the insert.
	 *
	 * Sidrena's own row is preferred: its valid_from moves back to the imported
	 * start, or its valid_to moves forward when the import continues it.
	 *
	 * @param int         $product_id Product id.
	 * @param int         $from       Piece start.
	 * @param int         $to         Piece end, or 0.
	 * @param string      $price      Display price.
	 * @param int|null    $is_sale    Sale flag.
	 * @param string|null $regular    Regular price.
	 * @param string|null $sale       Sale price.
	 * @param bool        $dry_run    Count only.
	 * @return bool
	 */
	private function absorb_touching( $product_id, $from, $to, $price, $is_sale, $regular, $sale, $dry_run ) {
		$needle = array(
			'price_display' => $price,
			'tax_basis'     => $this->tax_basis(),
			'is_sale'       => $is_sale,
			'regular_price' => $regular,
			'sale_price'    => $sale,
		);
		$target = $this->touching_target( $product_id, $from, $to, $needle );
		if ( null === $target ) {
			return false;
		}

		$old_from = (int) $target['valid_from'];
		$old_to   = (int) $target['valid_to'];
		$new_from = ( $old_from < $from ) ? $old_from : $from;
		$new_to   = $this->later_end( $old_to, $to );
		if ( $new_from === $old_from && $new_to === $old_to ) {
			return false;
		}

		$id = isset( $target['id'] ) ? (int) $target['id'] : 0;
		if ( $id > 0 && ! $dry_run && ! $this->update_span( $id, $new_from, $new_to ) ) {
			return false;
		}

		$this->rewrite_cached_span( $product_id, $old_from, $old_to, $new_from, $new_to );
		$this->remember_absorbed( $product_id, $target, $new_from, $new_to );

		return true;
	}

	/**
	 * @param int                  $product_id Product id.
	 * @param int                  $from       Piece start.
	 * @param int                  $to         Piece end, or 0.
	 * @param array<string, mixed> $needle     Identity fields.
	 * @return array<string, mixed>|null
	 */
	private function touching_target( $product_id, $from, $to, $needle ) {
		$candidates = array();
		$seen       = array();

		if ( isset( $this->staged[ $product_id ] ) ) {
			foreach ( $this->staged[ $product_id ] as $index => $row ) {
				if ( ! $this->spans_touch( $row['valid_from'], $row['valid_to'], $from, $to ) ) {
					continue;
				}
				if ( ! Sidrena_Cijena_History::same_applied( $row, $needle ) ) {
					continue;
				}
				$row['staged_index'] = $index;
				$candidates[]        = $row;
				if ( ! empty( $row['id'] ) ) {
					$seen[ (int) $row['id'] ] = true;
				}
			}
		}

		foreach ( $this->touching_db_rows( $product_id, $from, $to ) as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id > 0 && isset( $seen[ $id ] ) ) {
				continue;
			}
			if ( ! $this->spans_touch( $row['valid_from'], $row['valid_to'], $from, $to ) ) {
				continue;
			}
			if ( ! Sidrena_Cijena_History::same_applied( $row, $needle ) ) {
				continue;
			}
			$candidates[] = $row;
		}

		$pick = null;
		foreach ( $candidates as $row ) {
			$source = isset( $row['source'] ) ? (string) $row['source'] : '';
			if ( 'live' === $source || 'seed' === $source ) {
				return $row;
			}
			if ( null === $pick ) {
				$pick = $row;
			}
		}

		return $pick;
	}

	/**
	 * @param int $product_id Product id.
	 * @param int $from       Piece start.
	 * @param int $to         Piece end, or 0.
	 * @return array<int, array<string, mixed>>
	 */
	private function touching_db_rows( $product_id, $from, $to ) {
		global $wpdb;

		$table = $this->sidrena_table();
		if ( '' === $table || $product_id < 1 ) {
			return array();
		}

		if ( $to > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
			$sql = "SELECT id, valid_from, valid_to, price_display, tax_basis, is_sale, regular_price, sale_price, source FROM {$table} WHERE product_id = %d AND ( valid_to = %d OR valid_from = %d ) ORDER BY valid_from ASC, id ASC";
			$query = $wpdb->prepare( $sql, $product_id, $from, $to );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
			$sql = "SELECT id, valid_from, valid_to, price_display, tax_basis, is_sale, regular_price, sale_price, source FROM {$table} WHERE product_id = %d AND valid_to = %d ORDER BY valid_from ASC, id ASC";
			$query = $wpdb->prepare( $sql, $product_id, $from );
		}

		$rows = $wpdb->get_results( $query, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param int $row_from Row start.
	 * @param int $row_to   Row end, or 0.
	 * @param int $from     Piece start.
	 * @param int $to       Piece end, or 0.
	 * @return bool
	 */
	private function spans_touch( $row_from, $row_to, $from, $to ) {
		$row_from = (int) $row_from;
		$row_to   = (int) $row_to;
		$from     = (int) $from;
		$to       = (int) $to;

		if ( $row_to > 0 && $row_to === $from ) {
			return true;
		}

		if ( $to > 0 && $row_from === $to ) {
			return true;
		}

		return false;
	}

	/**
	 * @param int $left  One end. 0 means open.
	 * @param int $right The other end. 0 means open.
	 * @return int
	 */
	private function later_end( $left, $right ) {
		$left  = (int) $left;
		$right = (int) $right;
		if ( 0 === $left || 0 === $right ) {
			return 0;
		}

		return $left > $right ? $left : $right;
	}

	/**
	 * @param int $id   Row id.
	 * @param int $from New valid_from.
	 * @param int $to   New valid_to.
	 * @return bool
	 */
	private function update_span( $id, $from, $to ) {
		global $wpdb;

		$table = $this->sidrena_table();
		if ( '' === $table || $id < 1 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET valid_from = %d, valid_to = %d WHERE id = %d",
				$from,
				$to,
				$id
			)
		);

		return false !== $result;
	}

	/**
	 * Keep in-memory blockers aligned with a stretched row.
	 *
	 * @param int $product_id Product id.
	 * @param int $old_from   Previous start.
	 * @param int $old_to     Previous end.
	 * @param int $new_from   New start.
	 * @param int $new_to     New end.
	 */
	private function rewrite_cached_span( $product_id, $old_from, $old_to, $new_from, $new_to ) {
		$replaced = false;
		$prefix   = (int) $product_id . '|';

		foreach ( $this->blockers as $key => $list ) {
			if ( 0 !== strpos( (string) $key, $prefix ) ) {
				continue;
			}
			foreach ( $list as $index => $pair ) {
				if ( (int) $pair[0] !== (int) $old_from || (int) $pair[1] !== (int) $old_to ) {
					continue;
				}
				$this->blockers[ $key ][ $index ] = array( (int) $new_from, (int) $new_to );
				$replaced                          = true;
			}
		}

		if ( isset( $this->extra_blockers[ $product_id ] ) ) {
			foreach ( $this->extra_blockers[ $product_id ] as $index => $pair ) {
				if ( (int) $pair[0] !== (int) $old_from || (int) $pair[1] !== (int) $old_to ) {
					continue;
				}
				$this->extra_blockers[ $product_id ][ $index ] = array( (int) $new_from, (int) $new_to );
				$replaced                                      = true;
			}
		}

		if ( ! $replaced ) {
			$this->remember_blocker( $product_id, $new_from, $new_to );
		}
	}

	/**
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $target     Row that was stretched.
	 * @param int                  $new_from   New start.
	 * @param int                  $new_to     New end.
	 */
	private function remember_absorbed( $product_id, $target, $new_from, $new_to ) {
		$id = isset( $target['id'] ) ? (int) $target['id'] : 0;
		if ( isset( $this->staged[ $product_id ] ) ) {
			foreach ( $this->staged[ $product_id ] as $index => $row ) {
				$same_id    = $id > 0 && isset( $row['id'] ) && (int) $row['id'] === $id;
				$same_index = isset( $target['staged_index'] ) && (int) $target['staged_index'] === (int) $index;
				if ( ! $same_id && ! $same_index ) {
					continue;
				}
				$this->staged[ $product_id ][ $index ]['valid_from'] = (int) $new_from;
				$this->staged[ $product_id ][ $index ]['valid_to']   = (int) $new_to;
				return;
			}
		}

		$target['valid_from']          = (int) $new_from;
		$target['valid_to']            = (int) $new_to;
		$this->staged[ $product_id ][] = $target;
	}

	/**
	 * @param int         $product_id Product id.
	 * @param int         $from       Start.
	 * @param int         $to         End or 0.
	 * @param string      $price      Display price.
	 * @param int|null    $is_sale    Sale flag.
	 * @param string|null $regular    Regular price.
	 * @param string|null $sale       Sale price.
	 * @param int         $id         Insert id, or 0 on a dry run.
	 * @param string      $source     Stored source.
	 */
	private function remember_staged( $product_id, $from, $to, $price, $is_sale, $regular, $sale, $id, $source ) {
		if ( ! isset( $this->staged[ $product_id ] ) ) {
			$this->staged[ $product_id ] = array();
		}

		$this->staged[ $product_id ][] = array(
			'id'            => (int) $id,
			'valid_from'    => (int) $from,
			'valid_to'      => (int) $to,
			'price_display' => $price,
			'tax_basis'     => $this->tax_basis(),
			'is_sale'       => $is_sale,
			'regular_price' => $regular,
			'sale_price'    => $sale,
			'source'        => $source,
		);
	}
}
