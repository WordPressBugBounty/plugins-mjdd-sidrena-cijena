<?php
/**
 * WordPress dashboard widget: compliance snapshot and optional newsletter.
 *
 * Native postbox (collapsible, hideable in Screen Options). Counts are cached
 * for 10 minutes. The newsletter e-mail is sent only after an explicit consent
 * tick, and only to hello@mjdd.hr.
 *
 * @package Sidrena_Cijena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard widget "MJDD Sidrena cijena".
 */
class Sidrena_Cijena_Dashboard_Widget {

	const WIDGET_ID = 'sidrena_cijena_dashboard';

	const COUNTS_TRANSIENT = 'sidrena_cijena_dash_counts';

	const NEWSLETTER_OPTION = 'sidrena_cijena_newsletter';

	const DISMISS_OPTION = 'sidrena_cijena_newsletter_dismissed';

	const NONCE = 'sidrena_cijena_dashboard';

	const NONCE_FIELD = 'sidrena_dw_nonce';

	const AJAX_SUBSCRIBE = 'sidrena_cijena_newsletter_subscribe';

	const AJAX_DISMISS = 'sidrena_cijena_newsletter_dismiss';

	const MAIL_TO = 'hello@mjdd.hr';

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
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX_SUBSCRIBE, array( $this, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_' . self::AJAX_DISMISS, array( $this, 'ajax_dismiss' ) );
	}

	/**
	 * Register the native dashboard postbox for shop managers.
	 */
	public function register() {
		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			$this->widget_title(),
			array( $this, 'render' ),
			null,
			null,
			'normal',
			'high'
		);
	}

	/**
	 * Postbox title: official plugin icon plus the translatable name.
	 *
	 * Markup is static. WordPress prints the dashboard widget title as HTML.
	 *
	 * @return string
	 */
	private function widget_title() {
		$src   = SIDRENA_CIJENA_URL . 'assets/images/icon.png';
		$mark  = '<span class="sidrena-dw-mark">';
		$mark .= '<img src="' . esc_url( $src ) . '" alt="' . esc_attr__( 'MJDD Sidrena cijena', 'mjdd-sidrena-cijena' ) . '" width="20" height="20" />';
		$mark .= '</span>';

		return $mark . esc_html__( 'MJDD Sidrena cijena', 'mjdd-sidrena-cijena' );
	}

	/**
	 * Styles and script on the dashboard only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		if ( 'index.php' !== $hook || ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		wp_enqueue_style(
			'sidrena-dashboard-widget',
			SIDRENA_CIJENA_URL . 'assets/css/dashboard-widget.css',
			array(),
			SIDRENA_CIJENA_VERSION
		);

		wp_enqueue_script(
			'sidrena-dashboard-widget',
			SIDRENA_CIJENA_URL . 'assets/js/dashboard-widget.js',
			array(),
			SIDRENA_CIJENA_VERSION,
			true
		);

		wp_localize_script(
			'sidrena-dashboard-widget',
			'sidrenaDashWidget',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( self::NONCE ),
				'nonceName'       => self::NONCE_FIELD,
				'subscribeAction' => self::AJAX_SUBSCRIBE,
				'dismissAction'   => self::AJAX_DISMISS,
				'i18n'            => array(
					'consent' => __( 'Prijava zahtijeva privolu.', 'mjdd-sidrena-cijena' ),
					'email'   => __( 'Unesite ispravnu e-mail adresu.', 'mjdd-sidrena-cijena' ),
					'error'   => __( 'Prijava nije poslana. Pokušajte ponovno.', 'mjdd-sidrena-cijena' ),
					'sending' => __( 'Šaljem…', 'mjdd-sidrena-cijena' ),
				),
			)
		);
	}

	/**
	 * Widget body. The postbox chrome (title, collapse, Screen Options) is WordPress.
	 */
	public function render() {
		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			return;
		}

		$counts = $this->counts();
		$woo    = Sidrena_Cijena_Plugin::woocommerce_active();

		echo '<div class="sidrena-dw">';
		echo '<p class="sidrena-dw-label">' . esc_html__( 'Stanje usklađenosti', 'mjdd-sidrena-cijena' ) . '</p>';
		echo '<div class="sidrena-dw-rows">';
		$this->render_price_row( $counts );
		$this->render_cjenik_row( $counts );
		if ( $woo ) {
			$this->render_history_row( $counts );
		}
		echo '</div>';

		echo '<p class="sidrena-dw-actions">';
		echo '<a class="sidrena-dw-link" href="' . esc_url( $this->tab_url( 'proizvodi' ) ) . '">';
		echo esc_html__( 'Provjeri proizvode', 'mjdd-sidrena-cijena' );
		echo ' <span class="sidrena-dw-link-arrow" aria-hidden="true">→</span></a>';
		echo '</p>';

		$this->render_newsletter();
		$this->render_footer();
		echo '</div>';
	}

	/**
	 * Subscribe. Nothing is stored or sent without consent and a valid address.
	 */
	public function ajax_subscribe() {
		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nemate ovlasti.', 'mjdd-sidrena-cijena' ) ), 403 );
		}

		check_ajax_referer( self::NONCE, self::NONCE_FIELD );

		if ( null !== $this->newsletter_signup() ) {
			wp_send_json_success( array( 'message' => $this->thanks_text() ) );
		}

		$consent = isset( $_POST['consent'] ) ? sanitize_text_field( wp_unslash( $_POST['consent'] ) ) : '';
		if ( '1' !== $consent ) {
			wp_send_json_error( array( 'message' => __( 'Prijava zahtijeva privolu.', 'mjdd-sidrena-cijena' ) ) );
		}

		$raw   = isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : '';
		$email = sanitize_email( is_string( $raw ) ? $raw : '' );
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Unesite ispravnu e-mail adresu.', 'mjdd-sidrena-cijena' ) ) );
		}

		$sent = false;
		try {
			$sent = wp_mail(
				self::MAIL_TO,
				'Nova prijava na newsletter (MJDD Sidrena cijena)',
				$this->newsletter_body( $email ),
				array( 'Content-Type: text/plain; charset=UTF-8' )
			);
		} catch ( Throwable $exception ) {
			Sidrena_Cijena_Plugin::log_exception( $exception );
			$sent = false;
		}

		if ( ! $sent ) {
			wp_send_json_error(
				array(
					'message' => __( 'E-mail nije poslan. Prijava nije spremljena.', 'mjdd-sidrena-cijena' ),
				)
			);
		}

		update_option(
			self::NEWSLETTER_OPTION,
			array(
				'email' => $email,
				'time'  => time(),
			),
			false
		);

		wp_send_json_success( array( 'message' => $this->thanks_text() ) );
	}

	/**
	 * Hide the newsletter block on later loads. Does not subscribe.
	 */
	public function ajax_dismiss() {
		if ( ! Sidrena_Cijena_Plugin::current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nemate ovlasti.', 'mjdd-sidrena-cijena' ) ), 403 );
		}

		check_ajax_referer( self::NONCE, self::NONCE_FIELD );

		update_option( self::DISMISS_OPTION, time(), false );

		wp_send_json_success();
	}

	/**
	 * Cached compliance numbers. Newsletter state is not cached.
	 *
	 * @return array{with:int,without:int,generated:int,days:int,ready:int,started:bool,woo:int}
	 */
	private function counts() {
		$woo    = Sidrena_Cijena_Plugin::woocommerce_active() ? 1 : 0;
		$cached = get_transient( self::COUNTS_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['with'], $cached['without'], $cached['generated'], $cached['days'], $cached['ready'], $cached['started'], $cached['woo'] ) && (int) $cached['woo'] === $woo ) {
			return array(
				'with'      => (int) $cached['with'],
				'without'   => (int) $cached['without'],
				'generated' => (int) $cached['generated'],
				'days'      => (int) $cached['days'],
				'ready'     => (int) $cached['ready'],
				'started'   => ! empty( $cached['started'] ),
				'woo'       => $woo,
			);
		}

		$prices  = $this->price_counts();
		$history = $woo ? $this->history_snapshot() : array(
			'days'    => 0,
			'ready'   => 0,
			'started' => false,
		);

		$data = array(
			'with'      => $prices['with'],
			'without'   => $prices['without'],
			'generated' => $this->cjenik_stamp(),
			'days'      => $history['days'],
			'ready'     => $history['ready'],
			'started'   => ! empty( $history['started'] ),
			'woo'       => $woo,
		);

		set_transient( self::COUNTS_TRANSIENT, $data, 10 * MINUTE_IN_SECONDS );

		return $data;
	}

	/**
	 * Products that have a sidrena price, and products that still do not.
	 *
	 * WooCommerce: eligible products and variations with `_sidrena_cijena`
	 * (same set as the fill/status counter). Standalone: catalog rows.
	 *
	 * @return array{with:int,without:int}
	 */
	private function price_counts() {
		if ( Sidrena_Cijena_Plugin::woocommerce_active() && class_exists( 'Sidrena_Cijena_Activator', false ) ) {
			$stats = Sidrena_Cijena_Activator::catalog_stats();

			return array(
				'with'    => isset( $stats['filled'] ) ? (int) $stats['filled'] : 0,
				'without' => isset( $stats['missing'] ) ? (int) $stats['missing'] : 0,
			);
		}

		$with    = 0;
		$without = 0;
		if ( class_exists( 'Sidrena_Cijena_Catalog', false ) ) {
			foreach ( Sidrena_Cijena_Catalog::instance()->all() as $row ) {
				$price = ( is_array( $row ) && isset( $row['sidrena_cijena'] ) ) ? trim( (string) $row['sidrena_cijena'] ) : '';
				if ( '' === $price ) {
					++$without;
				} else {
					++$with;
				}
			}
		}

		return array(
			'with'    => $with,
			'without' => $without,
		);
	}

	/**
	 * Oldest history row, in whole days, capped at 30, plus products that reach 30 days.
	 *
	 * @return array{days:int,ready:int,started:bool}
	 */
	private function history_snapshot() {
		$empty = array(
			'days'    => 0,
			'ready'   => 0,
			'started' => false,
		);

		if ( ! class_exists( 'Sidrena_Cijena_History', false ) ) {
			return $empty;
		}

		global $wpdb;

		$table = Sidrena_Cijena_History::table_name();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found !== $table ) {
			return $empty;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is the plugin history table.
		$oldest  = $wpdb->get_var( "SELECT MIN(valid_from) FROM {$table} WHERE valid_from > 0" );
		$days    = 0;
		$started = false;
		if ( null !== $oldest && '' !== $oldest && (int) $oldest > 0 ) {
			$started = true;
			$age     = time() - (int) $oldest;
			if ( $age > 0 ) {
				$days = (int) floor( $age / DAY_IN_SECONDS );
			}
		}
		if ( $days > 30 ) {
			$days = 30;
		}

		$ready = 0;
		if ( class_exists( 'Sidrena_Cijena_History_Import', false ) ) {
			$stats = Sidrena_Cijena_History_Import::instance()->stats();
			$ready = isset( $stats['coverage_30d'] ) ? (int) $stats['coverage_30d'] : 0;
		}

		return array(
			'days'    => $days,
			'ready'   => $ready,
			'started' => $started,
		);
	}

	/**
	 * Unix time of the last stored public cjenik publish, or 0.
	 *
	 * @return int
	 */
	private function cjenik_stamp() {
		if ( ! class_exists( 'Sidrena_Cijena_Export', false ) ) {
			return 0;
		}

		$meta = Sidrena_Cijena_Export::instance()->get_public_meta();
		if ( ! is_array( $meta ) || empty( $meta['generated'] ) ) {
			return 0;
		}

		return (int) $meta['generated'];
	}

	/**
	 * Daily regeneration is on and the last success is older than 26 hours.
	 *
	 * @param int $stamp Unix time.
	 * @return bool
	 */
	private function cjenik_is_stale( $stamp ) {
		$stamp = (int) $stamp;
		if ( $stamp < 1 || ! class_exists( 'Sidrena_Cijena_Settings', false ) ) {
			return false;
		}

		if ( 'yes' !== Sidrena_Cijena_Settings::instance()->get( 'daily_xml' ) ) {
			return false;
		}

		return ( time() - $stamp ) > ( DAY_IN_SECONDS + 2 * HOUR_IN_SECONDS );
	}

	/**
	 * @param array{with:int,without:int} $counts Counts.
	 */
	private function render_price_row( $counts ) {
		$with    = (int) $counts['with'];
		$without = (int) $counts['without'];

		if ( $with < 1 && $without < 1 ) {
			$tone = 'info';
			$pill = __( 'Nema', 'mjdd-sidrena-cijena' );
			$icon = 'warn';
		} elseif ( $without > 0 ) {
			$tone = 'warn';
			$pill = sprintf(
				/* translators: %s: products still missing a sidrena price */
				__( '%s bez', 'mjdd-sidrena-cijena' ),
				number_format_i18n( $without )
			);
			$icon = 'warn';
		} else {
			$tone = 'ok';
			$pill = __( 'U redu', 'mjdd-sidrena-cijena' );
			$icon = 'ok';
		}

		$this->row_open( $icon, $tone );
		echo '<div class="sidrena-dw-head">';
		echo '<div class="sidrena-dw-title">' . esc_html__( 'Bazna cijena', 'mjdd-sidrena-cijena' ) . '</div>';
		echo '<span class="sidrena-dw-pill sidrena-dw-pill-' . esc_attr( $tone ) . '">' . esc_html( $pill ) . '</span>';
		echo '</div>';
		echo '<div class="sidrena-dw-meta">';
		$this->render_price_meta( $with, $without );
		echo '</div>';
		$this->row_close();
	}

	/**
	 * @param int $with    Products with a sidrena price.
	 * @param int $without Products without one.
	 */
	private function render_price_meta( $with, $without ) {
		if ( $with < 1 && $without < 1 ) {
			echo esc_html__( 'Nema proizvoda za provjeru.', 'mjdd-sidrena-cijena' );
			return;
		}

		if ( $without < 1 ) {
			echo esc_html(
				sprintf(
					/* translators: %s: product count */
					__( 'Svi proizvodi imaju baznu cijenu (%s).', 'mjdd-sidrena-cijena' ),
					number_format_i18n( $with )
				)
			);
			return;
		}

		if ( $with < 1 ) {
			echo esc_html(
				sprintf(
					/* translators: %s: product count */
					__( '%s proizvoda još nema baznu cijenu.', 'mjdd-sidrena-cijena' ),
					number_format_i18n( $without )
				)
			);
			return;
		}

		$with_html    = '<strong>' . esc_html( number_format_i18n( $with ) ) . '</strong>';
		$without_html = '<strong>' . esc_html( number_format_i18n( $without ) ) . '</strong>';
		echo wp_kses(
			sprintf(
				/* translators: 1: count with a sidrena price, 2: count without */
				__( '%1$s proizvoda ima baznu cijenu, %2$s su još bez nje.', 'mjdd-sidrena-cijena' ),
				$with_html,
				$without_html
			),
			array(
				'strong' => array(),
			)
		);
	}

	/**
	 * @param array{generated:int} $counts Counts.
	 */
	private function render_cjenik_row( $counts ) {
		$stamp = isset( $counts['generated'] ) ? (int) $counts['generated'] : 0;
		if ( $stamp < 1 ) {
			$tone = 'warn';
			$pill = __( 'Nije objavljen', 'mjdd-sidrena-cijena' );
			$icon = 'warn';
		} elseif ( $this->cjenik_is_stale( $stamp ) ) {
			$tone = 'warn';
			$pill = __( 'Zastarjelo', 'mjdd-sidrena-cijena' );
			$icon = 'warn';
		} else {
			$tone = 'ok';
			$pill = __( 'Objavljen', 'mjdd-sidrena-cijena' );
			$icon = 'ok';
		}

		$this->row_open( $icon, $tone );
		echo '<div class="sidrena-dw-head">';
		echo '<div class="sidrena-dw-title">' . esc_html__( 'Javni cjenik', 'mjdd-sidrena-cijena' ) . '</div>';
		echo '<span class="sidrena-dw-pill sidrena-dw-pill-' . esc_attr( $tone ) . '">' . esc_html( $pill ) . '</span>';
		echo '</div>';
		echo '<div class="sidrena-dw-meta">' . esc_html( $this->published_text( $stamp ) ) . '</div>';
		$this->row_close();
	}

	/**
	 * @param int $stamp Unix time, or 0.
	 * @return string
	 */
	private function published_text( $stamp ) {
		$stamp = (int) $stamp;
		if ( $stamp < 1 ) {
			return __( 'Javni cjenik nije objavljen.', 'mjdd-sidrena-cijena' );
		}

		$zone = wp_timezone();
		$when = new DateTime( '@' . $stamp );
		$when->setTimezone( $zone );
		$now  = new DateTime( 'now', $zone );
		$time = wp_date( get_option( 'time_format' ), $stamp );

		if ( $when->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
			return sprintf(
				/* translators: %s: time in the site timezone */
				__( 'Objavljen danas u %s.', 'mjdd-sidrena-cijena' ),
				$time
			);
		}

		$yesterday = clone $now;
		$yesterday->modify( '-1 day' );
		if ( $when->format( 'Y-m-d' ) === $yesterday->format( 'Y-m-d' ) ) {
			return sprintf(
				/* translators: %s: time in the site timezone */
				__( 'Objavljen jučer u %s.', 'mjdd-sidrena-cijena' ),
				$time
			);
		}

		return sprintf(
			/* translators: %s: date and time in the site timezone */
			__( 'Objavljen %s.', 'mjdd-sidrena-cijena' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp )
		);
	}

	/**
	 * @param array{days:int,ready:int,started:bool} $counts Counts.
	 */
	private function render_history_row( $counts ) {
		$days    = isset( $counts['days'] ) ? (int) $counts['days'] : 0;
		$ready   = isset( $counts['ready'] ) ? (int) $counts['ready'] : 0;
		$started = ! empty( $counts['started'] );
		if ( $days < 0 ) {
			$days = 0;
		}
		if ( $days > 30 ) {
			$days = 30;
		}

		if ( $days >= 30 ) {
			$tone = 'ok';
			$icon = 'ok';
		} elseif ( ! $started ) {
			$tone = 'warn';
			$icon = 'warn';
		} else {
			$tone = 'info';
			$icon = 'clock';
		}

		$pill = sprintf(
			/* translators: 1: days recorded, 2: 30 */
			__( '%1$s / %2$s dana', 'mjdd-sidrena-cijena' ),
			number_format_i18n( $days ),
			number_format_i18n( 30 )
		);
		$percent = (int) round( ( $days * 100 ) / 30 );
		if ( $percent > 100 ) {
			$percent = 100;
		}
		if ( $percent < 0 ) {
			$percent = 0;
		}

		$label = sprintf(
			/* translators: 1: days recorded, 2: 30 */
			__( 'Povijest cijena: %1$s od %2$s dana', 'mjdd-sidrena-cijena' ),
			number_format_i18n( $days ),
			number_format_i18n( 30 )
		);

		$this->row_open( $icon, $tone );
		echo '<div class="sidrena-dw-head">';
		echo '<div class="sidrena-dw-title">' . esc_html__( 'Najniža cijena u 30 dana', 'mjdd-sidrena-cijena' ) . '</div>';
		echo '<span class="sidrena-dw-pill sidrena-dw-pill-' . esc_attr( $tone ) . '">' . esc_html( $pill ) . '</span>';
		echo '</div>';
		echo '<div class="sidrena-dw-meta">' . esc_html( $this->history_meta( $days, $ready, $started ) ) . '</div>';
		echo '<div class="sidrena-dw-progress">';
		echo '<div class="sidrena-dw-bar" role="progressbar" aria-valuemin="0" aria-valuemax="30" aria-valuenow="' . esc_attr( (string) $days ) . '" aria-label="' . esc_attr( $label ) . '">';
		echo '<div class="sidrena-dw-bar-fill" style="width:' . esc_attr( (string) $percent ) . '%"></div>';
		echo '</div>';
		echo '<div class="sidrena-dw-bar-caption">';
		echo '<span>' . esc_html( $this->history_caption( $days, $started ) ) . '</span>';
		echo '<span>' . esc_html(
			sprintf(
				/* translators: 1: days recorded, 2: 30 */
				__( '%1$s od %2$s dana', 'mjdd-sidrena-cijena' ),
				number_format_i18n( $days ),
				number_format_i18n( 30 )
			)
		) . '</span>';
		echo '</div></div>';
		echo '<p class="sidrena-dw-row-link">';
		echo '<a class="sidrena-dw-link" href="' . esc_url( $this->tab_url( 'najniza' ) ) . '">';
		echo esc_html__( 'Najniža cijena (30 dana)', 'mjdd-sidrena-cijena' );
		echo ' <span class="sidrena-dw-link-arrow" aria-hidden="true">→</span></a>';
		echo '</p>';
		$this->row_close();
	}

	/**
	 * @param int  $days    Coverage age, 0–30.
	 * @param int  $ready   Products whose history reaches 30 days.
	 * @param bool $started Whether any history row exists.
	 * @return string
	 */
	private function history_meta( $days, $ready, $started ) {
		$ready_text = sprintf(
			/* translators: %s: products whose history reaches back at least 30 days */
			__( 'Proizvoda s poviješću od 30 dana: %s.', 'mjdd-sidrena-cijena' ),
			number_format_i18n( $ready )
		);

		if ( ! $started ) {
			return __( 'Povijest cijena još nije zabilježena.', 'mjdd-sidrena-cijena' ) . ' ' . $ready_text;
		}

		if ( $days >= 30 ) {
			return __( 'Povijest pokriva 30 dana.', 'mjdd-sidrena-cijena' ) . ' ' . $ready_text;
		}

		$left = 30 - (int) $days;

		return sprintf(
			/* translators: %s: days still needed before 30 */
			__( 'Povijest cijena se bilježi. Prikaz najniže cijene bit će spreman za %s dana.', 'mjdd-sidrena-cijena' ),
			number_format_i18n( $left )
		) . ' ' . $ready_text;
	}

	/**
	 * @param int  $days    Coverage age, 0–30.
	 * @param bool $started Whether any history row exists.
	 * @return string
	 */
	private function history_caption( $days, $started ) {
		if ( $days >= 30 ) {
			return __( 'Pokriveno 30 dana', 'mjdd-sidrena-cijena' );
		}
		if ( ! $started ) {
			return __( 'Nema zapisa', 'mjdd-sidrena-cijena' );
		}

		return __( 'Bilježenje u tijeku', 'mjdd-sidrena-cijena' );
	}

	/**
	 * Newsletter form, thank-you, or nothing when dismissed.
	 */
	private function render_newsletter() {
		$signup = $this->newsletter_signup();
		if ( null !== $signup ) {
			echo '<div class="sidrena-dw-news">';
			echo '<p class="sidrena-dw-thanks">' . esc_html( $this->thanks_text() ) . '</p>';
			echo '</div>';
			return;
		}

		if ( $this->newsletter_dismissed() ) {
			return;
		}

		$email = sanitize_email( (string) get_option( 'admin_email' ) );

		echo '<div class="sidrena-dw-news">';
		echo '<h3>' . esc_html__( 'Pretplatite se na MJDD newsletter', 'mjdd-sidrena-cijena' ) . '</h3>';
		echo '<p class="sidrena-dw-lede">' . esc_html__( 'Novosti, savjeti za WooCommerce i zakonske promjene.', 'mjdd-sidrena-cijena' ) . '</p>';
		echo '<form class="sidrena-dw-form" id="sidrena-dw-form" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::AJAX_SUBSCRIBE ) . '" />';
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );
		echo '<div class="sidrena-dw-fields">';
		echo '<label class="screen-reader-text" for="sidrena-dw-email">' . esc_html__( 'E-mail adresa', 'mjdd-sidrena-cijena' ) . '</label>';
		echo '<input id="sidrena-dw-email" type="email" name="email" value="' . esc_attr( $email ) . '" autocomplete="email" required />';
		echo '<button type="submit" class="sidrena-dw-submit">' . esc_html__( 'Pretplati se', 'mjdd-sidrena-cijena' ) . '</button>';
		echo '</div>';
		echo '<label class="sidrena-dw-consent">';
		echo '<input type="checkbox" name="consent" value="1" required />';
		echo '<span>' . esc_html__( 'Slažem se da MJDD obrađuje moju e-mail adresu radi slanja newslettera.', 'mjdd-sidrena-cijena' );
		echo ' <a href="' . esc_url( 'https://mjdd.hr/pravila-privatnosti/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pravila privatnosti', 'mjdd-sidrena-cijena' ) . '</a>';
		echo '</span></label>';
		echo '<p class="sidrena-dw-dismiss-row"><button type="button" class="sidrena-dw-dismiss">' . esc_html__( 'Ne prikazuj više', 'mjdd-sidrena-cijena' ) . '</button></p>';
		echo '<p class="sidrena-dw-notice" hidden role="alert"></p>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Logo, MJDD link, and the review link.
	 */
	private function render_footer() {
		$logo = SIDRENA_CIJENA_URL . 'assets/images/mjdd-logo-black.webp';

		echo '<div class="sidrena-dw-footer">';
		echo '<div class="sidrena-dw-brand">';
		echo '<img class="sidrena-dw-logo" src="' . esc_url( $logo ) . '" alt="MJDD" width="68" height="18" />';
		echo '<p class="sidrena-dw-help">MJDD · <a href="' . esc_url( 'https://mjdd.hr' ) . '" target="_blank" rel="noopener noreferrer">mjdd.hr</a></p>';
		echo '</div>';
		echo '<a class="sidrena-dw-rate" href="' . esc_url( 'https://wordpress.org/support/plugin/mjdd-sidrena-cijena/reviews/#new-post' ) . '" target="_blank" rel="noopener noreferrer">';
		echo esc_html__( 'Ocijeni plugin', 'mjdd-sidrena-cijena' );
		echo ' <span class="sidrena-dw-star" aria-hidden="true">★</span></a>';
		echo '</div>';
	}

	/**
	 * @param string $icon warn|ok|clock.
	 * @param string $tone warn|ok|info.
	 */
	private function row_open( $icon, $tone ) {
		echo '<div class="sidrena-dw-row">';
		echo '<div class="sidrena-dw-icon sidrena-dw-icon-' . esc_attr( $tone ) . '" aria-hidden="true">';
		$this->icon( $icon );
		echo '</div>';
		echo '<div class="sidrena-dw-body">';
	}

	/**
	 * Close one compliance row.
	 */
	private function row_close() {
		echo '</div></div>';
	}

	/**
	 * Static icon. Not user input.
	 *
	 * @param string $name warn|ok|clock.
	 */
	private function icon( $name ) {
		$icons = array(
			'warn'  => '<svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M8 2.4L14.2 13H1.8L8 2.4Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M8 6.4v3.2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><circle cx="8" cy="11.4" r="0.7" fill="currentColor"/></svg>',
			'ok'    => '<svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.1" stroke="currentColor" stroke-width="1.4"/><path d="M5.2 8.2l1.9 1.9 3.7-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
			'clock' => '<svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.1" stroke="currentColor" stroke-width="1.4"/><path d="M8 4.8v4.1l2.6 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		);

		if ( ! isset( $icons[ $name ] ) ) {
			return;
		}

		echo $icons[ $name ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG, no user data.
	}

	/**
	 * @param string $tab Settings tab slug.
	 * @return string
	 */
	private function tab_url( $tab ) {
		return add_query_arg(
			array(
				'page' => 'sidrena-cijena',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Stored sign-up, or null.
	 *
	 * @return array{email:string,time:int}|null
	 */
	private function newsletter_signup() {
		$stored = get_option( self::NEWSLETTER_OPTION, array() );
		if ( ! is_array( $stored ) || empty( $stored['email'] ) ) {
			return null;
		}

		$email = sanitize_email( (string) $stored['email'] );
		if ( ! is_email( $email ) ) {
			return null;
		}

		return array(
			'email' => $email,
			'time'  => isset( $stored['time'] ) ? (int) $stored['time'] : 0,
		);
	}

	/**
	 * @return bool
	 */
	private function newsletter_dismissed() {
		$value = get_option( self::DISMISS_OPTION, '' );

		return '' !== (string) $value && '0' !== (string) $value;
	}

	/**
	 * @return string
	 */
	private function thanks_text() {
		return __( 'Hvala. Prijava na newsletter je zaprimljena.', 'mjdd-sidrena-cijena' );
	}

	/**
	 * Plain-text body. No other fields.
	 *
	 * @param string $email Subscriber address.
	 * @return string
	 */
	private function newsletter_body( $email ) {
		$name = str_replace( array( "\r", "\n" ), ' ', sanitize_text_field( get_bloginfo( 'name' ) ) );
		$url  = esc_url_raw( home_url( '/' ) );

		$lines = array(
			'E-mail: ' . $email,
			'URL: ' . $url,
			'Naziv: ' . $name,
			'Datum: ' . wp_date( 'Y-m-d H:i:s' ),
			'Verzija: ' . SIDRENA_CIJENA_VERSION,
			'Privola: da',
		);

		return implode( "\n", $lines );
	}
}
