<?php
/**
 * WP-CLI: fill empty bazna cijena from regular price.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * `wp sidrena-cijena` commands.
 */
class Sidrena_Cijena_CLI {

	/**
	 * Fill empty bazna cijena fields from the current regular price.
	 *
	 * Existing sidrena values are never overwritten. Variable/grouped parents
	 * are skipped; their variations are filled.
	 *
	 * Default path is a SQL bulk copy (seconds, not hours). The admin button
	 * walks the catalog in short AJAX steps and resumes if a request is killed.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count rows that would be filled, without writing.
	 *
	 * [--today]
	 * : Also write today's date as the per-product reference date when that field is empty.
	 *   Use for products first put on sale after 10.09.2026.
	 *
	 * [--safe]
	 * : Use WooCommerce product objects instead of SQL (same as the admin button, slower).
	 *
	 * [--batch-size=<n>]
	 * : Products per page for --safe. Default 250.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena-cijena status
	 *     wp sidrena-cijena fill --dry-run
	 *     wp sidrena-cijena fill
	 *     wp sidrena-cijena fill --today
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function fill( $args, $assoc_args ) {
		unset( $args );

		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}

		$dry_run    = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$safe       = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'safe', false );
		$today      = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'today', false );
		$batch_size = absint( WP_CLI\Utils\get_flag_value( $assoc_args, 'batch-size', 250 ) );
		if ( $batch_size < 1 ) {
			$batch_size = 250;
		}

		$stamp_date = $today ? Sidrena_Cijena_Product_Meta::today_date() : '';
		if ( $today ) {
			WP_CLI::log( sprintf( 'Reference date for newly filled rows: %s', $stamp_date ) );
		}

		$stats = Sidrena_Cijena_Activator::catalog_stats();
		WP_CLI::log(
			sprintf(
				'Catalog: eligible=%d filled=%d missing=%d',
				$stats['eligible'],
				$stats['filled'],
				$stats['missing']
			)
		);

		if ( 0 === (int) $stats['missing'] ) {
			WP_CLI::success( 'Nothing to fill. Every eligible product already has a bazna cijena.' );
			return;
		}

		$result = Sidrena_Cijena_Activator::fill_catalog(
			array(
				'dry_run'    => $dry_run,
				'fast'       => ! $safe,
				'batch_size' => $batch_size,
				'stamp_date' => $stamp_date,
				'on_page'    => static function ( $batch ) {
					WP_CLI::log(
						sprintf(
							'page %d processed=%d written=%d',
							(int) $batch['page'],
							(int) $batch['processed'],
							(int) $batch['written']
						)
					);
				},
			)
		);

		if ( $dry_run ) {
			$would = $safe ? (int) $result['written'] : (int) $stats['missing'];
			WP_CLI::success(
				sprintf(
					'Dry-run: would fill %d empty sidrena field(s). Re-run without --dry-run to write.',
					$would
				)
			);
			return;
		}

		$after = Sidrena_Cijena_Activator::catalog_stats();
		WP_CLI::success(
			sprintf(
				'Filled %d sidrena field(s) (inserted=%d updated=%d). Remaining empty: %d.',
				(int) $result['written'],
				(int) $result['inserted'],
				(int) $result['updated'],
				(int) $after['missing']
			)
		);
	}

	/**
	 * Show how many products/variations already have a bazna cijena.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena-cijena status
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function status( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}

		$stats = Sidrena_Cijena_Activator::catalog_stats();
		WP_CLI::log(
			sprintf(
				'eligible=%d (products/variations with a regular price)',
				$stats['eligible']
			)
		);
		WP_CLI::log( sprintf( 'filled=%d', $stats['filled'] ) );
		WP_CLI::log( sprintf( 'missing=%d', $stats['missing'] ) );
		WP_CLI::success(
			sprintf(
				'%d of %d eligible items have a bazna cijena.',
				$stats['filled'],
				$stats['eligible']
			)
		);
	}
}

/**
 * `wp sidrena history` — import, export, and coverage.
 *
 * ## EXAMPLES
 *
 *     wp sidrena history status
 *     wp sidrena history import --from=borko --dry-run
 *     wp sidrena history import --from=igor
 *     wp sidrena history import --from=ecijene
 *     wp sidrena history export
 *     wp sidrena history export --file=history.csv --product=123
 */
class Sidrena_Cijena_History_CLI {

	/**
	 * Copy price history from Borko, Igor, or eCijene.
	 *
	 * Already imported rows are skipped. Sidrena's own live and seed intervals
	 * keep the time they cover. Nothing here deactivates the other plugin.
	 *
	 * ## OPTIONS
	 *
	 * --from=<source>
	 * : borko, igor, or ecijene.
	 *
	 * [--dry-run]
	 * : Count rows without writing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena history import --from=borko --dry-run
	 *     wp sidrena history import --from=igor
	 *     wp sidrena history import --from=ecijene
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function import( $args, $assoc_args ) {
		unset( $args );

		if ( ! class_exists( 'Sidrena_Cijena_History_Import', false ) ) {
			WP_CLI::error( 'History import is not loaded.' );
		}

		$from = isset( $assoc_args['from'] ) ? strtolower( (string) $assoc_args['from'] ) : '';
		if ( 'igor1' === $from ) {
			$from = 'igor';
		}
		if ( ! in_array( $from, array( 'borko', 'igor', 'ecijene' ), true ) ) {
			WP_CLI::error( 'Pass --from=borko, --from=igor, or --from=ecijene.' );
		}

		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$import  = Sidrena_Cijena_History_Import::instance();
		$found   = $import->detect();
		if ( empty( $found[ $from ]['available'] ) ) {
			$other = ( 'borko' === $from ) ? 'igor' : 'borko';
			if ( 'ecijene' !== $from && ! empty( $found[ $other ]['available'] ) ) {
				WP_CLI::error( sprintf( 'That table shape is not %s. Use --from=%s.', $from, $other ) );
			}
			WP_CLI::error( sprintf( 'No %s history table to import.', $from ) );
		}

		$offset = 0;
		$batch  = 200;
		$totals = array(
			'read'     => 0,
			'inserted' => 0,
			'skipped'  => 0,
			'reasons'  => array(),
		);
		$guard = 0;

		do {
			$guard++;
			if ( $guard > 100000 ) {
				WP_CLI::error( 'Import stopped: too many batches.' );
			}

			$before = $offset;
			$result = $import->import( $from, $dry_run, $batch, $offset );
			$totals['read']     += (int) $result['read'];
			$totals['inserted'] += (int) $result['inserted'];
			$totals['skipped']  += (int) $result['skipped'];
			if ( ! empty( $result['reasons'] ) && is_array( $result['reasons'] ) ) {
				foreach ( $result['reasons'] as $reason => $count ) {
					if ( ! isset( $totals['reasons'][ $reason ] ) ) {
						$totals['reasons'][ $reason ] = 0;
					}
					$totals['reasons'][ $reason ] += (int) $count;
				}
			}

			WP_CLI::log(
				sprintf(
					'offset %d read=%d inserted=%d skipped=%d',
					$before,
					(int) $result['read'],
					(int) $result['inserted'],
					(int) $result['skipped']
				)
			);

			if ( ! empty( $result['done'] ) ) {
				break;
			}

			$offset = (int) $result['next_offset'];
			if ( $offset <= $before ) {
				WP_CLI::error( 'Import stopped: offset did not advance.' );
			}
		} while ( true );

		WP_CLI::log(
			sprintf(
				'read=%d inserted=%d skipped=%d',
				$totals['read'],
				$totals['inserted'],
				$totals['skipped']
			)
		);
		foreach ( $totals['reasons'] as $reason => $count ) {
			WP_CLI::log( sprintf( 'reason %s=%d', $reason, (int) $count ) );
		}

		if ( ! empty( $totals['reasons']['db_error'] ) ) {
			WP_CLI::warning( 'Some rows were not written because the database rejected them.' );
		}

		if ( $dry_run ) {
			WP_CLI::success( 'Dry-run only. Nothing was written.' );
			return;
		}

		WP_CLI::success( 'Import finished.' );
	}

	/**
	 * Rows, products, and 30-day coverage in Sidrena price history.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena history status
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function status( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		if ( ! class_exists( 'Sidrena_Cijena_History_Import', false ) ) {
			WP_CLI::error( 'History import is not loaded.' );
		}

		$stats = Sidrena_Cijena_History_Import::instance()->stats();
		WP_CLI::log( sprintf( 'rows=%d', (int) $stats['rows'] ) );
		WP_CLI::log( sprintf( 'products=%d', (int) $stats['products'] ) );
		WP_CLI::log( sprintf( 'open=%d', (int) $stats['open'] ) );
		WP_CLI::log( sprintf( 'coverage_30d=%d', (int) $stats['coverage_30d'] ) );

		if ( ! empty( $stats['sources'] ) && is_array( $stats['sources'] ) ) {
			foreach ( $stats['sources'] as $source => $info ) {
				WP_CLI::log(
					sprintf(
						'source %s rows=%d products=%d',
						$source,
						isset( $info['rows'] ) ? (int) $info['rows'] : 0,
						isset( $info['products'] ) ? (int) $info['products'] : 0
					)
				);
			}
		}

		WP_CLI::success(
			sprintf(
				'%d of %d products have history reaching back at least 30 days.',
				(int) $stats['coverage_30d'],
				(int) $stats['products']
			)
		);
	}

	/**
	 * Write price history rows as CSV.
	 *
	 * Columns are id, product_id, valid_from, valid_to, price, price_display,
	 * tax_basis, is_sale, regular_price, sale_price, source, and source_ref.
	 * valid_from and valid_to are ISO-8601 datetimes in the site timezone.
	 * valid_to is empty while the interval is still open. With no --file the
	 * CSV is written to stdout.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write the CSV to this path instead of stdout. Overwrites an existing file.
	 *
	 * [--product=<id>]
	 * : Limit rows to one product or variation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena history export
	 *     wp sidrena history export --file=history.csv
	 *     wp sidrena history export --product=123 --file=history.csv
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function export( $args, $assoc_args ) {
		unset( $args );

		if ( ! class_exists( 'Sidrena_Cijena_History', false ) ) {
			WP_CLI::error( 'Price history is not loaded.' );
		}

		if ( Sidrena_Cijena_History::DB_VERSION !== (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' ) ) {
			WP_CLI::error( 'Price history table is not installed.' );
		}

		$file       = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';
		$product_id = 0;
		if ( isset( $assoc_args['product'] ) ) {
			$product_id = absint( $assoc_args['product'] );
			if ( $product_id < 1 ) {
				WP_CLI::error( 'Pass a product or variation ID with --product=<id>.' );
			}
		}

		$stdout = ( '' === $file );
		if ( ! $stdout && ( '' === trim( $file ) || is_dir( $file ) ) ) {
			WP_CLI::error( 'Pass a file path with --file=<path>.' );
		}

		$handle = $stdout ? fopen( 'php://stdout', 'wb' ) : fopen( $file, 'wb' );
		if ( false === $handle ) {
			WP_CLI::error( 'Could not open the export destination for writing.' );
		}

		if ( false === fputcsv( $handle, $this->history_csv_header(), ',', '"', '\\' ) ) {
			if ( ! $stdout ) {
				fclose( $handle );
			}
			WP_CLI::error( 'Could not write the CSV header.' );
		}

		$after = 0;
		$count = 0;
		$guard = 0;
		$batch = 200;

		do {
			$guard++;
			if ( $guard > 100000 ) {
				if ( ! $stdout ) {
					fclose( $handle );
				}
				WP_CLI::error( 'Export stopped: too many batches.' );
			}

			$rows = $this->history_rows_after( $after, $product_id, $batch );
			if ( null === $rows ) {
				if ( ! $stdout ) {
					fclose( $handle );
				}
				WP_CLI::error( 'History export query failed.' );
			}

			if ( array() === $rows ) {
				break;
			}

			$last = $after;
			foreach ( $rows as $row ) {
				$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
				if ( false === fputcsv( $handle, $this->history_csv_row( $row ), ',', '"', '\\' ) ) {
					if ( ! $stdout ) {
						fclose( $handle );
					}
					WP_CLI::error( 'Could not write a CSV row.' );
				}
				$count++;
				if ( $id > $last ) {
					$last = $id;
				}
			}

			if ( $last <= $after ) {
				if ( ! $stdout ) {
					fclose( $handle );
				}
				WP_CLI::error( 'Export stopped: row id did not advance.' );
			}

			$after = $last;
		} while ( count( $rows ) >= $batch );

		if ( ! $stdout ) {
			fclose( $handle );
			WP_CLI::success( sprintf( 'Wrote %d history row(s) to %s.', $count, $file ) );
		}
	}

	/**
	 * CSV column order.
	 *
	 * @return array<int, string>
	 */
	private function history_csv_header() {
		return array(
			'id',
			'product_id',
			'valid_from',
			'valid_to',
			'price',
			'price_display',
			'tax_basis',
			'is_sale',
			'regular_price',
			'sale_price',
			'source',
			'source_ref',
		);
	}

	/**
	 * One history interval as CSV fields. Open rows leave valid_to empty.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return array<int, string>
	 */
	private function history_csv_row( $row ) {
		$is_sale = '';
		if ( isset( $row['is_sale'] ) && null !== $row['is_sale'] && '' !== $row['is_sale'] ) {
			$is_sale = (string) (int) $row['is_sale'];
		}

		return array(
			isset( $row['id'] ) ? (string) (int) $row['id'] : '',
			isset( $row['product_id'] ) ? (string) (int) $row['product_id'] : '',
			$this->iso_site_time( isset( $row['valid_from'] ) ? $row['valid_from'] : 0 ),
			$this->iso_site_time( isset( $row['valid_to'] ) ? $row['valid_to'] : 0 ),
			$this->csv_text( isset( $row['price'] ) ? $row['price'] : '' ),
			$this->csv_text( isset( $row['price_display'] ) ? $row['price_display'] : '' ),
			$this->csv_text( isset( $row['tax_basis'] ) ? $row['tax_basis'] : '' ),
			$is_sale,
			$this->csv_text( isset( $row['regular_price'] ) ? $row['regular_price'] : '' ),
			$this->csv_text( isset( $row['sale_price'] ) ? $row['sale_price'] : '' ),
			$this->csv_text( isset( $row['source'] ) ? $row['source'] : '' ),
			$this->csv_text( isset( $row['source_ref'] ) ? $row['source_ref'] : '' ),
		);
	}

	/**
	 * @param mixed $value Cell value.
	 * @return string
	 */
	private function csv_text( $value ) {
		if ( null === $value ) {
			return '';
		}

		return (string) $value;
	}

	/**
	 * ISO-8601 datetime in the site timezone. Empty when the stamp is 0.
	 *
	 * @param mixed $stamp Unix UTC.
	 * @return string
	 */
	private function iso_site_time( $stamp ) {
		$stamp = (int) $stamp;
		if ( $stamp < 1 ) {
			return '';
		}

		return wp_date( 'c', $stamp );
	}

	/**
	 * History rows after a cursor, optionally for one product.
	 *
	 * @param int $after_id   Last exported id.
	 * @param int $product_id Product filter, or 0 for every product.
	 * @param int $limit      Batch size.
	 * @return array<int, array<string, mixed>>|null Null when the query failed.
	 */
	private function history_rows_after( $after_id, $product_id, $limit ) {
		global $wpdb;

		$table      = Sidrena_Cijena_History::table_name();
		$after_id   = absint( $after_id );
		$product_id = absint( $product_id );
		$limit      = max( 1, absint( $limit ) );
		$columns    = 'id, product_id, valid_from, valid_to, price, price_display, tax_basis, is_sale, regular_price, sale_price, source, source_ref';

		if ( $product_id > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
			$sql = $wpdb->prepare(
				"SELECT {$columns} FROM {$table} WHERE id > %d AND product_id = %d ORDER BY id ASC LIMIT %d",
				$after_id,
				$product_id,
				$limit
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
			$sql = $wpdb->prepare(
				"SELECT {$columns} FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
				$after_id,
				$limit
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is passed through $wpdb->prepare() above.
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			return null;
		}

		return $rows;
	}
}

/**
 * `wp sidrena lowest` — 30-day reference price.
 *
 * ## EXAMPLES
 *
 *     wp sidrena lowest status
 *     wp sidrena lowest get 123
 *     wp sidrena lowest recompute --all
 *     wp sidrena lowest sweep
 *     wp sidrena lowest display status
 */
class Sidrena_Cijena_Lowest_CLI {

	/**
	 * Readiness counts from the lowest-price panel.
	 *
	 * Products with history, how many of those reach back at least 30 days,
	 * how many are currently reduced, how many of those have no provable
	 * reference, and whether storefront display is on.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena lowest status
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function status( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}

		if ( ! class_exists( 'Sidrena_Cijena_Lowest_Admin', false ) ) {
			WP_CLI::error( 'Lowest-price admin is not loaded.' );
		}

		$panel    = Sidrena_Cijena_Lowest_Admin::instance()->panel();
		$products = isset( $panel['products'] ) ? (int) $panel['products'] : 0;
		$covered  = isset( $panel['covered'] ) ? (int) $panel['covered'] : 0;
		$reduced  = isset( $panel['reduced'] ) ? (int) $panel['reduced'] : 0;
		$missing  = isset( $panel['missing'] ) ? (int) $panel['missing'] : 0;
		$display  = ! empty( $panel['display_on'] ) ? 'on' : 'off';

		WP_CLI::log( sprintf( 'products=%d', $products ) );
		WP_CLI::log( sprintf( 'coverage_30d=%d', $covered ) );
		WP_CLI::log( sprintf( 'reduced=%d', $reduced ) );
		WP_CLI::log( sprintf( 'reduced_without_reference=%d', $missing ) );
		WP_CLI::log( sprintf( 'display=%s', $display ) );

		if ( ! empty( $panel['scan_note'] ) ) {
			WP_CLI::warning( 'Reduced counts use the readiness panel limit (first open history rows only).' );
		}

		WP_CLI::success(
			sprintf(
				'%d of %d products with history cover at least 30 days. Display is %s.',
				$covered,
				$products,
				$display
			)
		);
	}

	/**
	 * Show the computed 30-day reference for one product or variation.
	 *
	 * Episode start is an ISO-8601 datetime in the site timezone, or empty
	 * when there is no reduction. The oblik column is the sale form the
	 * calculator uses. An empty stored value is akcija.
	 *
	 * ## OPTIONS
	 *
	 * <product_id>
	 * : Product or variation ID.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena lowest get 123
	 *     wp sidrena lowest get 123 --format=json
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Product ID.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function get( $args, $assoc_args ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}

		if ( ! class_exists( 'Sidrena_Cijena_Lowest', false ) ) {
			WP_CLI::error( 'Lowest-price calculator is not loaded.' );
		}

		if ( 1 !== count( $args ) ) {
			WP_CLI::error( 'Pass one product or variation ID.' );
		}

		$format = strtolower( (string) WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ) );
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			WP_CLI::error( 'Format must be table or json.' );
		}

		$product_id = absint( $args[0] );
		if ( $product_id < 1 ) {
			WP_CLI::error( 'Pass a product or variation ID.' );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			WP_CLI::error( sprintf( 'Product %d was not found.', $product_id ) );
		}

		$result = Sidrena_Cijena_Lowest::instance()->get( $product );
		$start  = isset( $result['start'] ) ? (int) $result['start'] : 0;
		$value  = '';
		if ( isset( $result['value'] ) && null !== $result['value'] && '' !== $result['value'] ) {
			$value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $result['value'] ) : (string) $result['value'];
		}

		$item = array(
			'product_id'     => $product_id,
			'value'          => $value,
			'status'         => isset( $result['status'] ) ? (string) $result['status'] : '',
			'episode_start'  => $start > 0 ? wp_date( 'c', $start ) : '',
			'reference_type' => isset( $result['reference_type'] ) ? (string) $result['reference_type'] : '',
			'oblik'          => $this->sale_form( $product_id ),
		);

		WP_CLI\Utils\format_items(
			$format,
			array( $item ),
			array( 'product_id', 'value', 'status', 'episode_start', 'reference_type', 'oblik' )
		);
	}

	/**
	 * Clear the 30-day cache and recompute.
	 *
	 * Pass product or variation IDs, or --all to walk published and private
	 * products and variations in batches of 200. Variable and grouped parents
	 * are skipped. The cache key is _sidrena_najnizi_30.
	 *
	 * ## OPTIONS
	 *
	 * [<product_id>...]
	 * : One or more product or variation IDs.
	 *
	 * [--all]
	 * : Recompute the catalog, 200 products at a time.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena lowest recompute 123 456
	 *     wp sidrena lowest recompute --all
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Product IDs.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function recompute( $args, $assoc_args ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}

		if ( ! class_exists( 'Sidrena_Cijena_Lowest', false ) ) {
			WP_CLI::error( 'Lowest-price calculator is not loaded.' );
		}

		$all = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );
		if ( $all && ! empty( $args ) ) {
			WP_CLI::error( 'Pass either --all or product IDs, not both.' );
		}
		if ( ! $all && empty( $args ) ) {
			WP_CLI::error( 'Pass product IDs or --all.' );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		if ( $all ) {
			$this->recompute_all();
			return;
		}

		$done    = 0;
		$skipped = 0;
		$seen    = 0;
		foreach ( $args as $raw ) {
			$id = absint( $raw );
			if ( $id < 1 ) {
				WP_CLI::warning( sprintf( 'Skipped invalid product ID: %s', (string) $raw ) );
				continue;
			}

			$seen++;
			$state = $this->recompute_one( $id );
			if ( 'missing' === $state ) {
				WP_CLI::warning( sprintf( 'Product %d was not found. Cache cleared if it existed.', $id ) );
				continue;
			}
			if ( 'skipped' === $state ) {
				$skipped++;
				WP_CLI::log( sprintf( 'product %d skipped (variable or grouped parent)', $id ) );
				continue;
			}

			$done++;
			WP_CLI::log( sprintf( 'product %d recomputed', $id ) );
		}

		if ( $seen < 1 ) {
			WP_CLI::error( 'No valid product IDs were passed.' );
		}

		WP_CLI::success( sprintf( 'Recomputed %d product(s). Skipped %d.', $done, $skipped ) );
	}

	/**
	 * Run one history sweep step, the same step as the daily cron.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena lowest sweep
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       Unused.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function sweep( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		if ( ! class_exists( 'Sidrena_Cijena_History_Recorder', false ) ) {
			WP_CLI::error( 'History recorder is not loaded.' );
		}

		if ( class_exists( 'Sidrena_Cijena_Lowest_Settings', false ) && ! Sidrena_Cijena_Lowest_Settings::instance()->is_recording() ) {
			WP_CLI::warning( 'Recording is off, so this sweep step does not write history.' );
		}

		Sidrena_Cijena_History_Recorder::run_sweep();

		$offset = (int) get_option( Sidrena_Cijena_History_Recorder::OFFSET_OPTION, 0 );
		$seed   = (string) get_option( Sidrena_Cijena_History_Recorder::SEED_DONE_OPTION, '' );
		WP_CLI::log( sprintf( 'offset=%d seed_done=%s', $offset, ( 'yes' === $seed ) ? 'yes' : 'no' ) );
		WP_CLI::success( 'History sweep step finished.' );
	}

	/**
	 * Read or set storefront display of the 30-day lowest price.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on, off, or status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sidrena lowest display status
	 *     wp sidrena lowest display on
	 *     wp sidrena lowest display off
	 *
	 * @when after_wp_load
	 * @param array<int,string>    $args       on, off, or status.
	 * @param array<string,string> $assoc_args Unused.
	 */
	public function display( $args, $assoc_args ) {
		unset( $assoc_args );

		if ( ! class_exists( 'Sidrena_Cijena_Lowest_Settings', false ) ) {
			WP_CLI::error( 'Lowest-price settings are not loaded.' );
		}

		if ( 1 !== count( $args ) ) {
			WP_CLI::error( 'Pass on, off, or status.' );
		}

		$state = strtolower( (string) $args[0] );
		if ( ! in_array( $state, array( 'on', 'off', 'status' ), true ) ) {
			WP_CLI::error( 'Pass on, off, or status.' );
		}

		$settings = Sidrena_Cijena_Lowest_Settings::instance();
		if ( 'status' === $state ) {
			$current = $settings->is_display_enabled() ? 'on' : 'off';
			WP_CLI::log( sprintf( 'display=%s', $current ) );
			WP_CLI::success( sprintf( 'Lowest-price display is %s.', $current ) );
			return;
		}

		$want = ( 'on' === $state ) ? 'yes' : 'no';
		if ( (string) $settings->get( 'display' ) === $want ) {
			WP_CLI::success( sprintf( 'Lowest-price display is already %s.', $state ) );
			return;
		}

		$all            = $settings->all();
		$all['display'] = $want;
		$settings->save( $all );
		WP_CLI::success( sprintf( 'Lowest-price display is %s.', $state ) );
	}

	/**
	 * Catalog walk, 200 computable products at a time.
	 */
	private function recompute_all() {
		$after = 0;
		$done  = 0;
		$guard = 0;
		$batch = 200;

		do {
			$guard++;
			if ( $guard > 100000 ) {
				WP_CLI::error( 'Recompute stopped: too many batches.' );
			}

			$ids = $this->product_ids_after( $after, $batch );
			if ( null === $ids ) {
				WP_CLI::error( 'Recompute query failed.' );
			}
			if ( array() === $ids ) {
				break;
			}

			$last       = $after;
			$batch_done = 0;
			foreach ( $ids as $product_id ) {
				if ( $product_id > $last ) {
					$last = $product_id;
				}
				if ( 'ok' === $this->recompute_one( $product_id ) ) {
					$done++;
					$batch_done++;
				}
			}

			if ( $last <= $after ) {
				WP_CLI::error( 'Recompute stopped: product ID did not advance.' );
			}

			$after = $last;
			WP_CLI::log( sprintf( 'through %d recomputed=%d', $after, $batch_done ) );

			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( count( $ids ) >= $batch );

		WP_CLI::success( sprintf( 'Recomputed %d product(s).', $done ) );
	}

	/**
	 * Drop _sidrena_najnizi_30 and calculate again.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return string ok|missing|skipped.
	 */
	private function recompute_one( $product_id ) {
		$product_id = absint( $product_id );
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		Sidrena_Cijena_Lowest::invalidate( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return 'missing';
		}

		if ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) || $product->is_type( 'grouped' ) ) {
			return 'skipped';
		}

		Sidrena_Cijena_Lowest::instance()->get( $product );

		return 'ok';
	}

	/**
	 * Products and variations after a cursor. Variable and grouped parents are omitted.
	 *
	 * @param int $after_id Last processed ID.
	 * @param int $limit    Maximum rows. Capped at 200.
	 * @return array<int, int>|null Null when the query failed.
	 */
	private function product_ids_after( $after_id, $limit ) {
		global $wpdb;

		$after_id = absint( $after_id );
		$limit    = max( 1, min( 200, absint( $limit ) ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are core $wpdb tables.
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
	 * Sale form stored on the product. Empty or unknown is akcija.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return string
	 */
	private function sale_form( $product_id ) {
		$oblik   = strtolower( trim( (string) get_post_meta( $product_id, '_sidrena_oblik_prodaje', true ) ) );
		$allowed = array( 'akcija', 'rasprodaja', 'sezonsko', 'greska', 'kvarljivo' );
		if ( ! in_array( $oblik, $allowed, true ) ) {
			return 'akcija';
		}

		return $oblik;
	}
}
