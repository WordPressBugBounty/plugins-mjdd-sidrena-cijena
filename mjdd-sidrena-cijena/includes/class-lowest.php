<?php
/**
 * 30-day lowest price (ZZP čl. 19).
 *
 * The calculator is pure: pass interval rows, the sale type, "now", and
 * settings. WordPress loading and the post-meta cache sit around it.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reference price for an active reduction.
 */
class Sidrena_Cijena_Lowest {

	const CACHE_META = '_sidrena_najnizi_30';

	const RECOMPUTE_HOOK = 'sidrena_cijena_lowest_recompute';

	const WINDOW = 2592000;

	const EPS = 0.00005;

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Results already resolved in this request.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $memo = array();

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
	 * Daily refresh of products that may be inside a reduction.
	 */
	public static function schedule() {
		if ( wp_next_scheduled( self::RECOMPUTE_HOOK ) ) {
			return;
		}

		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::RECOMPUTE_HOOK );
	}

	/**
	 * Drop the cached result after history changes. History calls delete_post_meta directly.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function invalidate( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return;
		}

		delete_post_meta( $product_id, self::CACHE_META );
		if ( null !== self::$instance ) {
			unset( self::$instance->memo[ $product_id ] );
		}
	}

	/**
	 * Wire the daily recompute. Recording stays in the history recorder.
	 */
	private function __construct() {
		add_action( self::RECOMPUTE_HOOK, array( $this, 'recompute_open_episodes' ), 10, 1 );
		self::schedule();
	}

	/**
	 * Cached result for display. Recomputes when the cache is missing or a day old.
	 *
	 * @param WC_Product|int $product Product or variation. Variable parents are not computed.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	public function get( $product ) {
		$product = $this->resolve_product( $product );
		if ( ! $product ) {
			return self::pack( null, 'no_history', 0, '', '' );
		}

		if ( $this->is_skipped_type( $product ) ) {
			return self::pack( null, 'no_sale', 0, '', '' );
		}

		$product_id = $product->get_id();
		if ( isset( $this->memo[ $product_id ] ) ) {
			return $this->memo[ $product_id ];
		}

		$cached = get_post_meta( $product_id, self::CACHE_META, true );
		if ( $this->cache_fresh( $cached, $product_id ) ) {
			$result                    = self::public_result( $cached );
			$this->memo[ $product_id ] = $result;
			return $result;
		}

		return $this->calculate( $product_id, time() );
	}

	/**
	 * Load history and meta, compute, and store the cache.
	 *
	 * @param int      $product_id Product or variation ID.
	 * @param int|null $now        Unix UTC. Null means now.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	public function calculate( $product_id, $now = null ) {
		$product_id = absint( $product_id );
		$now        = null === $now ? time() : (int) $now;

		$product = $this->resolve_product( $product_id );
		if ( ! $product ) {
			return self::pack( null, 'no_history', 0, '', '' );
		}

		if ( $this->is_skipped_type( $product ) ) {
			return self::pack( null, 'no_sale', 0, '', '' );
		}

		$settings = Sidrena_Cijena_Lowest_Settings::instance();
		$oblik    = (string) get_post_meta( $product_id, '_sidrena_oblik_prodaje', true );
		$use_by   = (string) get_post_meta( $product_id, '_sidrena_rok_uporabe', true );
		$att      = get_post_meta( $product_id, '_sidrena_najnizi_potvrda', true );
		$rows     = Sidrena_Cijena_History::instance()->rows_in_window( $product_id, 0, $now + 1 );

		$result = self::compute(
			$rows,
			$oblik,
			$now,
			array(
				'unmarked_drops' => $settings->get( 'unmarked_drops' ),
			),
			array(
				'use_by'      => $use_by,
				'attestation' => is_array( $att ) ? $att : array(),
				'first_seen'  => Sidrena_Cijena_History::instance()->first_seen( $product_id ),
			)
		);

		$stored = $result;
		$stored['computed_at'] = $now;
		$stored['oblik']       = $oblik;
		$stored['unmarked']    = (string) $settings->get( 'unmarked_drops' );
		$stored['att_sig']     = self::att_sig( $att );
		update_post_meta( $product_id, self::CACHE_META, $stored );

		$this->memo[ $product_id ] = $result;

		return $result;
	}

	/**
	 * Pure episode calculation. No WordPress calls.
	 *
	 * Rows are price intervals (valid_from, valid_to 0 = open, price_display, is_sale, tax_basis).
	 * The reference is never the regular price. A gap or a short first offer yields no value.
	 *
	 * @param array<int, array<string, mixed>> $rows     Intervals.
	 * @param string                            $oblik    akcija|rasprodaja|sezonsko|greska|kvarljivo.
	 * @param int                               $now      Unix UTC.
	 * @param array<string, mixed>              $settings unmarked_drops yes/no or bool. Default on.
	 * @param array<string, mixed>              $context  use_by, attestation, first_seen.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	public static function compute( $rows, $oblik, $now, $settings = array(), $context = array() ) {
		$now      = (int) $now;
		$rows     = self::normalize_rows( $rows );
		$oblik    = self::normalize_oblik( $oblik );
		$use_by   = ( isset( $context['use_by'] ) ) ? (string) $context['use_by'] : '';
		$unmarked = self::unmarked_enabled( $settings );
		$fixed    = in_array( $oblik, array( 'rasprodaja', 'sezonsko' ), true );

		if ( array() === $rows ) {
			return self::pack( null, 'no_history', 0, '', $use_by );
		}

		$index = self::current_index( $rows, $now );
		if ( null === $index ) {
			return self::pack( null, 'no_sale', 0, '', $use_by );
		}

		$current       = $rows[ $index ];
		$current_price = self::price_of( $current );
		if ( null === $current_price ) {
			return self::pack( null, 'no_history', 0, '', $use_by );
		}

		$chain = self::chain_ending_at( $rows, $index );
		$steps = self::reduction_steps( $chain );
		$start = self::episode_start( $steps, $chain, $current, $fixed );
		if ( $start < 1 ) {
			return self::pack( null, 'no_sale', 0, '', $use_by );
		}

		if ( ! self::is_sale_row( $current ) ) {
			if ( ! $unmarked || $now >= $start + self::WINDOW ) {
				return self::pack( null, 'no_sale', 0, '', $use_by );
			}
		}

		if ( 'kvarljivo' === $oblik ) {
			return self::perishable_result( $rows, $chain, $start, $current, $current_price, $use_by, $context );
		}

		$win = $start - self::WINDOW;
		if ( ! self::window_covered( $rows, $win, $start ) ) {
			$status = self::uncovered_status( $rows, $win, $context );
			return self::maybe_attest( $status, $start, $current_price, $context, $use_by );
		}

		if ( self::mixed_basis( $rows, $win, $start, $current ) ) {
			return self::maybe_attest( 'basis_changed', $start, $current_price, $context, $use_by );
		}

		$min = self::min_in_window( $rows, $win, $start );
		if ( null === $min || ! self::is_lower( $current_price, $min ) ) {
			return self::pack( null, 'no_sale', 0, '', $use_by );
		}

		return self::pack( $min, 'ok', $start, 'min_30', $use_by );
	}

	/**
	 * Recompute products on sale, and recent price changes that may be an unmarked drop.
	 *
	 * @param int $after_id Resume after this product ID. The daily event passes 0.
	 */
	public function recompute_open_episodes( $after_id = 0 ) {
		if ( ! class_exists( 'Sidrena_Cijena_History', false ) ) {
			return;
		}

		if ( Sidrena_Cijena_History::DB_VERSION !== (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' ) ) {
			return;
		}

		$after_id = absint( $after_id );
		$now      = time();
		$since    = $now - self::WINDOW - 2 * 86400;
		$ids      = $this->candidate_ids( $after_id, 200, $since );
		if ( null === $ids || array() === $ids ) {
			return;
		}

		$last = $after_id;
		foreach ( $ids as $product_id ) {
			$this->calculate( (int) $product_id, $now );
			$last = (int) $product_id;
		}

		if ( count( $ids ) >= 200 ) {
			wp_schedule_single_event( time() + 15, self::RECOMPUTE_HOOK, array( $last ) );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $rows    All intervals.
	 * @param array<int, array<string, mixed>> $chain   Contiguous run ending now.
	 * @param int                               $start  Episode start S.
	 * @param array<string, mixed>              $current Current interval.
	 * @param float                             $current_price Current display price.
	 * @param string                            $use_by Use-by date.
	 * @param array<string, mixed>              $context Extra inputs.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	private static function perishable_result( $rows, $chain, $start, $current, $current_price, $use_by, $context ) {
		$prior = null;
		foreach ( $chain as $i => $row ) {
			if ( (int) $row['valid_from'] !== $start ) {
				continue;
			}
			$prior = $i > 0 ? $chain[ $i - 1 ] : null;
			break;
		}

		if ( null === $prior ) {
			$seen   = self::first_seen_of( $rows, $context );
			$status = ( $seen > 0 && $seen <= $start - self::WINDOW ) ? 'partial_history' : 'first_offer_recent';
			if ( $seen < 1 ) {
				$status = 'no_history';
			}
			return self::maybe_attest( $status, $start, $current_price, $context, $use_by );
		}

		$prior_price = self::price_of( $prior );
		if ( null === $prior_price || ! self::is_lower( $current_price, $prior_price ) ) {
			return self::pack( null, 'no_sale', 0, '', $use_by );
		}

		if ( self::basis_diff( $prior, $current ) ) {
			return self::maybe_attest( 'basis_changed', $start, $current_price, $context, $use_by );
		}

		return self::pack( $prior_price, 'perishable', $start, 'prior', $use_by );
	}

	/**
	 * @param string               $status        Status history alone would return.
	 * @param int                  $start         Episode start.
	 * @param float                $current_price Current display price.
	 * @param array<string, mixed> $context       May contain attestation.
	 * @param string               $use_by        Use-by date.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	private static function maybe_attest( $status, $start, $current_price, $context, $use_by ) {
		$price = self::attestation_price( $context, $start, $current_price );
		if ( null === $price ) {
			return self::pack( null, $status, $start, '', $use_by );
		}

		return self::pack( $price, 'attested', $start, 'attested', $use_by );
	}

	/**
	 * @param array<string, mixed> $context       Attestation payload.
	 * @param int                  $start         Episode start S.
	 * @param float                $current_price Current display price.
	 * @return float|null
	 */
	private static function attestation_price( $context, $start, $current_price ) {
		if ( empty( $context['attestation'] ) || ! is_array( $context['attestation'] ) ) {
			return null;
		}

		$att  = $context['attestation'];
		$date = 0;
		if ( isset( $att['date'] ) && is_numeric( $att['date'] ) ) {
			$date = (int) $att['date'];
		} elseif ( isset( $att['start'] ) && is_numeric( $att['start'] ) ) {
			$date = (int) $att['start'];
		}

		if ( $date !== (int) $start || ! isset( $att['price'] ) || ! is_numeric( $att['price'] ) ) {
			return null;
		}

		$price = (float) $att['price'];
		if ( ! self::is_lower( $current_price, $price ) ) {
			return null;
		}

		return $price;
	}

	/**
	 * @param array<int, mixed> $rows Raw rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['valid_from'] ) || ! is_numeric( $row['valid_from'] ) ) {
				continue;
			}

			$from = (int) $row['valid_from'];
			$to   = isset( $row['valid_to'] ) && is_numeric( $row['valid_to'] ) ? (int) $row['valid_to'] : 0;
			if ( $from < 1 || ( $to > 0 && $to <= $from ) ) {
				continue;
			}

			if ( null === self::price_of( $row ) ) {
				continue;
			}

			$row['valid_from'] = $from;
			$row['valid_to']   = $to;
			$clean[]           = $row;
		}

		usort( $clean, array( __CLASS__, 'compare_rows' ) );

		return $clean;
	}

	/**
	 * @param array<string, mixed> $a Row.
	 * @param array<string, mixed> $b Row.
	 * @return int
	 */
	private static function compare_rows( $a, $b ) {
		$from = (int) $a['valid_from'] - (int) $b['valid_from'];
		if ( 0 !== $from ) {
			return $from < 0 ? -1 : 1;
		}

		$ida = isset( $a['id'] ) ? (int) $a['id'] : 0;
		$idb = isset( $b['id'] ) ? (int) $b['id'] : 0;
		if ( $ida === $idb ) {
			return 0;
		}

		return $ida < $idb ? -1 : 1;
	}

	/**
	 * @param string $oblik Requested sale type.
	 * @return string
	 */
	private static function normalize_oblik( $oblik ) {
		$oblik   = strtolower( trim( (string) $oblik ) );
		$allowed = array( 'akcija', 'rasprodaja', 'sezonsko', 'greska', 'kvarljivo' );
		if ( ! in_array( $oblik, $allowed, true ) ) {
			return 'akcija';
		}

		return $oblik;
	}

	/**
	 * @param array<string, mixed> $settings Settings array.
	 * @return bool
	 */
	private static function unmarked_enabled( $settings ) {
		if ( ! is_array( $settings ) || ! array_key_exists( 'unmarked_drops', $settings ) ) {
			return true;
		}

		$value = $settings['unmarked_drops'];

		return true === $value || 1 === $value || '1' === $value || 'yes' === $value;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Sorted rows.
	 * @param int                               $now  Unix UTC.
	 * @return int|null
	 */
	private static function current_index( $rows, $now ) {
		$found = null;
		foreach ( $rows as $i => $row ) {
			$from = (int) $row['valid_from'];
			$to   = (int) $row['valid_to'];
			if ( $from <= $now && ( 0 === $to || $to > $now ) ) {
				$found = (int) $i;
			}
		}

		return $found;
	}

	/**
	 * Contiguous intervals ending at the current row. A gap stops the walk.
	 *
	 * @param array<int, array<string, mixed>> $rows  Sorted rows.
	 * @param int                               $index Current index.
	 * @return array<int, array<string, mixed>>
	 */
	private static function chain_ending_at( $rows, $index ) {
		$chain = array( $rows[ $index ] );
		for ( $i = $index; $i > 0; $i-- ) {
			$prev_to = (int) $rows[ $i - 1 ]['valid_to'];
			if ( $prev_to > 0 && $prev_to < (int) $rows[ $i ]['valid_from'] ) {
				break;
			}
			array_unshift( $chain, $rows[ $i - 1 ] );
		}

		return $chain;
	}

	/**
	 * Starts of each lower step, most recent first.
	 *
	 * Equal prices stay on the same step (a tax split is not a new reduction).
	 * A price increase ends the run.
	 *
	 * @param array<int, array<string, mixed>> $chain Contiguous intervals, oldest first.
	 * @return array<int, int>
	 */
	private static function reduction_steps( $chain ) {
		$last = count( $chain ) - 1;
		if ( $last < 1 ) {
			return array();
		}

		$steps       = array();
		$i           = $last;
		$level_start = (int) $chain[ $i ]['valid_from'];

		while ( $i > 0 ) {
			$cur  = self::price_of( $chain[ $i ] );
			$prev = self::price_of( $chain[ $i - 1 ] );
			if ( null === $cur || null === $prev ) {
				break;
			}

			if ( self::price_eq( $cur, $prev ) ) {
				$level_start = (int) $chain[ $i - 1 ]['valid_from'];
				$i--;
				continue;
			}

			if ( self::is_lower( $cur, $prev ) ) {
				$steps[]     = $level_start;
				$i--;
				$level_start = (int) $chain[ $i ]['valid_from'];
				continue;
			}

			break;
		}

		return $steps;
	}

	/**
	 * Akcija and greska use the latest step. Rasprodaja and sezonsko keep the first.
	 * A sale with no earlier interval still has a start, so coverage can explain itself.
	 *
	 * @param array<int, int>                   $steps   Step starts, most recent first.
	 * @param array<int, array<string, mixed>>  $chain   Contiguous intervals.
	 * @param array<string, mixed>              $current Current interval.
	 * @param bool                              $fixed   First step stays the reference point.
	 * @return int
	 */
	private static function episode_start( $steps, $chain, $current, $fixed ) {
		if ( array() !== $steps ) {
			if ( $fixed ) {
				return (int) $steps[ count( $steps ) - 1 ];
			}

			return (int) $steps[0];
		}

		if ( count( $chain ) > 1 || ! self::is_sale_row( $current ) ) {
			return 0;
		}

		return (int) $current['valid_from'];
	}

	/**
	 * Every moment of [win_start, end) has a price.
	 *
	 * @param array<int, array<string, mixed>> $rows      Sorted rows.
	 * @param int                               $win_start Window start.
	 * @param int                               $end       Window end, exclusive.
	 * @return bool
	 */
	private static function window_covered( $rows, $win_start, $end ) {
		$covered = $win_start;
		$saw     = false;

		foreach ( $rows as $row ) {
			if ( ! self::overlaps( $row, $win_start, $end ) ) {
				continue;
			}

			$from = (int) $row['valid_from'];
			if ( $from > $covered ) {
				return false;
			}

			$to = (int) $row['valid_to'];
			if ( 0 === $to || $to > $end ) {
				$to = $end;
			}
			if ( $to > $covered ) {
				$covered = $to;
			}
			$saw = true;
		}

		return $saw && $covered >= $end;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows      Sorted rows.
	 * @param int                               $win_start Window start.
	 * @param array<string, mixed>              $context   May override first_seen.
	 * @return string
	 */
	private static function uncovered_status( $rows, $win_start, $context ) {
		$seen = self::first_seen_of( $rows, $context );
		if ( $seen < 1 ) {
			return 'no_history';
		}

		if ( $seen > $win_start ) {
			return 'first_offer_recent';
		}

		return 'partial_history';
	}

	/**
	 * @param array<int, array<string, mixed>> $rows    Sorted rows.
	 * @param array<string, mixed>              $context Optional first_seen.
	 * @return int
	 */
	private static function first_seen_of( $rows, $context ) {
		if ( isset( $context['first_seen'] ) && is_numeric( $context['first_seen'] ) && (int) $context['first_seen'] > 0 ) {
			return (int) $context['first_seen'];
		}

		$min = 0;
		foreach ( $rows as $row ) {
			$from = (int) $row['valid_from'];
			if ( $from > 0 && ( 0 === $min || $from < $min ) ) {
				$min = $from;
			}
		}

		return $min;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows    Sorted rows.
	 * @param int                               $from   Window start.
	 * @param int                               $to     Window end, exclusive.
	 * @param array<string, mixed>              $current Current interval.
	 * @return bool
	 */
	private static function mixed_basis( $rows, $from, $to, $current ) {
		$seen = array();
		self::collect_basis( $seen, $current );

		foreach ( $rows as $row ) {
			if ( ! self::overlaps( $row, $from, $to ) ) {
				continue;
			}
			self::collect_basis( $seen, $row );
		}

		return count( $seen ) > 1;
	}

	/**
	 * @param array<string, bool>  $seen Bases found.
	 * @param array<string, mixed> $row  Interval.
	 */
	private static function collect_basis( &$seen, $row ) {
		$basis = isset( $row['tax_basis'] ) ? (string) $row['tax_basis'] : '';
		if ( '' === $basis ) {
			return;
		}

		$seen[ self::basis_group( $basis ) ] = true;
	}

	/**
	 * none and incl are both the consumer price. Only excl is a different basis.
	 *
	 * @param string $basis Stored flag.
	 * @return string
	 */
	private static function basis_group( $basis ) {
		if ( 'none' === $basis || 'incl' === $basis ) {
			return 'consumer';
		}

		return $basis;
	}

	/**
	 * @param array<string, mixed> $a Interval.
	 * @param array<string, mixed> $b Interval.
	 * @return bool
	 */
	private static function basis_diff( $a, $b ) {
		$left  = isset( $a['tax_basis'] ) ? (string) $a['tax_basis'] : '';
		$right = isset( $b['tax_basis'] ) ? (string) $b['tax_basis'] : '';
		if ( '' === $left || '' === $right ) {
			return false;
		}

		return self::basis_group( $left ) !== self::basis_group( $right );
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Sorted rows.
	 * @param int                               $from Window start.
	 * @param int                               $to   Window end, exclusive.
	 * @return float|null
	 */
	private static function min_in_window( $rows, $from, $to ) {
		$min = null;
		foreach ( $rows as $row ) {
			if ( ! self::overlaps( $row, $from, $to ) ) {
				continue;
			}

			$price = self::price_of( $row );
			if ( null === $price ) {
				continue;
			}

			if ( null === $min || $price < $min ) {
				$min = $price;
			}
		}

		return $min;
	}

	/**
	 * @param array<string, mixed> $row  Interval.
	 * @param int                  $from Window start.
	 * @param int                  $to   Window end, exclusive.
	 * @return bool
	 */
	private static function overlaps( $row, $from, $to ) {
		$start = (int) $row['valid_from'];
		$end   = (int) $row['valid_to'];
		if ( 0 === $end ) {
			$end = PHP_INT_MAX;
		}

		return $start < $to && $end > $from;
	}

	/**
	 * @param array<string, mixed> $row Interval.
	 * @return float|null
	 */
	private static function price_of( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['price_display'] ) || ! is_numeric( $row['price_display'] ) ) {
			return null;
		}

		return (float) $row['price_display'];
	}

	/**
	 * @param array<string, mixed> $row Interval.
	 * @return bool
	 */
	private static function is_sale_row( $row ) {
		if ( ! isset( $row['is_sale'] ) || null === $row['is_sale'] || '' === $row['is_sale'] ) {
			return false;
		}

		return 1 === (int) $row['is_sale'];
	}

	/**
	 * @param float $price    Candidate.
	 * @param float $higher   Price it must be under.
	 * @return bool
	 */
	private static function is_lower( $price, $higher ) {
		return ( $higher - $price ) > self::EPS;
	}

	/**
	 * @param float $a Price.
	 * @param float $b Price.
	 * @return bool
	 */
	private static function price_eq( $a, $b ) {
		return abs( $a - $b ) < self::EPS;
	}

	/**
	 * @param float|null $value Value.
	 * @param string     $status Status.
	 * @param int        $start Episode start.
	 * @param string     $type Reference type.
	 * @param string     $use_by Use-by date.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	private static function pack( $value, $status, $start, $type, $use_by ) {
		return array(
			'value'          => null === $value ? null : (float) $value,
			'status'         => (string) $status,
			'start'          => (int) $start,
			'reference_type' => (string) $type,
			'use_by'         => (string) $use_by,
		);
	}

	/**
	 * @param array<string, mixed> $cached Stored meta.
	 * @return array{value:?float,status:string,start:int,reference_type:string,use_by:string}
	 */
	private static function public_result( $cached ) {
		$value = null;
		if ( isset( $cached['value'] ) && is_numeric( $cached['value'] ) ) {
			$value = (float) $cached['value'];
		}

		return self::pack(
			$value,
			isset( $cached['status'] ) ? (string) $cached['status'] : 'no_history',
			isset( $cached['start'] ) ? (int) $cached['start'] : 0,
			isset( $cached['reference_type'] ) ? (string) $cached['reference_type'] : '',
			isset( $cached['use_by'] ) ? (string) $cached['use_by'] : ''
		);
	}

	/**
	 * @param mixed $att Attestation meta.
	 * @return string
	 */
	private static function att_sig( $att ) {
		if ( ! is_array( $att ) ) {
			return '';
		}

		$price = isset( $att['price'] ) ? (string) $att['price'] : '';
		$date  = isset( $att['date'] ) ? (string) $att['date'] : '';
		if ( '' === $date && isset( $att['start'] ) ) {
			$date = (string) $att['start'];
		}
		$note = isset( $att['note'] ) ? (string) $att['note'] : '';

		return md5( $price . '|' . $date . '|' . $note );
	}

	/**
	 * @param array<string, mixed> $cached     Stored meta.
	 * @param int                  $product_id Product ID.
	 * @return bool
	 */
	private function cache_fresh( $cached, $product_id ) {
		if ( ! is_array( $cached ) || empty( $cached['status'] ) || empty( $cached['computed_at'] ) ) {
			return false;
		}

		if ( (int) $cached['computed_at'] < time() - 86400 ) {
			return false;
		}

		$oblik    = (string) get_post_meta( $product_id, '_sidrena_oblik_prodaje', true );
		$use_by   = (string) get_post_meta( $product_id, '_sidrena_rok_uporabe', true );
		$att      = get_post_meta( $product_id, '_sidrena_najnizi_potvrda', true );
		$unmarked = (string) Sidrena_Cijena_Lowest_Settings::instance()->get( 'unmarked_drops' );

		if ( (string) ( isset( $cached['oblik'] ) ? $cached['oblik'] : '' ) !== $oblik ) {
			return false;
		}

		if ( (string) ( isset( $cached['use_by'] ) ? $cached['use_by'] : '' ) !== $use_by ) {
			return false;
		}

		if ( (string) ( isset( $cached['unmarked'] ) ? $cached['unmarked'] : '' ) !== $unmarked ) {
			return false;
		}

		return (string) ( isset( $cached['att_sig'] ) ? $cached['att_sig'] : '' ) === self::att_sig( $att );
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
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private function is_skipped_type( $product ) {
		return $product->is_type( 'variable' )
			|| $product->is_type( 'variable-subscription' )
			|| $product->is_type( 'grouped' );
	}

	/**
	 * Open sale rows, plus price changes new enough to still be an unmarked episode.
	 *
	 * @param int $after_id Last ID.
	 * @param int $limit    Batch size.
	 * @param int $since    valid_from lower bound for unmarked rows.
	 * @return array<int, int>|null
	 */
	private function candidate_ids( $after_id, $limit, $since ) {
		global $wpdb;

		$table = Sidrena_Cijena_History::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT product_id FROM {$table} WHERE valid_to = 0 AND product_id > %d AND ( is_sale = 1 OR valid_from >= %d ) ORDER BY product_id ASC LIMIT %d",
				absint( $after_id ),
				(int) $since,
				max( 1, absint( $limit ) )
			)
		);

		if ( ! is_array( $ids ) || '' !== $wpdb->last_error ) {
			return null;
		}

		return array_map( 'absint', $ids );
	}
}
