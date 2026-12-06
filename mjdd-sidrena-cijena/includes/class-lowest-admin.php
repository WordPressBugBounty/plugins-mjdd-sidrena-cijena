<?php
/**
 * Admin for the 30-day lowest price: settings tab, readiness, import, product card.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen and product-editor card. Does not change storefront output.
 */
class Sidrena_Cijena_Lowest_Admin {

	const SCAN_LIMIT = 200;

	const TABLE_LIMIT = 40;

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
	 * Sale-form choices shown on the product card.
	 *
	 * @return array<string, string>
	 */
	public static function oblik_choices() {
		return array(
			'akcija'     => __( 'Akcija', 'mjdd-sidrena-cijena' ),
			'rasprodaja' => __( 'Rasprodaja', 'mjdd-sidrena-cijena' ),
			'sezonsko'   => __( 'Sezonsko sniženje', 'mjdd-sidrena-cijena' ),
			'greska'     => __( 'Roba s greškom', 'mjdd-sidrena-cijena' ),
			'kvarljivo'  => __( 'Brzo kvarljivo', 'mjdd-sidrena-cijena' ),
		);
	}

	/**
	 * Croatian explanation of a calculator status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'ok'                 => __( 'Referenca je izračunata.', 'mjdd-sidrena-cijena' ),
			'no_sale'            => __( 'Nema aktivnog sniženja.', 'mjdd-sidrena-cijena' ),
			'no_history'         => __( 'Nema povijesti cijena.', 'mjdd-sidrena-cijena' ),
			'partial_history'    => __( 'Povijest ne pokriva cijelih 30 dana prije sniženja.', 'mjdd-sidrena-cijena' ),
			'first_offer_recent' => __( 'Proizvod je u ponudi kraće od 30 dana.', 'mjdd-sidrena-cijena' ),
			'perishable'         => __( 'Referenca je cijena neposredno prije sniženja.', 'mjdd-sidrena-cijena' ),
			'attested'           => __( 'ručno potvrđeno', 'mjdd-sidrena-cijena' ),
			'basis_changed'      => __( 'Promijenjena je porezna osnovica, referenca se ne prikazuje.', 'mjdd-sidrena-cijena' ),
		);

		$status = (string) $status;

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Settings, readiness, and import data for the tab.
	 *
	 * @return array<string, mixed>
	 */
	public function panel() {
		$settings = Sidrena_Cijena_Lowest_Settings::instance();
		$stats    = Sidrena_Cijena_History_Import::instance()->stats();
		$products = isset( $stats['products'] ) ? (int) $stats['products'] : 0;
		$covered  = isset( $stats['coverage_30d'] ) ? (int) $stats['coverage_30d'] : 0;
		$percent  = $products > 0 ? (int) round( ( $covered / $products ) * 100 ) : 0;
		$scan     = $this->scan_readiness();
		$warnings = $scan['warnings'];

		$plugins = array();
		if ( class_exists( 'Sidrena_Cijena_Compat', false ) ) {
			$plugins = Sidrena_Cijena_Compat::detected_lowest_price_plugins();
		}
		if ( ! empty( $plugins ) ) {
			$names = array();
			foreach ( $plugins as $plugin ) {
				if ( is_array( $plugin ) && ! empty( $plugin['name'] ) ) {
					$names[] = (string) $plugin['name'];
				}
			}
			$warnings[] = sprintf(
				/* translators: %s: other lowest-price plugin names */
				__( 'Aktivan je drugi dodatak za najnižu cijenu: %s. Sidrena ga ne gasi.', 'mjdd-sidrena-cijena' ),
				implode( ', ', $names )
			);
			if ( $settings->is_display_enabled() ) {
				$warnings[] = __( 'Sidrena prikazuje svoj redak. Isključite prikaz najniže cijene u drugom dodatku da se redak ne ponovi.', 'mjdd-sidrena-cijena' );
			} else {
				$warnings[] = __( 'Povijest se može uvesti. Dok je prikaz Sidrene isključen, drugi dodatak i dalje ispisuje svoj redak.', 'mjdd-sidrena-cijena' );
			}
		}

		return array(
			'settings'   => $settings,
			'products'   => $products,
			'covered'    => $covered,
			'percent'    => $percent,
			'reduced'    => $scan['reduced'],
			'missing'    => $scan['missing'],
			'rows'       => $scan['rows'],
			'scan_note'  => $scan['note'],
			'warnings'   => $warnings,
			'sources'    => Sidrena_Cijena_History_Import::instance()->detect(),
			'ready'      => $this->coverage_is_ready( $stats ),
			'display_on' => $settings->is_display_enabled(),
			'seed_done'  => $this->seed_done(),
		);
	}

	/**
	 * Save settings, or turn display on when coverage is ready.
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST['sidrena_najniza_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['sidrena_najniza_action'] ) );
		if ( ! in_array( $action, array( 'save_settings', 'enable_display', 'attest', 'revoke' ), true ) ) {
			return;
		}

		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		if ( 'attest' === $action || 'revoke' === $action ) {
			check_admin_referer( 'sidrena_najniza_attest', 'sidrena_najniza_attest_nonce' );
			$product_id = isset( $_POST['sidrena_najniza_product_id'] ) ? absint( wp_unslash( $_POST['sidrena_najniza_product_id'] ) ) : 0;
			if ( 'revoke' === $action ) {
				$this->revoke_reference( $product_id );
				wp_safe_redirect( $this->tab_url( array( 'updated' => '1' ) ) );
				exit;
			}

			$price = isset( $_POST['sidrena_najniza_attest_price'] ) ? wp_unslash( $_POST['sidrena_najniza_attest_price'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$note  = isset( $_POST['sidrena_najniza_attest_note'] ) ? wp_unslash( $_POST['sidrena_najniza_attest_note'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$ok    = $this->confirm_reference( $product_id, $price, $note );
			wp_safe_redirect( $this->tab_url( $ok ? array( 'updated' => '1' ) : array( 'attest' => 'price' ) ) );
			exit;
		}

		if ( 'enable_display' === $action ) {
			check_admin_referer( 'sidrena_najniza_save', 'sidrena_najniza_enable_nonce' );
		} else {
			check_admin_referer( 'sidrena_najniza_save', 'sidrena_najniza_nonce' );
		}

		$settings = Sidrena_Cijena_Lowest_Settings::instance();
		if ( 'enable_display' === $action ) {
			$stats = Sidrena_Cijena_History_Import::instance()->stats();
			if ( ! $this->coverage_is_ready( $stats ) ) {
				wp_safe_redirect( $this->tab_url( array( 'najniza_blocked' => '1' ) ) );
				exit;
			}

			$stored            = $settings->all();
			$stored['display'] = 'yes';
			$settings->save( $stored );
		} else {
			$settings->save( $this->posted_settings() );
		}

		wp_safe_redirect( $this->tab_url( array( 'updated' => '1' ) ) );
		exit;
	}

	/**
	 * One import batch. The browser walks next_offset until done.
	 */
	public function ajax_import() {
		check_ajax_referer( 'sidrena_najniza_import', 'nonce' );

		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nemate ovlasti.', 'mjdd-sidrena-cijena' ) ), 403 );
		}

		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$dry    = isset( $_POST['dry_run'] ) && '1' === (string) wp_unslash( $_POST['dry_run'] );
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$result = Sidrena_Cijena_History_Import::instance()->import( $source, $dry, 200, $offset );

		wp_send_json_success( $result );
	}

	/**
	 * Product-card toggle, and the import progress script on the settings screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_product = $screen && 'product' === $screen->id;
		$is_settings = in_array( $hook, array( 'woocommerce_page_sidrena-cijena', 'toplevel_page_sidrena-cijena' ), true );

		if ( ! $is_product && ! $is_settings ) {
			return;
		}

		wp_enqueue_script(
			'sidrena-najniza-admin',
			SIDRENA_CIJENA_URL . 'assets/js/admin-najniza.js',
			array( 'jquery' ),
			SIDRENA_CIJENA_VERSION,
			true
		);

		if ( ! $is_settings ) {
			return;
		}

		wp_localize_script(
			'sidrena-najniza-admin',
			'sidrenaNajnizaAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sidrena_najniza_import' ),
				'reasons' => array(
					'unknown_start'  => __( 'nepoznat početak', 'mjdd-sidrena-cijena' ),
					'zero_length'    => __( 'prazan interval', 'mjdd-sidrena-cijena' ),
					'empty_price'    => __( 'prazna cijena', 'mjdd-sidrena-cijena' ),
					'duplicate'      => __( 'već uvezeno', 'mjdd-sidrena-cijena' ),
					'overlap'        => __( 'preklapanje s postojećom poviješću', 'mjdd-sidrena-cijena' ),
					'db_error'       => __( 'pogreška baze', 'mjdd-sidrena-cijena' ),
					'unknown_source' => __( 'nepoznat izvor', 'mjdd-sidrena-cijena' ),
					'unavailable'    => __( 'izvor nije dostupan', 'mjdd-sidrena-cijena' ),
					'no_table'       => __( 'tablica povijesti nije spremna', 'mjdd-sidrena-cijena' ),
				),
				'i18n'    => array(
					'running'    => __( 'Uvoz u tijeku…', 'mjdd-sidrena-cijena' ),
					'dryRunning' => __( 'Probni uvoz u tijeku…', 'mjdd-sidrena-cijena' ),
					'progress'   => __( 'Pročitano %1$s, za unos %2$s, preskočeno %3$s.', 'mjdd-sidrena-cijena' ),
					'done'       => __( 'Uvoz je gotov. Pročitano %1$s, uvezeno %2$s, preskočeno %3$s.', 'mjdd-sidrena-cijena' ),
					'dryDone'    => __( 'Probni uvoz je gotov. Pročitano %1$s, bilo bi uvezeno %2$s, preskočeno %3$s. Ništa nije spremljeno.', 'mjdd-sidrena-cijena' ),
					'error'      => __( 'Uvoz nije dovršen. Pokušajte ponovno. Već uvezeni zapisi se ne ponavljaju.', 'mjdd-sidrena-cijena' ),
				),
			)
		);
	}

	/**
	 * Compact card under the Sidrena price fields.
	 *
	 * @param int      $product_id Product or variation ID.
	 * @param int|null $loop       Variation index, or null on a simple product.
	 */
	public function render_product_card( $product_id, $loop = null ) {
		$product_id = absint( $product_id );
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$result  = Sidrena_Cijena_Lowest::instance()->get( $product );
		$status  = isset( $result['status'] ) ? (string) $result['status'] : 'no_history';
		$start   = isset( $result['start'] ) ? (int) $result['start'] : 0;
		$value   = ( isset( $result['value'] ) && is_numeric( $result['value'] ) ) ? (float) $result['value'] : null;
		$proven  = null !== $value && in_array( $status, array( 'ok', 'attested', 'perishable' ), true );
		$covered = $this->history_ready() ? Sidrena_Cijena_History::instance()->coverage_start( $product_id ) : 0;
		$oblik   = (string) get_post_meta( $product_id, '_sidrena_oblik_prodaje', true );
		$choices = self::oblik_choices();
		if ( ! isset( $choices[ $oblik ] ) ) {
			$oblik = 'akcija';
		}
		$use_by = (string) get_post_meta( $product_id, '_sidrena_rok_uporabe', true );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $use_by ) ) {
			$use_by = '';
		}

		$index      = null === $loop ? '' : (string) (int) $loop;
		$name_oblik = 'sidrena_oblik_prodaje' . ( '' === $index ? '' : '[' . $index . ']' );
		$name_date  = 'sidrena_rok_uporabe' . ( '' === $index ? '' : '[' . $index . ']' );
		$id_oblik   = 'sidrena_oblik_prodaje' . ( '' === $index ? '' : '_' . $index );
		$id_date    = 'sidrena_rok_uporabe' . ( '' === $index ? '' : '_' . $index );
		$classes    = 'sidrena-najniza-admin';
		if ( '' !== $index ) {
			$classes .= ' form-row form-row-full';
		}
		$rows = $this->recent_intervals( $product_id );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<p class="sidrena-najniza-admin__title"><?php echo esc_html__( 'Najniža cijena u zadnjih 30 dana', 'mjdd-sidrena-cijena' ); ?></p>
			<p class="sidrena-najniza-admin__value">
				<?php
				if ( $proven ) {
					echo $this->price_html( $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() escapes.
				} else {
					echo esc_html( self::status_label( $status ) );
				}
				?>
			</p>
			<?php if ( $proven && 'ok' !== $status ) : ?>
				<p class="sidrena-najniza-admin__status"><?php echo esc_html( self::status_label( $status ) ); ?></p>
			<?php endif; ?>
			<ul class="sidrena-najniza-admin__facts">
				<li>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: episode start date, or an em dash */
							__( 'Početak sniženja: %s', 'mjdd-sidrena-cijena' ),
							$this->format_day( $start )
						)
					);
					?>
				</li>
				<li>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: date continuous history starts, or an em dash */
							__( 'Pokrivenost od: %s', 'mjdd-sidrena-cijena' ),
							$this->format_day( $covered )
						)
					);
					?>
				</li>
			</ul>
			<p class="sidrena-najniza-admin__field">
				<label for="<?php echo esc_attr( $id_oblik ); ?>"><?php echo esc_html__( 'Oblik prodaje', 'mjdd-sidrena-cijena' ); ?></label>
				<select class="sidrena-najniza-admin__oblik" id="<?php echo esc_attr( $id_oblik ); ?>" name="<?php echo esc_attr( $name_oblik ); ?>">
					<?php foreach ( $choices as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $oblik, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="description"><?php echo esc_html__( 'Akcija pomiče referencu na zadnji korak. Rasprodaja i sezonsko sniženje drže prvi korak. Brzo kvarljivo koristi cijenu neposredno prije sniženja i krajnji rok.', 'mjdd-sidrena-cijena' ); ?></p>
			<p class="sidrena-najniza-admin__field sidrena-najniza-admin__use-by" <?php echo 'kvarljivo' === $oblik ? '' : 'hidden'; ?>>
				<label for="<?php echo esc_attr( $id_date ); ?>"><?php echo esc_html__( 'Krajnji rok uporabe', 'mjdd-sidrena-cijena' ); ?></label>
				<input type="date" id="<?php echo esc_attr( $id_date ); ?>" name="<?php echo esc_attr( $name_date ); ?>" value="<?php echo esc_attr( $use_by ); ?>" />
			</p>
			<?php if ( array() === $rows ) : ?>
				<p class="sidrena-najniza-admin__empty"><?php echo esc_html__( 'Nema zapisa u povijesti.', 'mjdd-sidrena-cijena' ); ?></p>
			<?php else : ?>
				<table class="sidrena-najniza-admin__table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Od', 'mjdd-sidrena-cijena' ); ?></th>
							<th><?php echo esc_html__( 'Do', 'mjdd-sidrena-cijena' ); ?></th>
							<th><?php echo esc_html__( 'Cijena', 'mjdd-sidrena-cijena' ); ?></th>
							<th><?php echo esc_html__( 'Akcija', 'mjdd-sidrena-cijena' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $this->format_moment( isset( $row['valid_from'] ) ? (int) $row['valid_from'] : 0, false ) ); ?></td>
								<td><?php echo esc_html( $this->format_moment( isset( $row['valid_to'] ) ? (int) $row['valid_to'] : 0, true ) ); ?></td>
								<td><?php echo $this->price_html( isset( $row['price_display'] ) ? $row['price_display'] : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() escapes. ?></td>
								<td><?php echo esc_html( $this->sale_label( isset( $row['is_sale'] ) ? $row['is_sale'] : null ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php $this->render_attestation( $product_id, $index, $status, $start ); ?>
		</div>
		<?php
	}

	/**
	 * Price and note for a manual reference, valid only for this episode start.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $index      Empty on a simple product, variation loop index otherwise.
	 * @param string $status     Calculator status.
	 * @param int    $start      Current episode start.
	 */
	private function render_attestation( $product_id, $index, $status, $start ) {
		$att    = get_post_meta( $product_id, '_sidrena_najnizi_potvrda', true );
		$stored = is_array( $att ) && isset( $att['price'] ) && is_numeric( $att['price'] );
		$att_start = 0;
		if ( $stored && isset( $att['start'] ) && is_numeric( $att['start'] ) ) {
			$att_start = (int) $att['start'];
		} elseif ( $stored && isset( $att['date'] ) && is_numeric( $att['date'] ) ) {
			$att_start = (int) $att['date'];
		}
		$suffix = '' === $index ? '' : '[' . $index . ']';
		$id_bit = '' === $index ? '' : '_' . $index;
		$note   = ( $stored && isset( $att['note'] ) ) ? (string) $att['note'] : '';
		wp_nonce_field( 'sidrena_najnizi_potvrda', 'sidrena_najnizi_potvrda_nonce', false );
		?>
		<div class="sidrena-najniza-admin__attest">
			<?php if ( $stored ) : ?>
				<p class="sidrena-najniza-admin__status">
					<?php
					$shown = html_entity_decode( wp_strip_all_tags( $this->price_html( $att['price'] ) ), ENT_QUOTES, 'UTF-8' );
					echo esc_html(
						sprintf(
							/* translators: %s: attested price */
							__( 'Spremljena potvrda: %s', 'mjdd-sidrena-cijena' ),
							$shown
						)
					);
					if ( 'attested' === $status ) {
						echo ' — ' . esc_html__( 'ručno potvrđeno', 'mjdd-sidrena-cijena' );
					} elseif ( $att_start !== (int) $start ) {
						echo ' — ' . esc_html__( 'ne vrijedi za ovaj početak sniženja', 'mjdd-sidrena-cijena' );
					} else {
						echo ' — ' . esc_html__( 'cijena nije viša od aktualne', 'mjdd-sidrena-cijena' );
					}
					?>
				</p>
				<?php if ( '' !== $note ) : ?>
					<p class="description"><?php echo esc_html( $note ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<p class="sidrena-najniza-admin__field">
				<label for="<?php echo esc_attr( 'sidrena_potvrda_cijena' . $id_bit ); ?>"><?php echo esc_html__( 'Cijena', 'mjdd-sidrena-cijena' ); ?></label>
				<input type="text" inputmode="decimal" id="<?php echo esc_attr( 'sidrena_potvrda_cijena' . $id_bit ); ?>" name="<?php echo esc_attr( 'sidrena_potvrda_cijena' . $suffix ); ?>" value="" />
			</p>
			<p class="sidrena-najniza-admin__field">
				<label for="<?php echo esc_attr( 'sidrena_potvrda_biljeska' . $id_bit ); ?>"><?php echo esc_html__( 'Bilješka', 'mjdd-sidrena-cijena' ); ?></label>
				<input type="text" maxlength="300" id="<?php echo esc_attr( 'sidrena_potvrda_biljeska' . $id_bit ); ?>" name="<?php echo esc_attr( 'sidrena_potvrda_biljeska' . $suffix ); ?>" value="" />
			</p>
			<p class="description"><?php echo esc_html__( 'Potvrda vrijedi samo za isti početak sniženja.', 'mjdd-sidrena-cijena' ); ?></p>
			<p>
				<button type="submit" class="button button-secondary" name="<?php echo esc_attr( 'sidrena_potvrda_potvrdi' . $suffix ); ?>" value="1"><?php echo esc_html__( 'Potvrdi referentnu cijenu', 'mjdd-sidrena-cijena' ); ?></button>
				<?php if ( $stored ) : ?>
					<button type="submit" class="button" name="<?php echo esc_attr( 'sidrena_potvrda_opozovi' . $suffix ); ?>" value="1"><?php echo esc_html__( 'Opozovi', 'mjdd-sidrena-cijena' ); ?></button>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Store a manual reference for the current episode start S.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param mixed  $price_raw  Posted price.
	 * @param mixed  $note_raw   Posted note.
	 * @return bool
	 */
	public function confirm_reference( $product_id, $price_raw, $note_raw ) {
		$product_id = absint( $product_id );
		if ( ! $this->can_edit_attestation( $product_id ) ) {
			return false;
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		$result = Sidrena_Cijena_Lowest::instance()->get( $product );
		$start  = isset( $result['start'] ) ? (int) $result['start'] : 0;
		if ( $start < 1 ) {
			return false;
		}

		$price = $this->parse_attest_price( $price_raw );
		if ( null === $price ) {
			return false;
		}

		$note = sanitize_text_field( (string) $note_raw );
		if ( function_exists( 'mb_substr' ) ) {
			$note = mb_substr( $note, 0, 300 );
		} elseif ( strlen( $note ) > 300 ) {
			$note = substr( $note, 0, 300 );
		}

		update_post_meta(
			$product_id,
			'_sidrena_najnizi_potvrda',
			array(
				'price'   => $price,
				'start'   => $start,
				'date'    => $start,
				'user_id' => get_current_user_id(),
				'time'    => time(),
				'note'    => $note,
			)
		);
		Sidrena_Cijena_Lowest::invalidate( $product_id );

		return true;
	}

	/**
	 * Drop the stored attestation. The next calculation ignores it.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	public function revoke_reference( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $this->can_edit_attestation( $product_id ) ) {
			return false;
		}

		delete_post_meta( $product_id, '_sidrena_najnizi_potvrda' );
		Sidrena_Cijena_Lowest::invalidate( $product_id );

		return true;
	}

	/**
	 * Product screen accepts edit_product. The readiness table accepts manage_woocommerce.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	private function can_edit_attestation( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id < 1 ) {
			return false;
		}

		$post = get_post( $product_id );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return false;
		}

		if ( current_user_can( 'edit_product', $product_id ) || current_user_can( 'edit_post', $product_id ) ) {
			return true;
		}

		return Sidrena_Cijena_Plugin::current_user_can_manage();
	}

	/**
	 * @param mixed $raw Posted amount.
	 * @return string|null Four decimal places, or null when empty or not positive.
	 */
	private function parse_attest_price( $raw ) {
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $raw ) {
			return null;
		}

		if ( function_exists( 'wc_format_decimal' ) ) {
			$raw = wc_format_decimal( $raw );
		} else {
			$raw = str_replace( ',', '.', $raw );
		}

		if ( ! is_numeric( $raw ) ) {
			return null;
		}

		$number = (float) $raw;
		if ( $number <= 0 ) {
			return null;
		}

		return number_format( $number, 4, '.', '' );
	}

	/**
	 * Wire saves and the import request.
	 */
	private function __construct() {
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
		add_action( 'wp_ajax_sidrena_najniza_import', array( $this, 'ajax_import' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 30 );
	}

	/**
	 * @param array<string, string> $args Extra query args.
	 * @return string
	 */
	private function tab_url( $args ) {
		$args = array_merge(
			array(
				'page' => 'sidrena-cijena',
				'tab'  => 'najniza',
			),
			is_array( $args ) ? $args : array()
		);

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Initial seed has walked the catalog.
	 *
	 * @return bool
	 */
	private function seed_done() {
		if ( ! class_exists( 'Sidrena_Cijena_History_Recorder', false ) ) {
			return false;
		}

		return 'yes' === (string) get_option( Sidrena_Cijena_History_Recorder::SEED_DONE_OPTION );
	}

	/**
	 * Display may be switched on: seed finished and at least one product reaches back 30 days.
	 *
	 * @param array<string, mixed> $stats History_Import::stats().
	 * @return bool
	 */
	private function coverage_is_ready( $stats ) {
		if ( ! $this->seed_done() || ! is_array( $stats ) ) {
			return false;
		}

		$products = isset( $stats['products'] ) ? (int) $stats['products'] : 0;
		$covered  = isset( $stats['coverage_30d'] ) ? (int) $stats['coverage_30d'] : 0;

		return $products > 0 && $covered > 0;
	}

	/**
	 * Settings form payload. Unchecked toggles are off.
	 *
	 * @return array<string, mixed>
	 */
	private function posted_settings() {
		$places = array();
		foreach ( array( 'single', 'loop', 'blocks', 'cart' ) as $place ) {
			$places[ $place ] = isset( $_POST[ 'sidrena_najniza_place_' . $place ] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		return array(
			'record'         => isset( $_POST['sidrena_najniza_record'] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'display'        => isset( $_POST['sidrena_najniza_display'] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'unmarked_drops' => isset( $_POST['sidrena_najniza_unmarked_drops'] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'places'         => $places,
			'label'          => isset( $_POST['sidrena_najniza_label'] ) ? wp_unslash( $_POST['sidrena_najniza_label'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'order'          => isset( $_POST['sidrena_najniza_order'] ) ? wp_unslash( $_POST['sidrena_najniza_order'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'align_strike'   => isset( $_POST['sidrena_najniza_align_strike'] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'keep_days'      => isset( $_POST['sidrena_najniza_keep_days'] ) ? wp_unslash( $_POST['sidrena_najniza_keep_days'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);
	}

	/**
	 * Reduced products in the scanned set, plus perishable and seasonal warnings.
	 *
	 * @return array{reduced:int,missing:int,rows:array<int,array<string,string>>,warnings:array<int,string>,note:string}
	 */
	private function scan_readiness() {
		$empty = array(
			'reduced'  => 0,
			'missing'  => 0,
			'rows'     => array(),
			'warnings' => array(),
			'note'     => '',
		);

		if ( ! $this->history_ready() || ! class_exists( 'Sidrena_Cijena_Lowest', false ) ) {
			return $empty;
		}

		$candidate_ids = $this->open_candidate_ids( self::SCAN_LIMIT );
		$total         = $this->open_candidate_count();
		$special_ids   = $this->oblik_open_ids( 80 );
		$ids           = array_values( array_unique( array_merge( $special_ids, $candidate_ids ) ) );
		if ( count( $ids ) > self::SCAN_LIMIT ) {
			$ids = array_slice( $ids, 0, self::SCAN_LIMIT );
		}

		$reduced    = 0;
		$missing    = 0;
		$rows       = array();
		$perishable = array();
		$seasonal   = array();

		foreach ( $ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$result = Sidrena_Cijena_Lowest::instance()->get( $product );
			if ( ! $this->is_reduced( $result ) ) {
				continue;
			}

			$reduced++;
			$oblik = (string) get_post_meta( $product_id, '_sidrena_oblik_prodaje', true );
			$name  = wp_strip_all_tags( $product->get_name() );

			if ( 'kvarljivo' === $oblik && $this->downward_steps( $product_id ) > 1 ) {
				$perishable[] = $name;
			}
			if ( 'sezonsko' === $oblik && $this->seasonal_outside( (int) $result['start'] ) ) {
				$seasonal[] = $name;
			}

			if ( ! $this->reference_missing( $result ) ) {
				continue;
			}

			$missing++;
			if ( count( $rows ) >= self::TABLE_LIMIT ) {
				continue;
			}

			$edit_id = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
			if ( $edit_id < 1 ) {
				$edit_id = (int) $product->get_id();
			}
			$edit = get_edit_post_link( $edit_id, 'raw' );

			$rows[] = array(
				'id'     => (string) (int) $product->get_id(),
				'name'   => $name,
				'status' => self::status_label( isset( $result['status'] ) ? (string) $result['status'] : '' ),
				'start'  => $this->format_day( isset( $result['start'] ) ? (int) $result['start'] : 0 ),
				'edit'   => is_string( $edit ) ? $edit : '',
			);
		}

		$warnings = array();
		if ( ! empty( $perishable ) ) {
			$warnings[] = sprintf(
				/* translators: %s: product names */
				__( 'Brzo kvarljivo ima više koraka sniženja. Webshop ne smije postupno snižavati tu robu: %s', 'mjdd-sidrena-cijena' ),
				$this->name_list( $perishable )
			);
		}
		if ( ! empty( $seasonal ) ) {
			$warnings[] = sprintf(
				/* translators: %s: product names */
				__( 'Sezonsko sniženje je izvan rokova (početak 27. 12. ili 1. 7., najviše 60 dana): %s', 'mjdd-sidrena-cijena' ),
				$this->name_list( $seasonal )
			);
		}

		$note = '';
		if ( $total > count( $candidate_ids ) ) {
			$note = sprintf(
				/* translators: 1: scanned open rows, 2: all open rows */
				__( 'Pregled sniženja obuhvaća %1$d od %2$d otvorenih zapisa (najmanji ID-evi).', 'mjdd-sidrena-cijena' ),
				count( $candidate_ids ),
				$total
			);
		}

		return array(
			'reduced'  => $reduced,
			'missing'  => $missing,
			'rows'     => $rows,
			'warnings' => $warnings,
			'note'     => $note,
		);
	}

	/**
	 * @param array<int, string> $names Product names.
	 * @return string
	 */
	private function name_list( $names ) {
		$names = array_values( array_filter( $names ) );
		$extra = count( $names ) - 8;
		if ( $extra > 0 ) {
			$names   = array_slice( $names, 0, 8 );
			$names[] = sprintf(
				/* translators: %d: further product count */
				__( 'i još %d', 'mjdd-sidrena-cijena' ),
				$extra
			);
		}

		return implode( ', ', $names );
	}

	/**
	 * @param array<string, mixed> $result Calculator result.
	 * @return bool
	 */
	private function is_reduced( $result ) {
		if ( ! is_array( $result ) || empty( $result['start'] ) ) {
			return false;
		}

		$status = isset( $result['status'] ) ? (string) $result['status'] : '';

		return in_array( $status, array( 'ok', 'attested', 'perishable', 'partial_history', 'first_offer_recent', 'basis_changed' ), true );
	}

	/**
	 * Active reduction whose reference cannot be shown.
	 *
	 * @param array<string, mixed> $result Calculator result.
	 * @return bool
	 */
	private function reference_missing( $result ) {
		if ( ! $this->is_reduced( $result ) ) {
			return false;
		}

		$status = isset( $result['status'] ) ? (string) $result['status'] : '';

		return ! in_array( $status, array( 'ok', 'attested', 'perishable' ), true );
	}

	/**
	 * How many times the current run stepped down. A gap or a rise stops the count.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	private function downward_steps( $product_id ) {
		$rows = Sidrena_Cijena_History::instance()->rows_in_window( $product_id, 0, time() + 1 );
		$count = count( $rows );
		if ( $count < 2 ) {
			return 0;
		}

		$steps = 0;
		$eps   = (float) Sidrena_Cijena_Lowest::EPS;
		for ( $i = $count - 1; $i > 0; $i-- ) {
			$prev_to = (int) $rows[ $i - 1 ]['valid_to'];
			$cur_from = (int) $rows[ $i ]['valid_from'];
			if ( $prev_to > 0 && $prev_to < $cur_from ) {
				break;
			}

			$current = $this->row_price( $rows[ $i ] );
			$prev    = $this->row_price( $rows[ $i - 1 ] );
			if ( null === $current || null === $prev ) {
				break;
			}

			if ( abs( $current - $prev ) < $eps ) {
				continue;
			}

			if ( ( $prev - $current ) > $eps ) {
				$steps++;
				continue;
			}

			break;
		}

		return $steps;
	}

	/**
	 * @param array<string, mixed> $row Interval.
	 * @return float|null
	 */
	private function row_price( $row ) {
		if ( ! isset( $row['price_display'] ) || ! is_numeric( $row['price_display'] ) ) {
			return null;
		}

		return (float) $row['price_display'];
	}

	/**
	 * Seasonal sale must start on 27 December or 1 July and last at most 60 days.
	 *
	 * @param int $start Episode start, unix UTC.
	 * @return bool
	 */
	private function seasonal_outside( $start ) {
		$start = (int) $start;
		if ( $start < 1 ) {
			return false;
		}

		$month_day = wp_date( 'm-d', $start );
		$bad_start = ( '12-27' !== $month_day && '07-01' !== $month_day );
		$too_long  = ( time() - $start ) > ( 60 * DAY_IN_SECONDS );

		return $bad_start || $too_long;
	}

	/**
	 * History table is at the current schema.
	 *
	 * @return bool
	 */
	private function history_ready() {
		if ( ! class_exists( 'Sidrena_Cijena_History', false ) ) {
			return false;
		}

		return Sidrena_Cijena_History::DB_VERSION === (string) get_option( Sidrena_Cijena_History::DB_OPTION, '' );
	}

	/**
	 * Open sale rows, and unmarked drops still inside 30 days.
	 *
	 * @param int $limit Max ids.
	 * @return array<int, int>
	 */
	private function open_candidate_ids( $limit ) {
		global $wpdb;

		$table = Sidrena_Cijena_History::table_name();
		$since = time() - (int) Sidrena_Cijena_Lowest::WINDOW;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT product_id FROM {$table} WHERE valid_to = 0 AND ( is_sale = 1 OR valid_from >= %d ) ORDER BY product_id ASC LIMIT %d",
				$since,
				max( 1, (int) $limit )
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_map( 'absint', $ids );
	}

	/**
	 * @return int
	 */
	private function open_candidate_count() {
		global $wpdb;

		$table = Sidrena_Cijena_History::table_name();
		$since = time() - (int) Sidrena_Cijena_Lowest::WINDOW;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE valid_to = 0 AND ( is_sale = 1 OR valid_from >= %d )",
				$since
			)
		);

		return (int) $count;
	}

	/**
	 * Open rows whose sale form is perishable or seasonal, so those warnings are not dropped by the ID cap.
	 *
	 * @param int $limit Max ids.
	 * @return array<int, int>
	 */
	private function oblik_open_ids( $limit ) {
		global $wpdb;

		$table = Sidrena_Cijena_History::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT h.product_id FROM {$table} h INNER JOIN {$wpdb->postmeta} m ON m.post_id = h.product_id AND m.meta_key = %s AND m.meta_value IN ('kvarljivo', 'sezonsko') WHERE h.valid_to = 0 ORDER BY h.product_id ASC LIMIT %d",
				'_sidrena_oblik_prodaje',
				max( 1, (int) $limit )
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_map( 'absint', $ids );
	}

	/**
	 * Newest five intervals, oldest of those first.
	 *
	 * Adjacent identical rows are collapsed for display, so a few extra rows
	 * are read and then trimmed back to five.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function recent_intervals( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id < 1 || ! $this->history_ready() ) {
			return array();
		}

		$table = Sidrena_Cijena_History::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the prefixed plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT valid_from, valid_to, price_display, tax_basis, is_sale, regular_price, sale_price FROM {$table} WHERE product_id = %d ORDER BY valid_from DESC, id DESC LIMIT %d",
				$product_id,
				20
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$rows = $this->collapse_intervals( array_reverse( $rows ) );
		if ( count( $rows ) > 5 ) {
			$rows = array_slice( $rows, -5 );
		}

		return $rows;
	}

	/**
	 * Show one line when two stored rows are the same price and touch.
	 *
	 * Display only. The stored rows are unchanged.
	 *
	 * @param array<int, array<string, mixed>> $rows Oldest first.
	 * @return array<int, array<string, mixed>>
	 */
	private function collapse_intervals( $rows ) {
		$collapsed = array();
		foreach ( $rows as $row ) {
			$last = count( $collapsed ) - 1;
			if ( $last >= 0 && $this->same_visible_run( $collapsed[ $last ], $row ) ) {
				$collapsed[ $last ]['valid_to'] = $this->joined_visible_end( $collapsed[ $last ]['valid_to'], $row['valid_to'] );
				if ( (int) $row['valid_from'] < (int) $collapsed[ $last ]['valid_from'] ) {
					$collapsed[ $last ]['valid_from'] = $row['valid_from'];
				}
				continue;
			}
			$collapsed[] = $row;
		}

		return $collapsed;
	}

	/**
	 * @param array<string, mixed> $left  Earlier row.
	 * @param array<string, mixed> $right Later row.
	 * @return bool
	 */
	private function same_visible_run( $left, $right ) {
		if ( ! Sidrena_Cijena_History::same_applied( $left, $right ) ) {
			return false;
		}

		$start = isset( $right['valid_from'] ) ? (int) $right['valid_from'] : 0;
		if ( $start < 1 ) {
			return false;
		}

		$end = isset( $left['valid_to'] ) ? (int) $left['valid_to'] : 0;
		if ( 0 === $end ) {
			return true;
		}

		return $end >= $start;
	}

	/**
	 * @param mixed $left  Earlier valid_to.
	 * @param mixed $right Later valid_to.
	 * @return int
	 */
	private function joined_visible_end( $left, $right ) {
		$left  = (int) $left;
		$right = (int) $right;
		if ( 0 === $left || 0 === $right ) {
			return 0;
		}

		return $left > $right ? $left : $right;
	}

	/**
	 * @param mixed $amount Price.
	 * @return string Escaped HTML.
	 */
	private function price_html( $amount ) {
		if ( ! is_numeric( $amount ) ) {
			return esc_html( '—' );
		}

		if ( function_exists( 'wc_price' ) ) {
			return wp_kses_post( wc_price( (float) $amount ) );
		}

		return esc_html( number_format_i18n( (float) $amount, 2 ) );
	}

	/**
	 * @param mixed $is_sale 1, 0, or null when the source did not say.
	 * @return string
	 */
	private function sale_label( $is_sale ) {
		if ( null === $is_sale || '' === $is_sale ) {
			return '—';
		}

		return 1 === (int) $is_sale ? __( 'da', 'mjdd-sidrena-cijena' ) : __( 'ne', 'mjdd-sidrena-cijena' );
	}

	/**
	 * @param int $stamp Unix UTC.
	 * @return string
	 */
	private function format_day( $stamp ) {
		$stamp = (int) $stamp;
		if ( $stamp < 1 ) {
			return '—';
		}

		return wp_date( 'd.m.Y.', $stamp );
	}

	/**
	 * @param int  $stamp Unix UTC. 0 with $open means the interval is current.
	 * @param bool $open  Valid-to of an open row.
	 * @return string
	 */
	private function format_moment( $stamp, $open ) {
		$stamp = (int) $stamp;
		if ( $stamp < 1 ) {
			return $open ? __( 'sada', 'mjdd-sidrena-cijena' ) : '—';
		}

		return wp_date( 'd.m.Y. H:i', $stamp );
	}
}
