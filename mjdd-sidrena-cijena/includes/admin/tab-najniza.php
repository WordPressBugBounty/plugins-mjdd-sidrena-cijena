<?php
/**
 * Najniža cijena (30 dana) tab. Included from Sidrena_Cijena_Admin.
 *
 * @package Sidrena_Cijena
 *
 * @var array<string, mixed> $najniza Panel payload.
 */

defined( 'ABSPATH' ) || exit;

$settings = $najniza['settings'];
$blocked  = isset( $_GET['najniza_blocked'] ) && '1' === $_GET['najniza_blocked']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$attest_price = isset( $_GET['attest'] ) && 'price' === $_GET['attest']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="sidrena-cijena-callout">
	<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
	<p>
		<?php echo esc_html__( 'Sigurne zadane odluke, dok tumačenje nije potvrđeno (provjeriti s pravnikom/inspekcijom): neoznačeno sniženje redovne cijene otvara epizodu od 30 dana; dodatno sniženje unutar akcije pomiče referencu na novi korak, a rasprodaja i sezonsko sniženje drže prvu; proizvod u ponudi kraće od 30 dana ne dobiva iznos; precrtana cijena i postotak ostaju WooCommerceovi dok se usklađivanje ne uključi. Kuponi za sve kupce nisu u opsegu. E-pošta nema ovaj redak.', 'mjdd-sidrena-cijena' ); ?>
	</p>
</div>

<?php if ( $blocked ) : ?>
	<div class="notice notice-warning"><p><?php echo esc_html__( 'Prikaz još nije uključen. Pričekajte da početno bilježenje završi i da barem jedan proizvod ima pokrivenost od 30 dana.', 'mjdd-sidrena-cijena' ); ?></p></div>
<?php endif; ?>
<?php if ( $attest_price ) : ?>
	<div class="notice notice-warning"><p><?php echo esc_html__( 'Potvrda nije spremljena. Upišite cijenu veću od nule. Vrijedi samo za trenutni početak sniženja.', 'mjdd-sidrena-cijena' ); ?></p></div>
<?php endif; ?>

<section class="sidrena-cijena-card">
	<div class="sidrena-cijena-card__head">
		<h2><?php echo esc_html__( 'Postavke', 'mjdd-sidrena-cijena' ); ?></h2>
		<p><?php echo esc_html__( 'Bilježenje je uključeno, a prikaz na trgovini isključen, dok ga sami ne uključite.', 'mjdd-sidrena-cijena' ); ?></p>
	</div>

	<form method="post" action="<?php echo esc_url( $this->get_settings_tab_url( 'najniza' ) ); ?>">
		<?php wp_nonce_field( 'sidrena_najniza_save', 'sidrena_najniza_nonce' ); ?>
		<input type="hidden" name="sidrena_najniza_action" value="save_settings" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Bilježenje povijesti', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<?php
					$this->render_toggle(
						'sidrena_najniza_record',
						'sidrena_najniza_record',
						$settings->is_recording(),
						__( 'Bilježi promjene cijene', 'mjdd-sidrena-cijena' )
					);
					?>
					<p class="description"><?php echo esc_html__( 'Isključeno zaustavlja nove zapise. Postojeća povijest ostaje.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Prikaz na trgovini', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<?php
					$this->render_toggle(
						'sidrena_najniza_display',
						'sidrena_najniza_display',
						$settings->is_display_enabled(),
						__( 'Prikaži najnižu cijenu u zadnjih 30 dana', 'mjdd-sidrena-cijena' )
					);
					?>
					<p class="description"><?php echo esc_html__( 'Dok je isključeno, izlog se ne mijenja. Redak se ispisuje samo kad je referenca izračunata, potvrđena ili je riječ o brzo kvarljivoj robi.', 'mjdd-sidrena-cijena' ); ?></p>
					<p class="description"><?php echo esc_html__( 'Isti prekidač je i u kartici Postavke.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Neoznačeno sniženje', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<?php
					$this->render_toggle(
						'sidrena_najniza_unmarked_drops',
						'sidrena_najniza_unmarked_drops',
						'yes' === $settings->get( 'unmarked_drops' ),
						__( 'Sniženje redovne cijene bez Woo akcije otvara epizodu', 'mjdd-sidrena-cijena' )
					);
					?>
					<p class="description"><?php echo esc_html__( 'Epizoda traje 30 dana. Provjeriti s pravnikom/inspekcijom.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Mjesta prikaza', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<?php
					$this->render_toggle(
						'sidrena_najniza_place_single',
						'sidrena_najniza_place_single',
						$settings->place_enabled( 'single' ),
						__( 'Stranica proizvoda', 'mjdd-sidrena-cijena' )
					);
					$this->render_toggle(
						'sidrena_najniza_place_loop',
						'sidrena_najniza_place_loop',
						$settings->place_enabled( 'loop' ),
						__( 'Lista proizvoda', 'mjdd-sidrena-cijena' )
					);
					$this->render_toggle(
						'sidrena_najniza_place_blocks',
						'sidrena_najniza_place_blocks',
						$settings->place_enabled( 'blocks' ),
						__( 'Woo blokovi', 'mjdd-sidrena-cijena' )
					);
					$this->render_toggle(
						'sidrena_najniza_place_cart',
						'sidrena_najniza_place_cart',
						$settings->place_enabled( 'cart' ),
						__( 'Redak u košarici', 'mjdd-sidrena-cijena' )
					);
					?>
					<p class="description"><?php echo esc_html__( 'Košarica je zadano isključena. E-pošta ostaje bez retka.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sidrena_najniza_label"><?php echo esc_html__( 'Natpis', 'mjdd-sidrena-cijena' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="sidrena_najniza_label" name="sidrena_najniza_label" value="<?php echo esc_attr( (string) $settings->get( 'label' ) ); ?>" />
					<p class="description"><?php echo esc_html__( 'Zadano: Najniža cijena u zadnjih 30 dana:', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Redoslijed', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<fieldset class="sidrena-cijena-choices">
						<label class="sidrena-cijena-choice">
							<input type="radio" name="sidrena_najniza_order" value="after_bazna" <?php checked( (string) $settings->get( 'order' ), 'after_bazna' ); ?> />
							<span><?php echo esc_html__( 'Iza bazne cijene', 'mjdd-sidrena-cijena' ); ?></span>
						</label>
						<label class="sidrena-cijena-choice">
							<input type="radio" name="sidrena_najniza_order" value="before_bazna" <?php checked( (string) $settings->get( 'order' ), 'before_bazna' ); ?> />
							<span><?php echo esc_html__( 'Ispred bazne cijene', 'mjdd-sidrena-cijena' ); ?></span>
						</label>
					</fieldset>
					<p class="description"><?php echo esc_html__( 'Na izlogu: aktualna cijena, zatim bazna, zatim najniža — ili najniža ispred bazne.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Precrtana cijena', 'mjdd-sidrena-cijena' ); ?></th>
				<td>
					<?php
					$this->render_toggle(
						'sidrena_najniza_align_strike',
						'sidrena_najniza_align_strike',
						'yes' === $settings->get( 'align_strike' ),
						__( 'Uskladi precrtanu cijenu i postotak s referencom', 'mjdd-sidrena-cijena' )
					);
					?>
					<p class="description"><?php echo esc_html__( 'Preporučeno uključiti. Zamjenjuje precrtanu redovnu cijenu referentnom i računa postotak od nje. Zadano isključeno, pa nadogradnja ne mijenja izlog. Provjeriti s pravnikom/inspekcijom.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sidrena_najniza_keep_days"><?php echo esc_html__( 'Čuvanje povijesti (dani)', 'mjdd-sidrena-cijena' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="sidrena_najniza_keep_days" name="sidrena_najniza_keep_days" min="<?php echo esc_attr( (string) Sidrena_Cijena_Lowest_Settings::MIN_KEEP_DAYS ); ?>" step="1" value="<?php echo esc_attr( (string) $settings->keep_days() ); ?>" />
					<p class="description"><?php echo esc_html__( 'Najmanje 60 dana. Zadano je 400.', 'mjdd-sidrena-cijena' ); ?></p>
				</td>
			</tr>
		</table>

		<?php $this->render_save_button( __( 'Spremi postavke', 'mjdd-sidrena-cijena' ) ); ?>
	</form>
</section>

<section class="sidrena-cijena-card">
	<div class="sidrena-cijena-card__head">
		<h2><?php echo esc_html__( 'Spremnost', 'mjdd-sidrena-cijena' ); ?></h2>
		<p><?php echo esc_html__( 'Prikaz na izlogu ima smisla kad povijest pokriva 30 dana. Inače se redak ne ispisuje.', 'mjdd-sidrena-cijena' ); ?></p>
	</div>

	<div class="sidrena-najniza-admin__stats">
		<div class="sidrena-najniza-admin__stat">
			<strong><?php echo esc_html( (string) (int) $najniza['products'] ); ?></strong>
			<span><?php echo esc_html__( 'Proizvoda u povijesti', 'mjdd-sidrena-cijena' ); ?></span>
		</div>
		<div class="sidrena-najniza-admin__stat">
			<strong><?php echo esc_html( (string) (int) $najniza['percent'] ); ?>%</strong>
			<span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: products with 30 days of history, 2: products in history */
						__( 'Pokrivenost ≥ 30 dana (%1$d od %2$d)', 'mjdd-sidrena-cijena' ),
						(int) $najniza['covered'],
						(int) $najniza['products']
					)
				);
				?>
			</span>
		</div>
		<div class="sidrena-najniza-admin__stat">
			<strong><?php echo esc_html( (string) (int) $najniza['reduced'] ); ?></strong>
			<span><?php echo esc_html__( 'Trenutno sniženo', 'mjdd-sidrena-cijena' ); ?></span>
		</div>
		<div class="sidrena-najniza-admin__stat">
			<strong><?php echo esc_html( (string) (int) $najniza['missing'] ); ?></strong>
			<span><?php echo esc_html__( 'Sniženo bez dokazive reference', 'mjdd-sidrena-cijena' ); ?></span>
		</div>
	</div>

	<?php if ( '' !== $najniza['scan_note'] ) : ?>
		<p class="description"><?php echo esc_html( $najniza['scan_note'] ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $najniza['warnings'] ) ) : ?>
		<ul class="sidrena-najniza-admin__warnings">
			<?php foreach ( $najniza['warnings'] as $warning ) : ?>
				<li><?php echo esc_html( $warning ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="description"><?php echo esc_html__( 'Nema dodatnih upozorenja.', 'mjdd-sidrena-cijena' ); ?></p>
	<?php endif; ?>

	<?php if ( empty( $najniza['rows'] ) ) : ?>
		<p><?php echo esc_html__( 'U pregledanom skupu nema sniženog proizvoda bez dokazive reference.', 'mjdd-sidrena-cijena' ); ?></p>
	<?php else : ?>
		<table class="sidrena-najniza-admin__table">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'Naziv', 'mjdd-sidrena-cijena' ); ?></th>
					<th><?php echo esc_html__( 'Status', 'mjdd-sidrena-cijena' ); ?></th>
					<th><?php echo esc_html__( 'Početak sniženja', 'mjdd-sidrena-cijena' ); ?></th>
					<th><?php echo esc_html__( 'Potvrda', 'mjdd-sidrena-cijena' ); ?></th>
					<th><?php echo esc_html__( 'Uredi', 'mjdd-sidrena-cijena' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $najniza['rows'] as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['name'] ); ?></td>
						<td><?php echo esc_html( $row['status'] ); ?></td>
						<td><?php echo esc_html( $row['start'] ); ?></td>
						<td>
							<form method="post" class="sidrena-najniza-attest" action="<?php echo esc_url( $this->get_settings_tab_url( 'najniza' ) ); ?>">
								<?php wp_nonce_field( 'sidrena_najniza_attest', 'sidrena_najniza_attest_nonce' ); ?>
								<input type="hidden" name="sidrena_najniza_action" value="attest" />
								<input type="hidden" name="sidrena_najniza_product_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
								<label>
									<span class="screen-reader-text"><?php echo esc_html__( 'Cijena', 'mjdd-sidrena-cijena' ); ?></span>
									<input type="text" inputmode="decimal" name="sidrena_najniza_attest_price" placeholder="<?php echo esc_attr__( 'Cijena', 'mjdd-sidrena-cijena' ); ?>" />
								</label>
								<label>
									<span class="screen-reader-text"><?php echo esc_html__( 'Bilješka', 'mjdd-sidrena-cijena' ); ?></span>
									<input type="text" maxlength="300" name="sidrena_najniza_attest_note" placeholder="<?php echo esc_attr__( 'Bilješka', 'mjdd-sidrena-cijena' ); ?>" />
								</label>
								<button type="submit" class="button button-secondary"><?php echo esc_html__( 'Potvrdi referentnu cijenu', 'mjdd-sidrena-cijena' ); ?></button>
							</form>
							<form method="post" class="sidrena-najniza-attest" action="<?php echo esc_url( $this->get_settings_tab_url( 'najniza' ) ); ?>">
								<?php wp_nonce_field( 'sidrena_najniza_attest', 'sidrena_najniza_attest_nonce' ); ?>
								<input type="hidden" name="sidrena_najniza_action" value="revoke" />
								<input type="hidden" name="sidrena_najniza_product_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
								<button type="submit" class="button"><?php echo esc_html__( 'Opozovi', 'mjdd-sidrena-cijena' ); ?></button>
							</form>
						</td>
						<td>
							<?php if ( '' !== $row['edit'] ) : ?>
								<a href="<?php echo esc_url( $row['edit'] ); ?>"><?php echo esc_html__( 'Uredi', 'mjdd-sidrena-cijena' ); ?></a>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( (int) $najniza['missing'] > count( $najniza['rows'] ) ) : ?>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: rows shown, 2: all products missing a reference in the scan */
						__( 'Prikazano %1$d od %2$d.', 'mjdd-sidrena-cijena' ),
						count( $najniza['rows'] ),
						(int) $najniza['missing']
					)
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( ! empty( $najniza['display_on'] ) ) : ?>
		<p><?php echo esc_html__( 'Prikaz na trgovini je uključen.', 'mjdd-sidrena-cijena' ); ?></p>
	<?php elseif ( ! empty( $najniza['ready'] ) ) : ?>
		<form method="post" action="<?php echo esc_url( $this->get_settings_tab_url( 'najniza' ) ); ?>">
			<?php wp_nonce_field( 'sidrena_najniza_save', 'sidrena_najniza_enable_nonce' ); ?>
			<input type="hidden" name="sidrena_najniza_action" value="enable_display" />
			<p class="submit"><button type="submit" class="button button-primary"><?php echo esc_html__( 'Uključi prikaz', 'mjdd-sidrena-cijena' ); ?></button></p>
		</form>
	<?php else : ?>
		<p class="description">
			<?php
			if ( empty( $najniza['seed_done'] ) ) {
				echo esc_html__( 'Početno bilježenje još traje. Gumb Uključi prikaz pojavljuje se kad bilježenje završi i barem jedan proizvod ima pokrivenost od 30 dana.', 'mjdd-sidrena-cijena' );
			} else {
				echo esc_html__( 'Gumb Uključi prikaz pojavljuje se kad barem jedan proizvod ima pokrivenost od 30 dana.', 'mjdd-sidrena-cijena' );
			}
			?>
		</p>
	<?php endif; ?>
</section>

<section class="sidrena-cijena-card">
	<div class="sidrena-cijena-card__head">
		<h2><?php echo esc_html__( 'Uvoz povijesti', 'mjdd-sidrena-cijena' ); ?></h2>
		<p><?php echo esc_html__( 'Uvoz je ponovljiv: isti izvor i isti zapis se ne upisuju dvaput. Probni uvoz ništa ne sprema.', 'mjdd-sidrena-cijena' ); ?></p>
	</div>

	<table class="sidrena-najniza-admin__table">
		<thead>
			<tr>
				<th><?php echo esc_html__( 'Izvor', 'mjdd-sidrena-cijena' ); ?></th>
				<th><?php echo esc_html__( 'Redaka', 'mjdd-sidrena-cijena' ); ?></th>
				<th><?php echo esc_html__( 'Uvoz', 'mjdd-sidrena-cijena' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $najniza['sources'] as $source ) : ?>
				<?php
				$available = ! empty( $source['available'] );
				$rows      = isset( $source['rows'] ) ? (int) $source['rows'] : 0;
				$key       = isset( $source['key'] ) ? (string) $source['key'] : '';
				?>
				<tr>
					<td><?php echo esc_html( isset( $source['label'] ) ? (string) $source['label'] : $key ); ?></td>
					<td><?php echo esc_html( (string) $rows ); ?></td>
					<td>
						<?php if ( ! $available ) : ?>
							<span class="description"><?php echo esc_html__( 'Nije pronađeno', 'mjdd-sidrena-cijena' ); ?></span>
						<?php else : ?>
							<button
								type="button"
								class="button button-secondary sidrena-najniza-admin__import"
								data-source="<?php echo esc_attr( $key ); ?>"
								data-dry="1"
								data-total="<?php echo esc_attr( (string) $rows ); ?>"
								data-available="1"
							><?php echo esc_html__( 'Probni uvoz', 'mjdd-sidrena-cijena' ); ?></button>
							<button
								type="button"
								class="button button-primary sidrena-najniza-admin__import"
								data-source="<?php echo esc_attr( $key ); ?>"
								data-dry="0"
								data-total="<?php echo esc_attr( (string) $rows ); ?>"
								data-available="1"
							><?php echo esc_html__( 'Uvezi', 'mjdd-sidrena-cijena' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<div class="sidrena-cijena-progress" id="sidrena-najniza-import-progress" hidden>
		<div class="sidrena-cijena-progress__track" aria-hidden="true"><div class="sidrena-cijena-progress__bar"></div></div>
		<p class="sidrena-cijena-progress__text"></p>
	</div>
	<div class="sidrena-cijena-import-result sidrena-najniza-admin__result" id="sidrena-najniza-import-result" hidden></div>
</section>
