<?php
/**
 * Plugin Name:       Devisclair — Stalled Quote Follow-Up
 * Description:       Track quotes, see what is stalled and how much money is waiting, and follow up in one click by email or WhatsApp. French and Portuguese templates included. Works with or without WooCommerce.
 * Version:           1.0.1
 * Author:            Filipe Luz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       devisclair
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * Free core principle: genuinely useful, no locked code, no account, no API
 * keys, no tracking, data stays on this site. Pro (separate add-on, not in
 * this file) automates what the free version does manually.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QUOTERELANCE_VERSION', '1.0.1' );
define( 'QUOTERELANCE_OPTION', 'quoterelance_settings' );

/* -------------------------------------------------------------------------
 * Activation / table
 * ---------------------------------------------------------------------- */

register_activation_hook( __FILE__, 'quoterelance_activate' );

function quoterelance_table() {
	global $wpdb;
	return $wpdb->prefix . 'quoterelance_quotes';
}

function quoterelance_activate() {
	global $wpdb;
	$table   = quoterelance_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		client_name VARCHAR(190) NOT NULL DEFAULT '',
		client_email VARCHAR(190) NOT NULL DEFAULT '',
		client_phone VARCHAR(60) NOT NULL DEFAULT '',
		subject VARCHAR(255) NOT NULL DEFAULT '',
		amount DECIMAL(12,2) NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'new',
		notes TEXT NULL,
		created_at DATETIME NOT NULL,
		sent_at DATETIME NULL,
		last_followup_at DATETIME NULL,
		followup_count INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY status (status),
		KEY client_email (client_email)
	) {$charset};";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	if ( false === get_option( QUOTERELANCE_OPTION ) ) {
		add_option( QUOTERELANCE_OPTION, quoterelance_default_settings() );
	}
}

function quoterelance_default_settings() {
	return array(
		'business_name'   => get_bloginfo( 'name' ),
		'from_email'      => get_option( 'admin_email' ),
		'currency'        => '€',
		'stalled_days'    => 3,
		'language'        => 'auto',
		'delete_on_uninstall' => 0,
		'form_consent_text'   => '',
	);
}

function quoterelance_settings() {
	return wp_parse_args( (array) get_option( QUOTERELANCE_OPTION, array() ), quoterelance_default_settings() );
}

/**
 * Chosen plugin language: 'auto' follows WordPress, or fr / pt / en.
 * Applies to the plugin screens and to the default follow-up templates,
 * so a French tradesperson on an English site (or the reverse) is not
 * stuck with the site language.
 */
function quoterelance_chosen_language() {
	$settings = quoterelance_settings();
	$lang     = isset( $settings['language'] ) ? $settings['language'] : 'auto';
	return in_array( $lang, array( 'auto', 'fr', 'pt', 'en' ), true ) ? $lang : 'auto';
}

add_filter( 'plugin_locale', function ( $locale, $domain ) {
	if ( 'devisclair' !== $domain ) {
		return $locale;
	}
	$map = array( 'fr' => 'fr_FR', 'pt' => 'pt_PT', 'en' => 'en_US' );
	$lang = quoterelance_chosen_language();
	return isset( $map[ $lang ] ) ? $map[ $lang ] : $locale;
}, 10, 2 );

add_action( 'init', function () {
	$lang = quoterelance_chosen_language();
	if ( 'auto' === $lang ) {
		load_plugin_textdomain( 'devisclair', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		return;
	}
	// Explicit load: current WordPress loads translations just-in-time from
	// the site locale and ignores the plugin_locale filter, so a chosen
	// language must load its own .mo (or none, for English source strings).
	if ( 'en' === $lang ) {
		global $l10n;
		$l10n['devisclair'] = new NOOP_Translations();
		return;
	}
	$map = array( 'fr' => 'fr_FR', 'pt' => 'pt_PT' );
	// Register under the current locale: the WP translation controller only
	// serves entries loaded for the current locale, whatever file they came from.
	load_textdomain( 'devisclair', plugin_dir_path( __FILE__ ) . 'languages/devisclair-' . $map[ $lang ] . '.mo', determine_locale() );
} );

/* -------------------------------------------------------------------------
 * Statuses & templates (FR/PT written natively, EN fallback)
 * ---------------------------------------------------------------------- */

function quoterelance_statuses() {
	return array(
		'new'      => __( 'New', 'devisclair' ),
		'sent'     => __( 'Sent', 'devisclair' ),
		'noreply'  => __( 'No reply', 'devisclair' ),
		'won'      => __( 'Won', 'devisclair' ),
		'lost'     => __( 'Lost', 'devisclair' ),
	);
}

function quoterelance_lang() {
	$chosen = quoterelance_chosen_language();
	if ( 'auto' !== $chosen ) {
		return $chosen;
	}
	$locale = get_locale();
	if ( 0 === strpos( $locale, 'fr' ) ) {
		return 'fr';
	}
	if ( 0 === strpos( $locale, 'pt' ) ) {
		return 'pt';
	}
	return 'en';
}

/**
 * Free template set. Placeholders: {client} {subject} {amount} {business} {days}
 */
function quoterelance_templates() {
	$all = array(
		'fr' => array(
			'gentle' => array(
				'label'   => 'Relance douce',
				'subject' => 'Votre devis — {subject}',
				'body'    => "Bonjour {client},\n\nJe me permets de revenir vers vous au sujet du devis « {subject} » ({amount}) que je vous ai transmis il y a {days} jours.\n\nAvez-vous eu le temps d'y réfléchir ? Je reste à votre disposition pour toute question ou ajustement.\n\nBien cordialement,\n{business}",
			),
			'deadline' => array(
				'label'   => 'Relance avec délai',
				'subject' => 'Devis {subject} : je bloque le créneau jusqu\'à quand ?',
				'body'    => "Bonjour {client},\n\nSans nouvelles de votre part depuis {days} jours concernant le devis « {subject} » ({amount}), je préfère vous demander directement : souhaitez-vous que je bloque un créneau, ou préférez-vous que je libère la place ?\n\nUn simple oui ou non me suffit pour m'organiser.\n\nMerci d'avance,\n{business}",
			),
			'last' => array(
				'label'   => 'Dernière relance',
				'subject' => 'Je clôture votre dossier ? — {subject}',
				'body'    => "Bonjour {client},\n\nC'est ma dernière relance au sujet du devis « {subject} ». Sans retour de votre part, je clôturerai le dossier et le prix ne sera plus garanti.\n\nSi le projet est toujours d'actualité, répondez simplement à ce message et nous repartons ensemble.\n\nBien à vous,\n{business}",
			),
		),
		'pt' => array(
			'gentle' => array(
				'label'   => 'Seguimento suave',
				'subject' => 'O seu orçamento — {subject}',
				'body'    => "Olá {client},\n\nVenho só confirmar se recebeu o orçamento «{subject}» ({amount}) que lhe enviei há {days} dias.\n\nTeve oportunidade de o analisar? Estou disponível para esclarecer qualquer dúvida ou ajustar o que for preciso.\n\nCom os melhores cumprimentos,\n{business}",
			),
			'deadline' => array(
				'label'   => 'Seguimento com prazo',
				'subject' => 'Orçamento {subject}: guardo-lhe a vaga até quando?',
				'body'    => "Olá {client},\n\nComo ainda não tive resposta ao orçamento «{subject}» ({amount}), enviado há {days} dias, pergunto-lhe diretamente: quer que lhe guarde a vaga na agenda ou prefere que a liberte?\n\nBasta um sim ou um não para eu me poder organizar.\n\nObrigado,\n{business}",
			),
			'last' => array(
				'label'   => 'Último seguimento',
				'subject' => 'Encerro o seu processo? — {subject}',
				'body'    => "Olá {client},\n\nEste é o meu último contacto sobre o orçamento «{subject}». Se não tiver resposta sua, encerro o processo e o preço deixa de estar garantido.\n\nSe o projeto continuar a fazer sentido para si, basta responder a esta mensagem e retomamos.\n\nCumprimentos,\n{business}",
			),
		),
		'en' => array(
			'gentle' => array(
				'label'   => 'Gentle follow-up',
				'subject' => 'Your quote — {subject}',
				'body'    => "Hello {client},\n\nJust checking you received the quote \"{subject}\" ({amount}) I sent {days} days ago.\n\nHave you had a chance to look at it? Happy to answer questions or adjust anything.\n\nBest regards,\n{business}",
			),
			'deadline' => array(
				'label'   => 'Follow-up with a deadline',
				'subject' => 'Quote {subject}: shall I hold your slot?',
				'body'    => "Hello {client},\n\nI have not heard back on the quote \"{subject}\" ({amount}) sent {days} days ago, so I will ask directly: shall I hold a slot for you, or release it?\n\nA simple yes or no helps me plan.\n\nThank you,\n{business}",
			),
			'last' => array(
				'label'   => 'Last follow-up',
				'subject' => 'Shall I close your file? — {subject}',
				'body'    => "Hello {client},\n\nThis is my last follow-up on the quote \"{subject}\". Without a reply I will close the file and the price will no longer be held.\n\nIf the project is still on, just reply to this message and we pick it up again.\n\nBest,\n{business}",
			),
		),
	);
	return $all[ quoterelance_lang() ];
}

function quoterelance_fill_template( $text, $quote ) {
	$settings = quoterelance_settings();
	$days     = quoterelance_days_waiting( $quote );
	$amount   = null !== $quote->amount && '' !== $quote->amount
		? number_format_i18n( (float) $quote->amount, 2 ) . ' ' . $settings['currency']
		: '';
	return strtr( $text, array(
		'{client}'   => $quote->client_name,
		'{subject}'  => $quote->subject,
		'{amount}'   => $amount,
		'{business}' => $settings['business_name'],
		'{days}'     => (string) $days,
	) );
}

function quoterelance_days_waiting( $quote ) {
	$since = $quote->sent_at ? $quote->sent_at : $quote->created_at;
	$diff  = current_time( 'timestamp' ) - strtotime( $since );
	return max( 0, (int) floor( $diff / DAY_IN_SECONDS ) );
}

function quoterelance_is_stalled( $quote ) {
	$settings = quoterelance_settings();
	return in_array( $quote->status, array( 'sent', 'noreply' ), true )
		&& quoterelance_days_waiting( $quote ) >= (int) $settings['stalled_days'];
}

/* -------------------------------------------------------------------------
 * Admin menu & screens (native WordPress styles only)
 * ---------------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_menu_page(
		__( 'Quotes', 'devisclair' ),
		__( 'Quotes', 'devisclair' ),
		'manage_options',
		'quoterelance',
		'quoterelance_render_dashboard',
		'dashicons-clipboard',
		26
	);
	add_submenu_page( 'quoterelance', __( 'Add quote', 'devisclair' ), __( 'Add quote', 'devisclair' ), 'manage_options', 'quoterelance-add', 'quoterelance_render_edit' );
	add_submenu_page( 'quoterelance', __( 'Settings', 'devisclair' ), __( 'Settings', 'devisclair' ), 'manage_options', 'quoterelance-settings', 'quoterelance_render_settings' );
	add_submenu_page( 'quoterelance', __( 'Go Pro', 'devisclair' ), __( 'Go Pro', 'devisclair' ), 'manage_options', 'quoterelance-pro', 'quoterelance_render_pro' );
} );

function quoterelance_get_quotes( $status = '' ) {
	global $wpdb;
	$table = quoterelance_table();
	if ( $status && array_key_exists( $status, quoterelance_statuses() ) ) {
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY created_at DESC", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
	}
	return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input.
}

function quoterelance_get_quote( $id ) {
	global $wpdb;
	$table = quoterelance_table();
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
}

function quoterelance_money( $amount ) {
	$settings = quoterelance_settings();
	return number_format_i18n( (float) $amount, 2 ) . ' ' . esc_html( $settings['currency'] );
}

function quoterelance_render_dashboard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$filter  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
	$quotes  = quoterelance_get_quotes( $filter );
	$all     = quoterelance_get_quotes();
	$stalled = array_filter( $all, 'quoterelance_is_stalled' );
	$at_risk = array_sum( array_map( function ( $q ) { return (float) $q->amount; }, $stalled ) );
	$open    = array_filter( $all, function ( $q ) { return in_array( $q->status, array( 'new', 'sent', 'noreply' ), true ); } );
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Quotes', 'devisclair' ); ?></h1>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=quoterelance-add' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add quote', 'devisclair' ); ?></a>
		<hr class="wp-header-end">

		<?php if ( isset( $_GET['quoterelance_notice'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['quoterelance_notice'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
		<?php endif; ?>

		<div style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0;">
			<div class="card" style="min-width:200px;">
				<h2 style="margin-top:0;"><?php echo esc_html( quoterelance_money( $at_risk ) ); ?></h2>
				<p><?php
					/* translators: %d: number of stalled quotes. */
					echo esc_html( sprintf( __( 'waiting in %d stalled quote(s) with no reply', 'devisclair' ), count( $stalled ) ) );
				?></p>
			</div>
			<div class="card" style="min-width:200px;">
				<h2 style="margin-top:0;"><?php echo esc_html( (string) count( $open ) ); ?></h2>
				<p><?php esc_html_e( 'open quotes', 'devisclair' ); ?></p>
			</div>
			<div class="card" style="min-width:260px;">
				<p><strong><?php esc_html_e( 'Tip:', 'devisclair' ); ?></strong>
				<?php esc_html_e( 'Follow up the oldest stalled quote first — one click, template already written.', 'devisclair' ); ?></p>
			</div>
		</div>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=quoterelance' ) ); ?>" class="<?php echo '' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'devisclair' ); ?></a> |</li>
			<?php foreach ( quoterelance_statuses() as $key => $label ) : ?>
				<li><a href="<?php echo esc_url( add_query_arg( 'status', $key, admin_url( 'admin.php?page=quoterelance' ) ) ); ?>" class="<?php echo $filter === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a> |</li>
			<?php endforeach; ?>
		</ul>

		<table class="wp-list-table widefat fixed striped">
			<thead><tr>
				<th><?php esc_html_e( 'Client', 'devisclair' ); ?></th>
				<th><?php esc_html_e( 'Subject', 'devisclair' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'devisclair' ); ?></th>
				<th><?php esc_html_e( 'Status', 'devisclair' ); ?></th>
				<th><?php esc_html_e( 'Waiting', 'devisclair' ); ?></th>
				<th><?php esc_html_e( 'Follow up', 'devisclair' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $quotes ) : ?>
				<tr><td colspan="7">
					<?php esc_html_e( 'No quotes yet. Add your first quote, or put the request form on a page with the shortcode [quoterelance_form].', 'devisclair' ); ?>
				</td></tr>
			<?php endif; ?>
			<?php foreach ( $quotes as $q ) : ?>
				<tr<?php echo quoterelance_is_stalled( $q ) ? ' style="background:#fcf0f1;"' : ''; ?>>
					<td><strong><?php echo esc_html( $q->client_name ); ?></strong><br>
						<span class="description"><?php echo esc_html( $q->client_email ); ?></span></td>
					<td><?php echo esc_html( $q->subject ); ?></td>
					<td><?php echo null !== $q->amount ? esc_html( quoterelance_money( $q->amount ) ) : '—'; ?></td>
					<td><?php echo esc_html( quoterelance_statuses()[ $q->status ] ?? $q->status ); ?></td>
					<td><?php
						/* translators: %d: number of days. */
						echo esc_html( sprintf( _n( '%d day', '%d days', quoterelance_days_waiting( $q ), 'devisclair' ), quoterelance_days_waiting( $q ) ) );
						if ( $q->followup_count ) {
							echo '<br><span class="description">' . esc_html( sprintf(
								/* translators: %d: number of follow-ups sent. */
								_n( '%d follow-up sent', '%d follow-ups sent', (int) $q->followup_count, 'devisclair' ),
								(int) $q->followup_count
							) ) . '</span>';
						}
					?></td>
					<td><?php quoterelance_followup_buttons( $q ); ?></td>
					<td>
						<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'quoterelance-add', 'id' => $q->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'devisclair' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<p style="margin-top:16px;">
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=quoterelance_export_csv' ), 'quoterelance_export_csv' ) ); ?>"><?php esc_html_e( 'Export CSV', 'devisclair' ); ?></a>
		</p>
		<p class="description">
			<?php esc_html_e( 'Doing this by hand every week? Pro sends the follow-up sequence automatically and stops when the client replies.', 'devisclair' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=quoterelance-pro' ) ); ?>"><?php esc_html_e( 'See Pro', 'devisclair' ); ?></a>
		</p>
	</div>
	<?php
}

function quoterelance_followup_buttons( $q ) {
	$templates = quoterelance_templates();
	$key       = $q->followup_count >= 2 ? 'last' : ( $q->followup_count >= 1 ? 'deadline' : 'gentle' );
	$tpl       = $templates[ $key ];
	$subject   = quoterelance_fill_template( $tpl['subject'], $q );
	$body      = quoterelance_fill_template( $tpl['body'], $q );

	if ( $q->client_email ) {
		$url = wp_nonce_url(
			add_query_arg( array( 'action' => 'quoterelance_send_followup', 'id' => $q->id, 'template' => $key ), admin_url( 'admin-post.php' ) ),
			'quoterelance_send_followup_' . $q->id
		);
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Send email', 'devisclair' ) . '</a> ';
	}
	$phone = preg_replace( '/[^0-9]/', '', (string) $q->client_phone );
	if ( $phone ) {
		$wa = 'https://wa.me/' . $phone . '?text=' . rawurlencode( $body );
		// esc_attr (not esc_url): esc_url strips %0A, which would flatten the message line breaks.
		// Safe here: $phone is digits-only and $body is fully rawurlencode()d.
		echo '<a class="button" target="_blank" rel="noopener" href="' . esc_attr( $wa ) . '">' . esc_html__( 'WhatsApp', 'devisclair' ) . '</a>';
	}
	echo '<br><span class="description">' . esc_html( $tpl['label'] . ' — ' . $subject ) . '</span>';
}

function quoterelance_render_edit() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
	$q     = $id ? quoterelance_get_quote( $id ) : null;
	$today = current_time( 'Y-m-d' );
	?>
	<div class="wrap">
		<h1><?php echo $q ? esc_html__( 'Edit quote', 'devisclair' ) : esc_html__( 'Add quote', 'devisclair' ); ?></h1>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="quoterelance_save_quote">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'quoterelance_save_quote' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="quoterelance_name"><?php esc_html_e( 'Client name', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_name" name="client_name" type="text" class="regular-text" required value="<?php echo esc_attr( $q->client_name ?? '' ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_email"><?php esc_html_e( 'Client email', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_email" name="client_email" type="email" class="regular-text" value="<?php echo esc_attr( $q->client_email ?? '' ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_phone"><?php esc_html_e( 'Phone / WhatsApp', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_phone" name="client_phone" type="tel" class="regular-text" placeholder="+33 6 12 34 56 78" value="<?php echo esc_attr( $q->client_phone ?? '' ); ?>">
					<p class="description"><?php esc_html_e( 'With country code, for the one-click WhatsApp follow-up.', 'devisclair' ); ?></p></td></tr>
				<tr><th scope="row"><label for="quoterelance_subject"><?php esc_html_e( 'Subject', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_subject" name="subject" type="text" class="regular-text" required value="<?php echo esc_attr( $q->subject ?? '' ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_amount"><?php esc_html_e( 'Amount', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_amount" name="amount" type="number" step="0.01" min="0" value="<?php echo esc_attr( $q->amount ?? '' ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_status"><?php esc_html_e( 'Status', 'devisclair' ); ?></label></th>
					<td><select id="quoterelance_status" name="status">
						<?php foreach ( quoterelance_statuses() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $q->status ?? 'sent', $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
				<tr><th scope="row"><label for="quoterelance_sent"><?php esc_html_e( 'Quote sent on', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_sent" name="sent_at" type="date" value="<?php echo esc_attr( $q && $q->sent_at ? substr( $q->sent_at, 0, 10 ) : $today ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_notes"><?php esc_html_e( 'Notes (private)', 'devisclair' ); ?></label></th>
					<td><textarea id="quoterelance_notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( $q->notes ?? '' ); ?></textarea></td></tr>
			</table>
			<?php submit_button( __( 'Save quote', 'devisclair' ) ); ?>
		</form>
		<?php if ( $q ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this quote?', 'devisclair' ) ); ?>');">
				<input type="hidden" name="action" value="quoterelance_delete_quote">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
				<?php wp_nonce_field( 'quoterelance_delete_quote_' . $id ); ?>
				<?php submit_button( __( 'Delete quote', 'devisclair' ), 'delete' ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

function quoterelance_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = quoterelance_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Devisclair settings', 'devisclair' ); ?></h1>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="quoterelance_save_settings">
			<?php wp_nonce_field( 'quoterelance_save_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="quoterelance_biz"><?php esc_html_e( 'Business name (signature)', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_biz" name="business_name" type="text" class="regular-text" value="<?php echo esc_attr( $s['business_name'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_from"><?php esc_html_e( 'From email', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_from" name="from_email" type="email" class="regular-text" value="<?php echo esc_attr( $s['from_email'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_lang"><?php esc_html_e( 'Plugin language', 'devisclair' ); ?></label></th>
					<td><select id="quoterelance_lang" name="language">
						<option value="auto" <?php selected( quoterelance_chosen_language(), 'auto' ); ?>><?php esc_html_e( 'Automatic (follow WordPress)', 'devisclair' ); ?></option>
						<option value="fr" <?php selected( quoterelance_chosen_language(), 'fr' ); ?>>Français</option>
						<option value="pt" <?php selected( quoterelance_chosen_language(), 'pt' ); ?>>Português (Portugal)</option>
						<option value="en" <?php selected( quoterelance_chosen_language(), 'en' ); ?>>English</option>
					</select>
					<p class="description"><?php esc_html_e( 'Language of the Devisclair screens and of the default follow-up templates. Automatic follows your WordPress site language.', 'devisclair' ); ?></p></td></tr>
				<tr><th scope="row"><label for="quoterelance_cur"><?php esc_html_e( 'Currency symbol', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_cur" name="currency" type="text" class="small-text" value="<?php echo esc_attr( $s['currency'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="quoterelance_days"><?php esc_html_e( 'Stalled after (days)', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_days" name="stalled_days" type="number" min="1" max="90" value="<?php echo esc_attr( (string) $s['stalled_days'] ); ?>">
					<p class="description"><?php esc_html_e( 'Sent quotes with no reply older than this are highlighted as stalled.', 'devisclair' ); ?></p></td></tr>
				<tr><th scope="row"><label for="quoterelance_consent"><?php esc_html_e( 'Form consent text', 'devisclair' ); ?></label></th>
					<td><input id="quoterelance_consent" name="form_consent_text" type="text" class="large-text" value="<?php echo esc_attr( $s['form_consent_text'] ); ?>">
					<p class="description"><?php esc_html_e( 'Optional. Shown with a checkbox on the public request form.', 'devisclair' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Uninstall', 'devisclair' ); ?></th>
					<td><label><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( ! empty( $s['delete_on_uninstall'] ) ); ?>>
					<?php esc_html_e( 'Delete all quotes and settings when the plugin is deleted', 'devisclair' ); ?></label></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2><?php esc_html_e( 'Request form', 'devisclair' ); ?></h2>
		<p><?php esc_html_e( 'Put this shortcode on any page to receive quote requests (no WooCommerce needed):', 'devisclair' ); ?>
		<code>[quoterelance_form]</code></p>
		<h2><?php esc_html_e( 'Privacy', 'devisclair' ); ?></h2>
		<p><?php esc_html_e( 'Quotes are stored only on this site. Devisclair makes no external requests, has no tracking and needs no account. Follow-up emails go only to people who asked you for a quote.', 'devisclair' ); ?></p>
	</div>
	<?php
}

function quoterelance_render_pro() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Devisclair Pro', 'devisclair' ); ?></h1>
		<p><?php esc_html_e( 'Built for solo tradespeople and small service businesses. The free version tracks your quotes and writes the follow-up for you. Pro is for when quotes pile up and there is no time to chase them by hand: it sends the follow-up for you — and stops the moment the client replies. One recovered job pays for years of Pro.', 'devisclair' ); ?></p>
		<table class="wp-list-table widefat striped" style="max-width:760px;">
			<thead><tr><th><?php esc_html_e( 'Feature', 'devisclair' ); ?></th><th><?php esc_html_e( 'Free', 'devisclair' ); ?></th><th>Pro</th></tr></thead>
			<tbody>
				<tr><td><?php esc_html_e( 'Quote register, statuses, stalled dashboard, value at risk', 'devisclair' ); ?></td><td>✓</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'One-click manual follow-up (email + WhatsApp), FR/PT templates', 'devisclair' ); ?></td><td>✓</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'Automatic follow-up sequence (day 2 / 7 / 14), stops on reply', 'devisclair' ); ?></td><td>—</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'Full template library (review request, reactivation, ES/EN)', 'devisclair' ); ?></td><td>—</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'PDF quote + accept/decline link + deposit payment link', 'devisclair' ); ?></td><td>—</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'Reports: win rate, value won/lost, average reply time', 'devisclair' ); ?></td><td>—</td><td>✓</td></tr>
				<tr><td><?php esc_html_e( 'Later, as you grow: team members, multi-site, custom fields, integrations (not in the launch Pro)', 'devisclair' ); ?></td><td>—</td><td><?php esc_html_e( 'Later', 'devisclair' ); ?></td></tr>
			</tbody>
		</table>
		<p><strong><?php esc_html_e( '€39 for the first year, then €49/year — shown upfront, no surprises. 30-day refund. If you ever cancel, your quotes and the free workflow keep working.', 'devisclair' ); ?></strong></p>
		<p class="description"><?php esc_html_e( 'Pro is a separate add-on, coming soon. The free version is complete for manual follow-up and stays free.', 'devisclair' ); ?></p>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Actions (nonce + capability on every write)
 * ---------------------------------------------------------------------- */

function quoterelance_redirect_notice( $message ) {
	wp_safe_redirect( add_query_arg( array( 'page' => 'quoterelance', 'quoterelance_notice' => $message ), admin_url( 'admin.php' ) ) );
	exit;
}

add_action( 'admin_post_quoterelance_save_quote', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'devisclair' ) );
	}
	check_admin_referer( 'quoterelance_save_quote' );
	global $wpdb;
	$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new';
	if ( ! array_key_exists( $status, quoterelance_statuses() ) ) {
		$status = 'new';
	}
	$amount_raw = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '';
	$amount     = '' !== $amount_raw ? (float) str_replace( ',', '.', $amount_raw ) : null;
	$sent   = isset( $_POST['sent_at'] ) ? sanitize_text_field( wp_unslash( $_POST['sent_at'] ) ) : '';
	$data   = array(
		'client_name'  => isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '',
		'client_email' => isset( $_POST['client_email'] ) ? sanitize_email( wp_unslash( $_POST['client_email'] ) ) : '',
		'client_phone' => isset( $_POST['client_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['client_phone'] ) ) : '',
		'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
		'amount'       => $amount,
		'status'       => $status,
		'notes'        => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		'sent_at'      => $sent ? $sent . ' 09:00:00' : null,
	);
	if ( $id ) {
		$wpdb->update( quoterelance_table(), $data, array( 'id' => $id ) );
	} else {
		$data['created_at'] = current_time( 'mysql' );
		$wpdb->insert( quoterelance_table(), $data );
	}
	quoterelance_redirect_notice( __( 'Quote saved.', 'devisclair' ) );
} );

add_action( 'admin_post_quoterelance_delete_quote', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'devisclair' ) );
	}
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'quoterelance_delete_quote_' . $id );
	global $wpdb;
	$wpdb->delete( quoterelance_table(), array( 'id' => $id ) );
	quoterelance_redirect_notice( __( 'Quote deleted.', 'devisclair' ) );
} );

add_action( 'admin_post_quoterelance_save_settings', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'devisclair' ) );
	}
	check_admin_referer( 'quoterelance_save_settings' );
	update_option( QUOTERELANCE_OPTION, array(
		'business_name'       => isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '',
		'from_email'          => isset( $_POST['from_email'] ) ? sanitize_email( wp_unslash( $_POST['from_email'] ) ) : get_option( 'admin_email' ),
		'currency'            => isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '€',
		'stalled_days'        => isset( $_POST['stalled_days'] ) ? max( 1, absint( $_POST['stalled_days'] ) ) : 3,
		'language'            => isset( $_POST['language'] ) && in_array( sanitize_key( wp_unslash( $_POST['language'] ) ), array( 'auto', 'fr', 'pt', 'en' ), true ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : 'auto',
		'form_consent_text'   => isset( $_POST['form_consent_text'] ) ? sanitize_text_field( wp_unslash( $_POST['form_consent_text'] ) ) : '',
		'delete_on_uninstall' => ! empty( $_POST['delete_on_uninstall'] ) ? 1 : 0,
	) );
	quoterelance_redirect_notice( __( 'Settings saved.', 'devisclair' ) );
} );

add_action( 'admin_post_quoterelance_send_followup', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'devisclair' ) );
	}
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	check_admin_referer( 'quoterelance_send_followup_' . $id );
	$q = quoterelance_get_quote( $id );
	if ( ! $q || ! $q->client_email ) {
		quoterelance_redirect_notice( __( 'No client email on this quote.', 'devisclair' ) );
	}
	$templates = quoterelance_templates();
	$key       = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : 'gentle';
	$tpl       = $templates[ $key ] ?? $templates['gentle'];
	$settings  = quoterelance_settings();
	$headers   = array(
		'From: ' . $settings['business_name'] . ' <' . $settings['from_email'] . '>',
		'Reply-To: ' . $settings['from_email'],
	);
	$sent = wp_mail( $q->client_email, quoterelance_fill_template( $tpl['subject'], $q ), quoterelance_fill_template( $tpl['body'], $q ), $headers );
	if ( $sent ) {
		global $wpdb;
		$wpdb->update( quoterelance_table(), array(
			'status'            => 'noreply' === $q->status ? 'noreply' : 'sent',
			'last_followup_at'  => current_time( 'mysql' ),
			'followup_count'    => (int) $q->followup_count + 1,
			'sent_at'           => $q->sent_at ? $q->sent_at : current_time( 'mysql' ),
		), array( 'id' => $id ) );
		quoterelance_redirect_notice( __( 'Follow-up sent.', 'devisclair' ) );
	}
	quoterelance_redirect_notice( __( 'Email could not be sent — check your site mail setup.', 'devisclair' ) );
} );

add_action( 'admin_post_quoterelance_export_csv', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'devisclair' ) );
	}
	check_admin_referer( 'quoterelance_export_csv' );
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=quoterelance-quotes.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'id', 'client', 'email', 'phone', 'subject', 'amount', 'status', 'created', 'sent', 'followups' ) );
	foreach ( quoterelance_get_quotes() as $q ) {
		fputcsv( $out, array( $q->id, $q->client_name, $q->client_email, $q->client_phone, $q->subject, $q->amount, $q->status, $q->created_at, $q->sent_at, $q->followup_count ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV stream.
	exit;
} );

/* -------------------------------------------------------------------------
 * Public request form [quoterelance_form] — works without WooCommerce
 * ---------------------------------------------------------------------- */

add_shortcode( 'quoterelance_form', 'quoterelance_render_form' );

function quoterelance_render_form() {
	$settings = quoterelance_settings();
	$done     = isset( $_GET['quoterelance_sent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	ob_start();
	if ( $done ) {
		echo '<p><strong>' . esc_html__( 'Thank you — your request has been received. We will get back to you shortly.', 'devisclair' ) . '</strong></p>';
		return ob_get_clean();
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="quoterelance-form">
		<input type="hidden" name="action" value="quoterelance_submit_request">
		<input type="hidden" name="quoterelance_return" value="<?php echo esc_attr( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ); ?>">
		<?php wp_nonce_field( 'quoterelance_submit_request' ); ?>
		<p style="display:none;" aria-hidden="true"><label>Website <input type="text" name="quoterelance_website" tabindex="-1" autocomplete="off"></label></p>
		<p><label><?php esc_html_e( 'Your name', 'devisclair' ); ?> *<br>
			<input type="text" name="client_name" required></label></p>
		<p><label><?php esc_html_e( 'Your email', 'devisclair' ); ?> *<br>
			<input type="email" name="client_email" required></label></p>
		<p><label><?php esc_html_e( 'Phone / WhatsApp', 'devisclair' ); ?><br>
			<input type="tel" name="client_phone"></label></p>
		<p><label><?php esc_html_e( 'What do you need a quote for?', 'devisclair' ); ?> *<br>
			<input type="text" name="subject" required></label></p>
		<p><label><?php esc_html_e( 'Details', 'devisclair' ); ?><br>
			<textarea name="notes" rows="4"></textarea></label></p>
		<?php if ( $settings['form_consent_text'] ) : ?>
			<p><label><input type="checkbox" name="quoterelance_consent" value="1" required> <?php echo esc_html( $settings['form_consent_text'] ); ?></label></p>
		<?php endif; ?>
		<p><button type="submit"><?php esc_html_e( 'Request a quote', 'devisclair' ); ?></button></p>
	</form>
	<?php
	return ob_get_clean();
}

add_action( 'admin_post_quoterelance_submit_request', 'quoterelance_handle_request' );
add_action( 'admin_post_nopriv_quoterelance_submit_request', 'quoterelance_handle_request' );

function quoterelance_handle_request() {
	check_admin_referer( 'quoterelance_submit_request' );
	// Prefer the explicit return path: wp_get_referer() drops the query string,
	// which breaks the thank-you redirect on plain-permalink sites.
	$back = isset( $_POST['quoterelance_return'] )
		? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['quoterelance_return'] ) ), home_url( '/' ) )
		: ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
	if ( ! empty( $_POST['quoterelance_website'] ) ) { // Honeypot.
		wp_safe_redirect( $back );
		exit;
	}
	$name    = isset( $_POST['client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['client_name'] ) ) : '';
	$email   = isset( $_POST['client_email'] ) ? sanitize_email( wp_unslash( $_POST['client_email'] ) ) : '';
	$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
	if ( ! $name || ! is_email( $email ) || ! $subject ) {
		wp_safe_redirect( $back );
		exit;
	}
	// Basic rate limit: max 5 requests per IP per hour.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'quoterelance_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) {
		wp_safe_redirect( $back );
		exit;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	global $wpdb;
	$wpdb->insert( quoterelance_table(), array(
		'client_name'  => $name,
		'client_email' => $email,
		'client_phone' => isset( $_POST['client_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['client_phone'] ) ) : '',
		'subject'      => $subject,
		'status'       => 'new',
		'notes'        => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		'created_at'   => current_time( 'mysql' ),
	) );

	$settings = quoterelance_settings();
	wp_mail(
		$settings['from_email'],
		/* translators: %s: quote subject. */
		sprintf( __( 'New quote request: %s', 'devisclair' ), $subject ),
		sprintf(
			/* translators: 1: client name, 2: client email, 3: subject. */
			__( "%1\$s (%2\$s) asked for a quote: %3\$s\n\nOpen Quotes in your dashboard to reply and track the follow-up.", 'devisclair' ),
			$name,
			$email,
			$subject
		)
	);
	wp_safe_redirect( add_query_arg( 'quoterelance_sent', '1', $back ) );
	exit;
}

/* -------------------------------------------------------------------------
 * Privacy: WordPress personal-data export / erasure by email
 * ---------------------------------------------------------------------- */

add_filter( 'wp_privacy_personal_data_exporters', function ( $exporters ) {
	$exporters['quoterelance'] = array(
		'exporter_friendly_name' => __( 'Devisclair quotes', 'devisclair' ),
		'callback'               => 'quoterelance_privacy_export',
	);
	return $exporters;
} );

function quoterelance_privacy_export( $email, $page = 1 ) {
	global $wpdb;
	$table = quoterelance_table();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_email = %s", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
	$data  = array();
	foreach ( $rows as $q ) {
		$data[] = array(
			'group_id'    => 'quoterelance',
			'group_label' => __( 'Quote requests', 'devisclair' ),
			'item_id'     => 'quote-' . $q->id,
			'data'        => array(
				array( 'name' => __( 'Name', 'devisclair' ), 'value' => $q->client_name ),
				array( 'name' => __( 'Phone', 'devisclair' ), 'value' => $q->client_phone ),
				array( 'name' => __( 'Subject', 'devisclair' ), 'value' => $q->subject ),
				array( 'name' => __( 'Status', 'devisclair' ), 'value' => $q->status ),
			),
		);
	}
	return array( 'data' => $data, 'done' => true );
}

add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
	$erasers['quoterelance'] = array(
		'eraser_friendly_name' => __( 'Devisclair quotes', 'devisclair' ),
		'callback'             => 'quoterelance_privacy_erase',
	);
	return $erasers;
} );

function quoterelance_privacy_erase( $email, $page = 1 ) {
	global $wpdb;
	$deleted = $wpdb->delete( quoterelance_table(), array( 'client_email' => $email ) );
	return array(
		'items_removed'  => (bool) $deleted,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}
