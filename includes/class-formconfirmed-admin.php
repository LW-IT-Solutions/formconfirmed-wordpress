<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * formconfirmed - Settings -> formconfirmed.
 *
 * Tabs: Overview (status, counters, connection test), Forms (switch every form on or off),
 * Settings (keys, message check, backup check, what happens to unclear messages), Held messages,
 * Developers (shortcode, PHP functions, Contact Form 7 tag, filters). Also the notice while the
 * service gives no clear answer, and the paragraph for the privacy policy guide.
 */
class Formconfirmed_Admin {

	const PAGE = 'formconfirmed';
	const TABS = array( 'overview', 'forms', 'settings', 'held', 'fields', 'developers' );

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_formconfirmed_save', array( __CLASS__, 'action_save' ) );
		add_action( 'admin_post_formconfirmed_save_forms', array( __CLASS__, 'action_save_forms' ) );
		add_action( 'admin_post_formconfirmed_save_fields', array( __CLASS__, 'action_save_fields' ) );
		add_action( 'admin_post_formconfirmed_test', array( __CLASS__, 'action_test' ) );
		add_action( 'admin_post_formconfirmed_report', array( __CLASS__, 'action_report' ) );
		add_action( 'admin_post_formconfirmed_connect', array( __CLASS__, 'action_connect' ) );
		add_action( 'admin_post_formconfirmed_dismiss', array( __CLASS__, 'action_dismiss' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FORMCONFIRMED_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu() {
		add_options_page( 'formconfirmed', 'formconfirmed', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'formconfirmed-admin', plugins_url( 'assets/css/admin.css', FORMCONFIRMED_FILE ), array(), FORMCONFIRMED_VERSION );
			wp_enqueue_script( 'formconfirmed-admin', plugins_url( 'assets/js/admin.js', FORMCONFIRMED_FILE ), array(), FORMCONFIRMED_VERSION, array( 'in_footer' => true ) );
			wp_localize_script(
				'formconfirmed-admin',
				'formconfirmedAdmin',
				array(
					'deleteTitle' => __( 'Delete this held message?', 'formconfirmed' ),
					'deleteText'  => __( 'The message is removed from this site for good. Deleting does not rate it as spam.', 'formconfirmed' ),
					'delete'      => __( 'Delete', 'formconfirmed' ),
					'cancel'      => __( 'Cancel', 'formconfirmed' ),
					'copy'        => __( 'Copy', 'formconfirmed' ),
					'copied'      => __( 'Copied', 'formconfirmed' ),
					'show'        => __( 'Show the entered key', 'formconfirmed' ),
					'hide'        => __( 'Hide the entered key', 'formconfirmed' ),
					/* translators: 1: number of forms shown, 2: number of all forms */
					'shown'       => __( 'Forms shown: %1$d of %2$d', 'formconfirmed' ),
					/* translators: 1: number of protected forms, 2: number of forms */
					'formsOf'     => __( '%1$d of %2$d forms', 'formconfirmed' ),
					/* translators: 1: number of protected forms and places, 2: number of forms and places */
					'after'       => __( 'After saving: %1$d of %2$d protected', 'formconfirmed' ),
					/* translators: %d: number of switches changed since the page was loaded */
					'unsaved'     => __( 'Unsaved changes: %d', 'formconfirmed' ),
					'undone'      => __( 'Changes undone.', 'formconfirmed' ),
					/* translators: %d: number of held messages shown */
					'heldShown'   => __( 'Messages shown: %d', 'formconfirmed' ),
				)
			);
		}
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'formconfirmed' ) . '</a>' );
		return $links;
	}

	/** The site is connected to a formexposed account through the formexposed plugin (one-click keys). */
	public static function formexposed_linked() {
		return class_exists( 'Formexposed_Core' ) && method_exists( 'Formexposed_Core', 'linked' ) && Formexposed_Core::linked()
			&& defined( 'FORMEXPOSED_API' ) && '' !== FORMEXPOSED_API;
	}

	// ------------------------------------------------------------------ problems

	/** A problem with the service in the last 24 hours, after which no clear answer came. */
	public static function recent_problem() {
		$o = Formconfirmed_Core::opt();
		if ( empty( $o['problem']['at'] ) || (int) $o['problem']['at'] < time() - DAY_IN_SECONDS ) {
			return null;
		}
		if ( (int) $o['ok_at'] > (int) $o['problem']['at'] ) {
			return null;
		}
		return $o['problem'];
	}

	public static function problem_text( $code ) {
		$codes = explode( ',', (string) $code );
		if ( array_intersect( $codes, array( 'invalid-input-secret', 'missing-input-secret' ) ) ) {
			return __( 'The service does not accept the secret key. Enter it again or create new keys in your account.', 'formconfirmed' );
		}
		if ( in_array( 'site-paused', $codes, true ) ) {
			return __( 'The protected site is paused in your account (or its plan ended). Activate it again there.', 'formconfirmed' );
		}
		if ( in_array( 'service-disabled', $codes, true ) ) {
			return __( 'The service is switched off at the moment.', 'formconfirmed' );
		}
		if ( in_array( 'service_unavailable', $codes, true ) ) {
			return __( 'A visitor\'s browser could not reach the service (for example a network filter blocks it).', 'formconfirmed' );
		}
		return __( 'The service could not be reached or did not give a valid answer.', 'formconfirmed' );
	}

	/** The state of the protection: off, waiting, problem or on. */
	public static function state() {
		if ( ! Formconfirmed_Core::on() ) {
			return 'off';
		}
		if ( Formconfirmed_Core::paused() ) {
			return 'waiting';
		}
		return self::recent_problem() ? 'problem' : 'on';
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( Formconfirmed_Core::paused() ) {
			echo '<div class="notice notice-warning"><p><strong>formconfirmed:</strong> '
				. esc_html__( 'Waiting: the form protection tab of the formexposed plugin still checks your forms. Update formexposed to 1.10.0 or later - then formconfirmed takes over with the same keys.', 'formconfirmed' ) . '</p></div>';
			return;
		}
		if ( ! Formconfirmed_Core::on() && 'plugins' === $screen->id ) {
			echo '<div class="notice notice-info"><p><strong>formconfirmed:</strong> '
				. esc_html__( 'Add your keys to protect your forms.', 'formconfirmed' )
				. ' <a href="' . esc_url( self::url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Set up formconfirmed', 'formconfirmed' ) . '</a></p></div>';
			return;
		}
		$p = self::recent_problem();
		if ( ! $p || (int) get_option( 'formconfirmed_notice_off', 0 ) > time() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>formconfirmed:</strong> '
			. esc_html( self::problem_text( $p['code'] ) ) . ' '
			. esc_html__( 'Messages without a clear check are delivered only if the backup check on this site passed; otherwise they are held or refused, never let through unseen.', 'formconfirmed' )
			. ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open formconfirmed', 'formconfirmed' ) . '</a> · '
			. '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=formconfirmed_dismiss' ), 'formconfirmed_dismiss' ) ) . '">' . esc_html__( 'Hide for a day', 'formconfirmed' ) . '</a></p></div>';
	}

	public static function action_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_dismiss' );
		update_option( 'formconfirmed_notice_off', time() + DAY_IN_SECONDS, false );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	// ------------------------------------------------------------------ page

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the tab that is shown; nothing is changed.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$tab = in_array( $tab, self::TABS, true ) ? $tab : 'overview';
		$msg = get_transient( 'formconfirmed_msg' );
		delete_transient( 'formconfirmed_msg' );
		$open   = Formconfirmed_Held::count_open();
		$labels = array(
			'overview'   => __( 'Overview', 'formconfirmed' ),
			'forms'      => __( 'Forms', 'formconfirmed' ),
			'settings'   => __( 'Settings', 'formconfirmed' ),
			'held'       => __( 'Held messages', 'formconfirmed' ),
			'fields' => __( 'Field mapping', 'formconfirmed' ),
			'developers' => __( 'Developers', 'formconfirmed' ),
		);
		?>
		<div class="wrap fc-wrap">
			<h1 class="fc-title"><span class="fc-mark" aria-hidden="true"></span>formconfirmed</h1>
			<nav class="nav-tab-wrapper fc-tabs" aria-label="<?php esc_attr_e( 'formconfirmed sections', 'formconfirmed' ); ?>">
				<?php foreach ( $labels as $k => $l ) : ?>
					<a class="nav-tab<?php echo $tab === $k ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'overview' === $k ? array() : array( 'tab' => $k ) ) ); ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $l ); ?>
						<?php if ( 'held' === $k && $open > 0 ) : ?>
							<span class="fc-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( $open ) ); ?></span>
							<span class="screen-reader-text">
								<?php
								/* translators: %d: number of held messages waiting for review. */
								echo esc_html( sprintf( _n( '(%d waiting)', '(%d waiting)', $open, 'formconfirmed' ), $open ) );
								?>
							</span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<?php if ( is_array( $msg ) && isset( $msg[0], $msg[1] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'ok' === $msg[0] ? 'success' : ( 'warning' === $msg[0] ? 'warning' : 'error' ) ); ?> is-dismissible"><p><?php echo esc_html( $msg[1] ); ?></p></div>
			<?php endif; ?>
			<?php
			switch ( $tab ) {
				case 'forms':
					self::page_forms();
					break;
				case 'settings':
					self::page_settings();
					break;
				case 'held':
					self::page_held();
					break;
				case 'fields':
					self::page_fields();
					break;
				case 'developers':
					self::page_developers();
					break;
				default:
					self::page_overview();
			}
			?>
		</div>
		<?php
	}

	/** Status badge. */
	private static function badge( $state ) {
		$t = array(
			'off'     => __( 'Not active', 'formconfirmed' ),
			'waiting' => __( 'Waiting', 'formconfirmed' ),
			'problem' => __( 'Active, with a problem', 'formconfirmed' ),
			'on'      => __( 'Active', 'formconfirmed' ),
		);
		return '<span class="fc-badge fc-badge-' . esc_attr( $state ) . '">' . esc_html( $t[ $state ] ) . '</span>';
	}

	/** Dashicon for the state of the protection. */
	private static function state_icon( $state ) {
		$icons = array(
			'off'     => 'shield',
			'waiting' => 'clock',
			'problem' => 'warning',
			'on'      => 'shield-alt',
		);
		return $icons[ $state ];
	}

	/**
	 * What protects the forms right now, as a checklist: each item with state ok, warn or off.
	 *
	 * @return array List of [state, text].
	 */
	private static function checklist() {
		$o     = Formconfirmed_Core::opt();
		$n     = count( self::protected_list() );
		$items = array(
			/* translators: %d: number of protected forms and places */
			array( $n ? 'ok' : 'warn', $n ? sprintf( _n( '%d form or place is protected.', '%d forms and places are protected.', $n, 'formconfirmed' ), $n ) : __( 'No form is protected yet.', 'formconfirmed' ) ),
			array( $o['content'] ? 'ok' : 'off', $o['content'] ? __( 'Message check: names and message text are checked.', 'formconfirmed' ) : __( 'Message check: off.', 'formconfirmed' ) ),
		);
		if ( Formconfirmed_Backup::delegated() ) {
			$items[] = array( 'ok', __( 'Backup check: the protection layer of the formexposed plugin.', 'formconfirmed' ) );
		} elseif ( Formconfirmed_Backup::own() ) {
			$items[] = array( 'ok', __( 'Backup check on this site: ready.', 'formconfirmed' ) );
		} else {
			$items[] = array( 'off', __( 'Backup check: off.', 'formconfirmed' ) );
		}
		$items[] = array( 'ok', 'reject' === $o['uncertain'] ? __( 'Unclear messages are refused; a copy is kept.', 'formconfirmed' ) : __( 'Unclear messages are held for review.', 'formconfirmed' ) );
		return $items;
	}

	/**
	 * Date and time of the site, escaped; the time is kept on one line so that "5:54 pm" never breaks before "pm".
	 *
	 * @param int $time Timestamp.
	 */
	private static function when( $time ) {
		echo esc_html( wp_date( get_option( 'date_format' ), (int) $time ) ) . ' <span class="fc-nowrap">' . esc_html( wp_date( get_option( 'time_format' ), (int) $time ) ) . '</span>';
	}

	/** Relative time such as "2 hours ago". */
	private static function ago( $time ) {
		/* translators: %s: time span such as "2 hours". */
		return sprintf( __( '%s ago', 'formconfirmed' ), human_time_diff( (int) $time ) );
	}

	/**
	 * Ring chart of the answers of the service (inline SVG). Every segment is focusable and names its count and
	 * share; the tiles next to it carry the same numbers as text, so nothing depends on the picture.
	 *
	 * @param array $answers List of [count, label, tone, icon].
	 * @param int   $total   Sum of all counts.
	 */
	private static function donut( $answers, $total ) {
		$r      = 48;
		$circ   = 2 * M_PI * $r;
		$parts  = array_values( array_filter( $answers, static function ( $a ) { return $a[0] > 0; } ) );
		$gap    = count( $parts ) > 1 ? 2 : 0;
		$offset = 0.0;
		?>
		<figure class="fc-donut" data-fc-donut>
			<svg viewBox="0 0 120 120" role="group" aria-label="<?php esc_attr_e( 'Answers of the service', 'formconfirmed' ); ?>">
				<circle class="fc-donut-track" cx="60" cy="60" r="<?php echo esc_attr( (string) $r ); ?>"></circle>
				<?php foreach ( $parts as $a ) : ?>
					<?php
					$len   = $a[0] / $total * $circ;
					$draw  = max( 0.8, $len - $gap );
					/* translators: 1: label such as "allowed", 2: number, 3: share in percent */
					$label = sprintf( __( '%1$s: %2$s (%3$s %%)', 'formconfirmed' ), $a[1], number_format_i18n( $a[0] ), number_format_i18n( $a[0] / $total * 100, 1 ) );
					?>
					<circle class="fc-donut-seg fc-donut-<?php echo esc_attr( $a[2] ); ?>" cx="60" cy="60" r="<?php echo esc_attr( (string) $r ); ?>"
						stroke-dasharray="<?php echo esc_attr( round( $draw, 2 ) . ' ' . round( $circ, 2 ) ); ?>"
						stroke-dashoffset="<?php echo esc_attr( (string) round( -$offset, 2 ) ); ?>"
						tabindex="0" role="img" aria-label="<?php echo esc_attr( $label ); ?>"
						data-fc-key="<?php echo esc_attr( $a[2] ); ?>" data-fc-n="<?php echo esc_attr( number_format_i18n( $a[0] ) ); ?>"
						data-fc-l="<?php echo esc_attr( $a[1] . ' · ' . number_format_i18n( $a[0] / $total * 100, 1 ) . ' %' ); ?>"><title><?php echo esc_html( $label ); ?></title></circle>
					<?php $offset += $len; ?>
				<?php endforeach; ?>
			</svg>
			<figcaption class="fc-donut-center" aria-hidden="true">
				<strong data-fc-center-n data-fc-default="<?php echo esc_attr( number_format_i18n( $total ) ); ?>"><?php echo esc_html( number_format_i18n( $total ) ); ?></strong>
				<span data-fc-center-l data-fc-default="<?php echo esc_attr( _n( 'answer', 'answers', $total, 'formconfirmed' ) ); ?>"><?php echo esc_html( _n( 'answer', 'answers', $total, 'formconfirmed' ) ); ?></span>
			</figcaption>
		</figure>
		<?php
	}


	/** True for a POST request; the method is read, unslashed and sanitized. */
	public static function is_post() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
	}

	/** Read-only screen filter from the query string. It changes nothing, so it needs no nonce. */
	private static function query_arg( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen filter; nothing is changed.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	public static function action_report() {
		if ( ! self::is_post() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_report' );
		$before = Formconfirmed_Core::report_status();
		$ok = Formconfirmed_Core::report_integration( true );
		$after = Formconfirmed_Core::report_status();
		$msg = $ok ? array( 'ok', __( 'The technical report was accepted by the service.', 'formconfirmed' ) )
			: array( 'warning', $after['attempt']===$before['attempt']
				? __( 'No new report was sent. Check that protection is active and wait at least 30 seconds between attempts.', 'formconfirmed' )
				: __( 'The report was not accepted. A retry is scheduled; the last successful delivery remains visible below.', 'formconfirmed' ) );
		set_transient( 'formconfirmed_msg', $msg, 120 );
		wp_safe_redirect( self::url() . '#fc-report-status' );
		exit;
	}

	private static function report_panel() {
		$s = Formconfirmed_Core::report_status();
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<section class="fc-card" id="fc-report-status" aria-labelledby="fc-report-title">
			<div class="fc-card-head">
				<h2 id="fc-report-title"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span> <?php esc_html_e( 'Technical report delivery', 'formconfirmed' ); ?></h2>
				<?php
				if ( ! $s['attempt'] ) {
					echo '<span class="fc-badge fc-badge-off">' . esc_html__( 'Not yet', 'formconfirmed' ) . '</span>';
				} elseif ( $s['ok'] ) {
					echo '<span class="fc-badge fc-badge-on">' . esc_html__( 'Accepted', 'formconfirmed' ) . '</span>';
				} else {
					echo '<span class="fc-badge fc-badge-bad">' . esc_html__( 'Failed', 'formconfirmed' ) . '</span>';
				}
				?>
			</div>
			<dl class="fc-facts">
			<?php foreach ( array( 'attempt' => array( __( 'Last attempt', 'formconfirmed' ), 'update' ), 'success' => array( __( 'Last accepted report', 'formconfirmed' ), 'yes-alt' ) ) as $key => $item ) : ?>
				<div class="fc-fact">
					<dt><span class="dashicons dashicons-<?php echo esc_attr( $item[1] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $item[0] ); ?></dt>
					<dd><?php echo esc_html( $s[ $key ] ? wp_date( $format, $s[ $key ] ) : __( 'Not yet', 'formconfirmed' ) ); ?>
						<?php if ( $s[ $key ] ) : ?>
							<span class="fc-muted">(<?php echo esc_html( self::ago( $s[ $key ] ) ); ?>)</span>
						<?php endif; ?>
					</dd>
				</div>
			<?php endforeach; ?>
			</dl>
			<?php if ( $s['attempt'] && ! $s['ok'] ) : ?>
				<p><?php esc_html_e( 'The last delivery failed. Form submissions still use their own protection and outage rules.', 'formconfirmed' ); ?></p>
			<?php elseif ( false === $s['checks_ok'] ) : ?>
				<p><?php esc_html_e( 'The report arrived, but some integration checks need attention. See the integration diagnostics in your account.', 'formconfirmed' ); ?></p>
			<?php endif; ?>
			<?php if ( $s['next_retry'] ) : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: date and time of the next attempt */ __( 'Next retry: %s.', 'formconfirmed' ), wp_date( $format, $s['next_retry'] ) ) ); ?></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'WordPress runs scheduled reports when the site receives visits. With few visits or disabled WP-Cron, a report may be late; this alone does not prove that protection is unavailable.', 'formconfirmed' ); ?></p>
			<?php if ( Formconfirmed_Core::on() && ! Formconfirmed_Core::paused() ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-busy-form">
				<?php wp_nonce_field( 'formconfirmed_report' ); ?>
				<input type="hidden" name="action" value="formconfirmed_report">
				<button class="button"><span class="dashicons dashicons-upload" aria-hidden="true"></span> <?php esc_html_e( 'Send report now', 'formconfirmed' ); ?></button>
				<span class="spinner"></span>
			</form>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function form_reference( $adapter, $id, $title ) {
		$ref = Formconfirmed_Core::form_ref( $adapter, $id );
		if ( '' === $ref ) { return; }
		?>
		<label class="screen-reader-text" for="fc-ref-<?php echo esc_attr( $adapter . '-' . $id ); ?>"><?php echo esc_html( sprintf( /* translators: %s: form title */ __( 'Dashboard form ID: %s', 'formconfirmed' ), $title ) ); ?></label>
		<input type="text" class="large-text code fc-ref" readonly dir="ltr" id="fc-ref-<?php echo esc_attr( $adapter . '-' . $id ); ?>" value="<?php echo esc_attr( $ref ); ?>">
		<?php
	}

	private static function page_overview() {
		$o     = Formconfirmed_Core::opt();
		$state = self::state();
		$p     = self::recent_problem();
		$s     = $o['stats'];
		?>
		<div class="fc-card fc-hero fc-hero-<?php echo esc_attr( $state ); ?>">
			<div class="fc-hero-head">
				<span class="fc-shield dashicons dashicons-<?php echo esc_attr( self::state_icon( $state ) ); ?>" aria-hidden="true"></span>
				<div class="fc-hero-title">
					<?php echo wp_kses( self::badge( $state ), array( 'span' => array( 'class' => true ) ) ); ?>
					<h2><?php esc_html_e( 'Invisible spam protection for your forms', 'formconfirmed' ); ?></h2>
				</div>
			</div>
			<?php if ( 'off' === $state ) : ?>
				<p><?php esc_html_e( 'Three steps and your forms are protected - without puzzles for your visitors.', 'formconfirmed' ); ?></p>
				<ol class="fc-steps">
					<li><a href="<?php echo esc_url( FORMCONFIRMED_APP . '/register' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Create a free account at formconfirmed.com', 'formconfirmed' ); ?></a> <?php esc_html_e( 'and add this site. You get a site key and a secret key.', 'formconfirmed' ); ?></li>
					<li><a href="<?php echo esc_url( self::url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Enter both keys', 'formconfirmed' ); ?></a><?php echo self::formexposed_linked() ? ' ' . esc_html__( '(or fetch them with one click there).', 'formconfirmed' ) : ''; ?></li>
					<li><?php esc_html_e( 'Choose which forms to protect, then test the connection.', 'formconfirmed' ); ?></li>
				</ol>
			<?php elseif ( 'waiting' === $state ) : ?>
				<p><?php esc_html_e( 'The form protection tab of the formexposed plugin still checks your forms. Update formexposed to 1.10.0 or later - then formconfirmed takes over with the same keys.', 'formconfirmed' ); ?></p>
			<?php elseif ( 'problem' === $state ) : ?>
				<p><?php echo esc_html( self::problem_text( $p['code'] ) ); ?>
				<?php
				/* translators: %s: date and time */
				$line = explode( '%s', __( '(last seen %s)', 'formconfirmed' ), 2 );
				echo esc_html( $line[0] );
				self::when( (int) $p['at'] );
				echo esc_html( $line[1] ?? '' );
				?>
				</p>
			<?php else : ?>
				<p>
				<?php
				if ( $o['ok_at'] ) {
					/* translators: %s: date and time */
					$line = explode( '%s', __( 'Last answer of the service: %s.', 'formconfirmed' ), 2 );
					// The relative time goes in front of the closing full stop: "... 5:54 pm (12 minutes ago)."
					echo esc_html( $line[0] );
					self::when( (int) $o['ok_at'] );
					echo ' <span class="fc-muted">(' . esc_html( self::ago( $o['ok_at'] ) ) . ')</span>' . esc_html( $line[1] ?? '' );
				} else {
					esc_html_e( 'No message has been checked yet.', 'formconfirmed' );
				}
				?>
				</p>
			<?php endif; ?>
			<?php if ( 'off' !== $state ) : ?>
				<ul class="fc-checks">
					<?php foreach ( self::checklist() as $item ) : ?>
						<li class="fc-check-<?php echo esc_attr( $item[0] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( 'ok' === $item[0] ? 'yes-alt' : ( 'warn' === $item[0] ? 'warning' : 'minus' ) ); ?>" aria-hidden="true"></span> <?php echo esc_html( $item[1] ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( Formconfirmed_Core::on() ) : ?>
				<div class="fc-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-busy-form">
						<?php wp_nonce_field( 'formconfirmed_test' ); ?>
						<input type="hidden" name="action" value="formconfirmed_test">
						<button class="button button-primary"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span> <?php esc_html_e( 'Test the connection', 'formconfirmed' ); ?></button>
						<span class="spinner"></span>
					</form>
					<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'forms' ) ) ); ?>"><?php esc_html_e( 'Choose forms', 'formconfirmed' ); ?></a>
					<a class="button" href="<?php echo esc_url( FORMCONFIRMED_APP . '/protection' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your account', 'formconfirmed' ); ?></a>
				</div>
			<?php endif; ?>
			<?php if ( $o['imported'] ) : ?>
				<p class="description"><?php esc_html_e( 'The keys and settings were taken over from the form protection tab of the formexposed plugin.', 'formconfirmed' ); ?></p>
			<?php endif; ?>
		</div>

		<?php self::report_panel(); ?>
		<?php if ( Formconfirmed_Core::on() ) : ?>
		<h2 class="fc-h"><?php esc_html_e( 'Since activation', 'formconfirmed' ); ?></h2>
		<?php
		$answers = array(
			array( (int) $s['allow'], __( 'allowed', 'formconfirmed' ), 'ok', 'yes-alt' ),
			array( (int) $s['block'], __( 'blocked', 'formconfirmed' ), 'bad', 'dismiss' ),
			array( (int) $s['flag'], __( 'flagged', 'formconfirmed' ), 'warn', 'flag' ),
			array( (int) $s['unreachable'], __( 'without a clear answer', 'formconfirmed' ), 'gray', 'warning' ),
		);
		$outage  = array(
			array( (int) $s['fallback'], __( 'delivered by the backup check', 'formconfirmed' ), 'ok', 'backup' ),
			array( (int) $s['held'], __( 'held for review', 'formconfirmed' ), 'warn', 'clock' ),
			array( (int) $s['rejected'], __( 'refused (a copy is kept)', 'formconfirmed' ), 'bad', 'no' ),
		);
		$total   = array_sum( wp_list_pluck( $answers, 0 ) );
		?>
		<div class="fc-card fc-dist">
			<h3><?php esc_html_e( 'Answers of the service', 'formconfirmed' ); ?></h3>
			<div class="fc-dist-top<?php echo $total ? '' : ' fc-dist-empty'; ?>">
				<?php if ( $total ) : ?>
					<?php self::donut( $answers, $total ); ?>
				<?php endif; ?>
				<div class="fc-tiles">
					<?php foreach ( $answers as $t ) : ?>
						<div class="fc-tile fc-tile-<?php echo esc_attr( $t[2] ); ?>" data-fc-key="<?php echo esc_attr( $t[2] ); ?>">
							<span class="fc-tile-n"><span class="dashicons dashicons-<?php echo esc_attr( $t[3] ); ?>" aria-hidden="true"></span><span data-fc-count="<?php echo esc_attr( (string) $t[0] ); ?>"><?php echo esc_html( number_format_i18n( $t[0] ) ); ?></span></span>
							<span class="fc-tile-l"><?php echo esc_html( $t[1] ); ?><?php echo $total ? ' · ' . esc_html( number_format_i18n( $t[0] / $total * 100, 1 ) ) . '&nbsp;%' : ''; ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<h3><?php esc_html_e( 'Without a clear pass', 'formconfirmed' ); ?></h3>
			<div class="fc-tiles">
				<?php foreach ( $outage as $t ) : ?>
					<div class="fc-tile fc-tile-<?php echo esc_attr( $t[2] ); ?>">
						<span class="fc-tile-n"><span class="dashicons dashicons-<?php echo esc_attr( $t[3] ); ?>" aria-hidden="true"></span><span data-fc-count="<?php echo esc_attr( (string) $t[0] ); ?>"><?php echo esc_html( number_format_i18n( $t[0] ) ); ?></span></span>
						<span class="fc-tile-l"><?php echo esc_html( $t[1] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="fc-card">
			<h2><span class="dashicons dashicons-backup" aria-hidden="true"></span> <?php esc_html_e( 'When the service cannot be reached', 'formconfirmed' ); ?></h2>
			<p>
			<?php
			if ( Formconfirmed_Backup::delegated() ) {
				esc_html_e( 'Backup check ready: the protection layer of the formexposed plugin checks every form on this site. Messages that pass it are delivered; everything else is held for review or refused. Nothing is let through unseen.', 'formconfirmed' );
			} elseif ( Formconfirmed_Backup::own() ) {
				esc_html_e( 'Backup check ready: contact messages and comments that pass an independent check on this site (trap field, fill time, interaction, proof of work, rate limit) are delivered. Everything else is held for review or refused. Nothing is let through unseen.', 'formconfirmed' );
			} else {
				esc_html_e( 'Backup check off: every message is held for review or refused while the service cannot give a clear answer.', 'formconfirmed' );
			}
			?>
			<a href="<?php echo esc_url( self::url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Change', 'formconfirmed' ); ?></a></p>
		</div>
		<?php endif; ?>
		<?php
	}

	/** Protected forms and places, for the overview: list of labels. */
	private static function protected_list() {
		$out    = array();
		$labels = Formconfirmed_Core::labels();
		foreach ( Formconfirmed_Core::active_adapters() as $a ) {
			if ( in_array( $a, Formconfirmed_Core::PER_FORM, true ) ) {
				foreach ( Formconfirmed_Core::forms_of( $a ) as $id => $title ) {
					if ( Formconfirmed_Core::form_enabled( $a, $id ) ) {
						$out[] = $labels[ $a ] . ': ' . $title;
					}
				}
			} else {
				$out[] = $labels[ $a ];
			}
		}
		return $out;
	}

	/** Where a form is edited in its own plugin. */
	private static function edit_url( $adapter, $id ) {
		$id = absint( $id );
		switch ( $adapter ) {
			case 'cf7':
				return admin_url( 'admin.php?page=wpcf7&post=' . $id . '&action=edit' );
			case 'wpforms':
				return admin_url( 'admin.php?page=wpforms-builder&view=fields&form_id=' . $id );
			case 'gravityforms':
				return admin_url( 'admin.php?page=gf_edit_forms&id=' . $id );
			case 'fluentform':
				return admin_url( 'admin.php?page=fluent_forms&route=editor&form_id=' . $id );
			case 'formidable':
				return admin_url( 'admin.php?page=formidable&frm_action=edit&id=' . $id );
		}
		return '';
	}

	/** A switch: a real checkbox with its label, styled as a toggle. */
	private static function toggle( $name, $checked, $label, $id ) {
		?>
		<label class="fc-switch" for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?>>
			<span class="fc-switch-ui" aria-hidden="true"></span>
			<span class="fc-switch-l"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	private static function page_forms() {
		$o      = Formconfirmed_Core::opt();
		$labels = Formconfirmed_Core::labels();
		$notes  = array(
			'elementor'    => __( 'Every Elementor Pro form on the site.', 'formconfirmed' ),
			'comments'     => __( 'The comment form of your theme. Logged-in moderators are never checked.', 'formconfirmed' ),
			'register'     => __( 'wp-login.php?action=register. During an outage of the service a registration is refused and the visitor can try again.', 'formconfirmed' ),
			'woo_register' => __( 'The registration on the WooCommerce "My account" page (not the account creation in the checkout).', 'formconfirmed' ),
			'login'        => __( 'Off by default. Only "block" stops a login with the correct password; when the service gives no clear answer, the password decides.', 'formconfirmed' ),
			'gravityforms' => __( 'Messages that are not passed are filed under Entries -> Spam.', 'formconfirmed' ),
		);
		?>
		<p class="fc-lead"><?php esc_html_e( 'Choose where formconfirmed checks submissions. Switch a form plugin on or off as a whole, or single forms inside it.', 'formconfirmed' ); ?></p>
		<?php
		$places = 0;
		$guard  = count( self::protected_list() );
		foreach ( Formconfirmed_Core::ADAPTERS as $a ) {
			if ( Formconfirmed_Core::available( $a ) ) {
				$places += in_array( $a, Formconfirmed_Core::PER_FORM, true ) ? count( Formconfirmed_Core::forms_of( $a ) ) : 1;
			}
		}
		?>
		<?php if ( $places ) : ?>
			<div class="fc-card fc-card-tight fc-summary" data-fc-summary data-fc-saved="<?php echo esc_attr( (string) $guard ); ?>" data-fc-places="<?php echo esc_attr( (string) $places ); ?>">
				<span class="fc-meter" aria-hidden="true"><span class="fc-meter-fill" style="width:<?php echo esc_attr( (string) round( $guard / $places * 100 ) ); ?>%"></span><span class="fc-meter-ghost"></span></span>
				<span class="fc-summary-live" data-fc-summary-live aria-live="polite"></span>
				<span>
					<?php
					/* translators: 1: number of protected forms and places, 2: number of forms and places on this site */
					echo esc_html( sprintf( __( '%1$d of %2$d forms and places on this site are protected (saved state).', 'formconfirmed' ), $guard, $places ) );
					?>
				</span>
			</div>
		<?php endif; ?>
		<div class="fc-toolbar" data-fc-toolbar hidden>
			<label class="fc-search">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Search forms', 'formconfirmed' ); ?></span>
				<input type="search" data-fc-search placeholder="<?php esc_attr_e( 'Search forms', 'formconfirmed' ); ?>" aria-keyshortcuts="/" autocomplete="off">
				<kbd class="fc-kbd" title="<?php esc_attr_e( 'Press / to search', 'formconfirmed' ); ?>">/</kbd>
			</label>
			<div class="fc-chips" role="group" aria-label="<?php esc_attr_e( 'Show forms', 'formconfirmed' ); ?>">
				<button type="button" class="fc-chip" data-fc-show="all" aria-pressed="true"><?php esc_html_e( 'All', 'formconfirmed' ); ?></button>
				<button type="button" class="fc-chip" data-fc-show="on" aria-pressed="false"><span class="fc-dot fc-dot-ok" aria-hidden="true"></span><?php esc_html_e( 'Protected', 'formconfirmed' ); ?></button>
				<button type="button" class="fc-chip" data-fc-show="off" aria-pressed="false"><span class="fc-dot fc-dot-off" aria-hidden="true"></span><?php esc_html_e( 'Not protected', 'formconfirmed' ); ?></button>
			</div>
			<p class="fc-toolbar-count" data-fc-shown role="status"></p>
		</div>
		<div class="fc-card fc-empty fc-no-match" data-fc-nomatch hidden>
			<svg class="fc-empty-art" viewBox="0 0 64 48" aria-hidden="true" focusable="false"><rect x="6" y="8" width="40" height="30" rx="4" fill="none" stroke="currentColor" stroke-width="2.5"/><path d="M14 18h24M14 25h16" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><circle cx="46" cy="32" r="9" fill="#fff" stroke="currentColor" stroke-width="2.5"/><path d="M52.5 38.5 58 44" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
			<p class="fc-empty-title"><?php esc_html_e( 'No form matches.', 'formconfirmed' ); ?></p>
			<p><button type="button" class="button" data-fc-reset><?php esc_html_e( 'Show all forms', 'formconfirmed' ); ?></button></p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fc-forms-form>
			<?php wp_nonce_field( 'formconfirmed_save_forms' ); ?>
			<input type="hidden" name="action" value="formconfirmed_save_forms">
			<div class="fc-card fc-card-tight">
				<?php self::toggle( 'new_forms', $o['new_forms'], __( 'Protect new forms automatically', 'formconfirmed' ), 'fc-new-forms' ); ?>
				<p class="description"><?php esc_html_e( 'Applies to forms you create later in Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Formidable.', 'formconfirmed' ); ?></p>
			</div>
			<?php foreach ( Formconfirmed_Core::ADAPTERS as $a ) : ?>
				<?php
				$avail = Formconfirmed_Core::available( $a );
				$forms = in_array( $a, Formconfirmed_Core::PER_FORM, true ) ? Formconfirmed_Core::forms_of( $a ) : array();
				?>
				<section class="fc-card fc-place<?php echo $avail ? '' : ' fc-place-off'; ?>" aria-labelledby="fc-h-<?php echo esc_attr( $a ); ?>" data-fc-adapter="<?php echo esc_attr( $a ); ?>" data-fc-perform="<?php echo in_array( $a, Formconfirmed_Core::PER_FORM, true ) ? '1' : '0'; ?>" data-fc-avail="<?php echo $avail ? '1' : '0'; ?>" data-fc-name="<?php echo esc_attr( $labels[ $a ] ); ?>">
					<div class="fc-place-head">
						<h2 id="fc-h-<?php echo esc_attr( $a ); ?>"><?php echo esc_html( $labels[ $a ] ); ?>
							<?php if ( $avail && $forms ) : ?>
								<?php $on_forms = count( array_filter( array_keys( $forms ), function ( $id ) use ( $a ) { return Formconfirmed_Core::form_enabled( $a, $id ); } ) ); ?>
								<span class="fc-badge fc-badge-<?php echo esc_attr( in_array( $a, $o['adapters'], true ) && $on_forms ? 'on' : 'off' ); ?>" data-fc-badge data-fc-total="<?php echo esc_attr( (string) count( $forms ) ); ?>">
									<?php
									/* translators: 1: number of protected forms, 2: number of forms */
									echo esc_html( sprintf( __( '%1$d of %2$d forms', 'formconfirmed' ), in_array( $a, $o['adapters'], true ) ? $on_forms : 0, count( $forms ) ) );
									?>
								</span>
							<?php endif; ?>
						</h2>
						<?php if ( $avail ) : ?>
							<?php self::toggle( 'adapters[' . $a . ']', in_array( $a, $o['adapters'], true ), __( 'Protect', 'formconfirmed' ), 'fc-a-' . $a ); ?>
						<?php else : ?>
							<span class="fc-muted"><span class="dashicons dashicons-<?php echo 'register' === $a ? 'lock' : 'admin-plugins'; ?>" aria-hidden="true"></span> <?php echo 'register' === $a ? esc_html__( 'Registration is closed on this site (Settings -> General).', 'formconfirmed' ) : esc_html__( 'Not installed', 'formconfirmed' ); ?></span>
							<?php if ( in_array( $a, $o['adapters'], true ) ) : ?>
								<input type="hidden" name="adapters[<?php echo esc_attr( $a ); ?>]" value="1">
							<?php endif; ?>
						<?php endif; ?>
					</div>
					<?php if ( $avail && isset( $notes[ $a ] ) ) : ?>
						<p class="description"><?php echo esc_html( $notes[ $a ] ); ?></p>
					<?php endif; ?>
					<?php if ( $avail && in_array( $a, Formconfirmed_Core::PER_FORM, true ) ) : ?>
						<?php if ( ! $forms ) : ?>
							<p class="fc-muted"><?php esc_html_e( 'No forms yet.', 'formconfirmed' ); ?></p>
						<?php else : ?>
							<table class="widefat striped fc-forms">
								<thead><tr><th scope="col"><?php esc_html_e( 'Protected', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'Form', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'ID', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'Dashboard form ID', 'formconfirmed' ); ?></th></tr></thead>
								<tbody>
								<?php foreach ( $forms as $id => $title ) : ?>
									<tr data-fc-row data-fc-name="<?php echo esc_attr( $title ); ?>">
										<td>
											<input type="hidden" name="seen[<?php echo esc_attr( $a ); ?>][]" value="<?php echo esc_attr( $id ); ?>">
											<?php self::toggle( 'forms[' . $a . '][' . $id . ']', Formconfirmed_Core::form_enabled( $a, $id ), '', 'fc-f-' . $a . '-' . $id ); ?>
										</td>
										<td><label for="<?php echo esc_attr( 'fc-f-' . $a . '-' . $id ); ?>"><?php echo esc_html( $title ); ?></label>
											<?php $edit = self::edit_url( $a, $id ); ?>
											<?php if ( $edit ) : ?>
												<a class="fc-edit" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'formconfirmed' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
											<?php endif; ?>
										</td>
										<td><code><?php echo esc_html( $id ); ?></code></td>
										<td><?php self::form_reference( $a, $id, $title ); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					<?php elseif ( $avail && in_array( $a, array( 'comments','register','woo_register','login' ), true ) ) : ?>
						<p><?php esc_html_e( 'Dashboard form ID', 'formconfirmed' ); ?></p><?php self::form_reference( $a, 0, $labels[$a] ); ?>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			<div class="fc-card fc-card-tight">
				<h2><?php esc_html_e( 'Forms of your own', 'formconfirmed' ); ?></h2>
				<p><?php esc_html_e( 'Theme forms or forms of other plugins: put the shortcode [formconfirmed] into the form and check the submission with formconfirmed_check().', 'formconfirmed' ); ?>
				<a href="<?php echo esc_url( self::url( array( 'tab' => 'developers' ) ) ); ?>"><?php esc_html_e( 'How it works', 'formconfirmed' ); ?></a></p>
			</div>
			<div class="fc-savebar" data-fc-savebar hidden>
				<span class="fc-savebar-text"><span class="dashicons dashicons-edit" aria-hidden="true"></span> <span data-fc-savebar-text></span></span>
				<button type="button" class="button" data-fc-undo><?php esc_html_e( 'Undo changes', 'formconfirmed' ); ?></button>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save forms', 'formconfirmed' ); ?></button>
			</div>
			<?php submit_button( __( 'Save forms', 'formconfirmed' ) ); ?>
		</form>
		<?php
	}

	/**
	 * "What happens to a submission": the four answers of the service and where each one ends, after the saved
	 * settings. With the script it follows the switches above before they are saved. Counts come from the saved
	 * counters of this site; nothing is fetched.
	 *
	 * @param array $o Options.
	 */
	private static function flow_preview( $o ) {
		$s         = $o['stats'];
		$delegated = Formconfirmed_Backup::delegated();
		$hold      = 'reject' !== $o['uncertain'];
		$backup    = $delegated || ! empty( $o['backup'] );
		$t_hold    = __( 'Held for review (14 days)', 'formconfirmed' );
		$t_reject  = __( 'Refused, a copy is kept', 'formconfirmed' );
		$t_c_on    = __( 'The service checks the token, the e-mail address, the name and the message text.', 'formconfirmed' );
		$t_c_off   = __( 'The service checks the token and the e-mail address; the message text stays on this site.', 'formconfirmed' );
		$so_far = static function ( $n ) {
			/* translators: %s: number of messages */
			return sprintf( _n( '%s so far', '%s so far', (int) $n, 'formconfirmed' ), number_format_i18n( (int) $n ) );
		};
		$unclear = static function () use ( $hold, $t_hold, $t_reject ) {
			?>
			<span class="fc-flow-node fc-flow-out fc-flow-unclear <?php echo esc_attr( $hold ? 'fc-tone-warn' : 'fc-tone-bad' ); ?>" data-fc-hold="<?php echo esc_attr( $t_hold ); ?>" data-fc-reject="<?php echo esc_attr( $t_reject ); ?>"><?php echo esc_html( $hold ? $t_hold : $t_reject ); ?></span>
			<?php
		};
		?>
		<section class="fc-card fc-flow" aria-labelledby="fc-flow-title" data-fc-flow data-fc-delegated="<?php echo $delegated ? '1' : '0'; ?>">
			<div class="fc-card-head">
				<h2 id="fc-flow-title"><span class="dashicons dashicons-randomize" aria-hidden="true"></span> <?php esc_html_e( 'What happens to a submission', 'formconfirmed' ); ?></h2>
				<span class="fc-badge fc-badge-waiting" data-fc-flow-unsaved hidden><?php esc_html_e( 'Preview - not saved yet', 'formconfirmed' ); ?></span>
			</div>
			<p class="fc-flow-check"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span> <span data-fc-content-on="<?php echo esc_attr( $t_c_on ); ?>" data-fc-content-off="<?php echo esc_attr( $t_c_off ); ?>"><?php echo esc_html( ! empty( $o['content'] ) ? $t_c_on : $t_c_off ); ?></span></p>
			<ol class="fc-flow-rows" aria-live="polite">
				<li class="fc-flow-row">
					<span class="fc-flow-node fc-flow-in fc-tone-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Answer: allow', 'formconfirmed' ); ?></span>
					<span class="fc-flow-arrow" aria-hidden="true"></span>
					<span class="fc-flow-node fc-flow-out fc-tone-ok"><?php esc_html_e( 'Delivered', 'formconfirmed' ); ?></span>
					<span class="fc-flow-n"><?php echo esc_html( $so_far( $s['allow'] ) ); ?></span>
				</li>
				<li class="fc-flow-row">
					<span class="fc-flow-node fc-flow-in fc-tone-bad"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span> <?php esc_html_e( 'Answer: block', 'formconfirmed' ); ?></span>
					<span class="fc-flow-arrow" aria-hidden="true"></span>
					<span class="fc-flow-node fc-flow-out fc-tone-bad"><?php echo esc_html( $t_reject ); ?></span>
					<span class="fc-flow-n"><?php echo esc_html( $so_far( $s['block'] ) ); ?></span>
				</li>
				<li class="fc-flow-row">
					<span class="fc-flow-node fc-flow-in fc-tone-warn"><span class="dashicons dashicons-flag" aria-hidden="true"></span> <?php esc_html_e( 'Answer: flag', 'formconfirmed' ); ?></span>
					<span class="fc-flow-arrow" aria-hidden="true"></span>
					<?php $unclear(); ?>
					<span class="fc-flow-n"><?php echo esc_html( $so_far( $s['flag'] ) ); ?></span>
				</li>
				<li class="fc-flow-row fc-flow-row-split">
					<span class="fc-flow-node fc-flow-in fc-tone-gray"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <?php esc_html_e( 'No clear answer', 'formconfirmed' ); ?></span>
					<span class="fc-flow-n fc-flow-n-in"><?php echo esc_html( $so_far( $s['unreachable'] ) ); ?></span>
					<span class="fc-flow-arrow" aria-hidden="true"></span>
					<span class="fc-flow-branch">
						<span class="fc-flow-node fc-flow-mid<?php echo $backup ? '' : ' is-off'; ?>" data-fc-backup-node>
							<span class="dashicons dashicons-backup" aria-hidden="true"></span>
							<span data-fc-backup-on="<?php echo esc_attr( $delegated ? __( 'Backup check: formexposed protection layer', 'formconfirmed' ) : __( 'Backup check on this site', 'formconfirmed' ) ); ?>" data-fc-backup-off="<?php esc_attr_e( 'Backup check off', 'formconfirmed' ); ?>"><?php echo esc_html( $backup ? ( $delegated ? __( 'Backup check: formexposed protection layer', 'formconfirmed' ) : __( 'Backup check on this site', 'formconfirmed' ) ) : __( 'Backup check off', 'formconfirmed' ) ); ?></span>
						</span>
						<span class="fc-flow-sub" data-fc-backup-pass<?php echo $backup ? '' : ' hidden'; ?>>
							<span class="fc-flow-label"><?php esc_html_e( 'passed', 'formconfirmed' ); ?></span>
							<span class="fc-flow-arrow" aria-hidden="true"></span>
							<span class="fc-flow-node fc-flow-out fc-tone-ok"><?php esc_html_e( 'Delivered', 'formconfirmed' ); ?></span>
							<span class="fc-flow-n"><?php echo esc_html( $so_far( $s['fallback'] ) ); ?></span>
						</span>
						<span class="fc-flow-sub">
							<span class="fc-flow-label" data-fc-backup-fail-label<?php echo $backup ? '' : ' hidden'; ?>><?php esc_html_e( 'not passed', 'formconfirmed' ); ?></span>
							<span class="fc-flow-arrow" aria-hidden="true"></span>
							<?php $unclear(); ?>
						</span>
					</span>
				</li>
			</ol>
		</section>
		<?php
	}

	private static function page_settings() {
		$o = Formconfirmed_Core::opt();
		?>
		<?php Formconfirmed_Connect::panel(); ?>
		<?php if ( self::formexposed_linked() ) : ?>
		<div class="fc-card fc-card-tight">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'formconfirmed_connect' ); ?>
				<input type="hidden" name="action" value="formconfirmed_connect">
				<p><button class="button button-primary"><?php esc_html_e( 'Get keys from my account', 'formconfirmed' ); ?></button>
				<span class="description"><?php esc_html_e( 'This site is connected to your account through the formexposed plugin: one click creates the protected site (or a new secret key for it) and fills in the keys.', 'formconfirmed' ); ?></span></p>
			</form>
		</div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'formconfirmed_save' ); ?>
			<input type="hidden" name="action" value="formconfirmed_save">
			<div class="fc-card">
				<h2><span class="dashicons dashicons-admin-network" aria-hidden="true"></span> <?php esc_html_e( 'Keys', 'formconfirmed' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Both keys are shown in your account under Protection.', 'formconfirmed' ); ?>
					<a href="<?php echo esc_url( FORMCONFIRMED_APP . ( Formconfirmed_Core::on() ? '/protection' : '/register' ) ); ?>" target="_blank" rel="noopener"><?php echo Formconfirmed_Core::on() ? esc_html__( 'Open your account', 'formconfirmed' ) : esc_html__( 'Create a free account', 'formconfirmed' ); ?></a>
				</p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="fc-site"><?php esc_html_e( 'Site key', 'formconfirmed' ); ?></label></th>
						<td><input type="text" id="fc-site" name="site_key" class="regular-text code" value="<?php echo esc_attr( $o['site_key'] ); ?>" autocomplete="off" spellcheck="false" placeholder="fcp_pub_...">
						<p class="description"><?php esc_html_e( 'Public, printed in the form.', 'formconfirmed' ); ?></p></td></tr>
					<tr><th scope="row"><label for="fc-secret"><?php esc_html_e( 'Secret key', 'formconfirmed' ); ?></label></th>
						<td><span class="fc-secret"><input id="fc-secret" name="secret" type="password" class="regular-text code" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $o['secret'] ? esc_attr__( 'saved - leave empty to keep', 'formconfirmed' ) : 'fcp_sec_...'; ?>"><button type="button" class="button fc-reveal" aria-controls="fc-secret" aria-pressed="false" hidden><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Show the entered key', 'formconfirmed' ); ?></span></button></span>
							<span class="fc-badge fc-badge-<?php echo $o['secret'] ? 'on' : 'off'; ?>"><?php echo $o['secret'] ? esc_html__( 'Saved', 'formconfirmed' ) : esc_html__( 'Not set', 'formconfirmed' ); ?></span>
						<?php if ( $o['secret'] ) : ?>
							<label class="fc-block"><input type="checkbox" name="remove_keys" value="1"> <?php esc_html_e( 'Remove both keys (switches the protection off)', 'formconfirmed' ); ?></label>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Only this server uses it, when it asks the service about a submission. It is never printed on your pages.', 'formconfirmed' ); ?></p></td></tr>
				</table>
			</div>
			<div class="fc-card">
				<h2><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Checks', 'formconfirmed' ); ?></h2>
				<div class="fc-row">
					<?php self::toggle( 'content', $o['content'], __( 'Check names and message text', 'formconfirmed' ), 'fc-content' ); ?>
					<p class="description"><?php esc_html_e( 'Sends the mapped name and message text along: spam filter in every plan, AI check where your plan includes it. Processed briefly on the service servers. AI checks use a temporary internal queue.', 'formconfirmed' ); ?></p>
				</div>
				<div class="fc-row">
					<?php self::toggle( 'backup', $o['backup'], __( 'Backup check on this site', 'formconfirmed' ), 'fc-backup' ); ?>
					<p class="description"><?php esc_html_e( 'An independent check on your own server, so contact messages and comments are still delivered when the service cannot give a clear answer (outage, network filter). It adds a small proof of work from this site to protected forms.', 'formconfirmed' ); ?>
					<?php if ( Formconfirmed_Backup::delegated() ) : ?>
						<?php esc_html_e( 'Not needed here: the protection layer of the formexposed plugin already does this on every form.', 'formconfirmed' ); ?>
					<?php endif; ?>
					</p>
				</div>
			</div>
			<div class="fc-card">
				<h2><span class="dashicons dashicons-flag" aria-hidden="true"></span> <?php esc_html_e( 'Not a clear pass', 'formconfirmed' ); ?></h2>
				<fieldset>
					<legend class="description"><?php esc_html_e( 'When the service flags a message as suspicious, or gives no clear answer and the backup check did not pass:', 'formconfirmed' ); ?></legend>
					<label class="fc-choice"><input type="radio" name="uncertain" value="hold" <?php checked( 'hold', $o['uncertain'] ); ?>>
						<span><strong><?php esc_html_e( 'Hold for review', 'formconfirmed' ); ?></strong> <?php esc_html_e( '(recommended) - the message waits 14 days under Held messages and is delivered with one click; comments wait for moderation. Contact Form 7 and WPForms show the visitor the normal confirmation; Elementor, Fluent Forms and Formidable cannot hold a message back, there the visitor sees an error.', 'formconfirmed' ); ?></span></label>
					<label class="fc-choice"><input type="radio" name="uncertain" value="reject" <?php checked( 'reject', $o['uncertain'] ); ?>>
						<span><strong><?php esc_html_e( 'Refuse', 'formconfirmed' ); ?></strong> <?php esc_html_e( '- the visitor sees an error and can try again; comments go to spam. A copy still waits under Held messages.', 'formconfirmed' ); ?></span></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Never: let it through unseen. Registrations are always refused in that case; logins are decided by the password.', 'formconfirmed' ); ?></p>
			</div>
			<?php self::flow_preview( $o ); ?>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function cleanup_notice() {
		$s = Formconfirmed_Held::maintenance_status();
		echo '<div class="fc-card fc-card-tight"><h2><span class="dashicons dashicons-trash" aria-hidden="true"></span> ' . esc_html__( 'Local quarantine cleanup', 'formconfirmed' ) . '</h2>';
		if ( ! $s['available'] ) {
			echo '<p>' . esc_html__( 'Cleanup status is unavailable. Check the local database.', 'formconfirmed' ) . '</p></div>';
			return;
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$last = $s['last_success'] ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $s['last_success'] ), $format ) : __( 'Not run yet', 'formconfirmed' );
		$next = $s['next_run'] ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $s['next_run'] ), $format ) : __( 'Not scheduled', 'formconfirmed' );
		echo '<ul class="fc-stats">';
		/* translators: 1: count of messages older than retention limit */
		echo '<li class="' . ( $s['overdue'] ? 'fc-stat-warn' : '' ) . '"><span class="dashicons dashicons-' . ( $s['overdue'] ? 'warning' : 'yes-alt' ) . '" aria-hidden="true"></span> ' . esc_html( sprintf( __( 'Messages older than 14 days: %1$d', 'formconfirmed' ), $s['overdue'] ) ) . '</li>';
		/* translators: 1: local date/time or not run yet */
		echo '<li><span class="dashicons dashicons-backup" aria-hidden="true"></span> ' . esc_html( sprintf( __( 'Last successful cleanup batch: %1$s', 'formconfirmed' ), $last ) ) . '</li>';
		/* translators: 1: local date/time or not scheduled */
		echo '<li><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> ' . esc_html( sprintf( __( 'Next cleanup: %1$s', 'formconfirmed' ), $next ) ) . '</li>';
		echo '</ul>';
		if ( $s['failed'] ) { echo '<p>' . esc_html__( 'Some entries could not be removed. A later batch will retry; check storage if this persists.', 'formconfirmed' ) . '</p>'; }
		echo '<p class="description">' . esc_html__( 'Cleanup runs in batches of at most 100 messages. On low-traffic sites, configure a system scheduler for WordPress cron as described in the plugin readme.', 'formconfirmed' ) . '</p></div>';
	}

	private static function page_held() {
		self::cleanup_notice();
		if ( Formconfirmed_Held::external() ) {
			echo '<div class="fc-card"><p>' . esc_html__( 'The formexposed plugin is active: held messages wait in its quarantine (Settings -> formexposed -> Quarantine), together with the messages its protection layer stopped.', 'formconfirmed' ) . '</p></div>';
			return;
		}
		/* translators: 1: number of days, 2: e-mail address */
		echo '<p class="fc-lead">' . esc_html( sprintf( __( 'Messages that were not passed wait here for %1$d days. "Send" passes one to the mailer for %2$s; this does not confirm delivery.', 'formconfirmed' ), Formconfirmed_Held::DAYS, Formconfirmed_Held::recipient() ) ) . '</p>';
		$filters = Formconfirmed_Held::filters( array( 'status' => self::query_arg( 'held_status' ), 'form' => self::query_arg( 'held_form' ), 'after' => self::query_arg( 'held_after' ), 'before' => self::query_arg( 'held_before' ) ) );
		$page = max( 1, absint( self::query_arg( 'held_page' ) ) );
		$list = Formconfirmed_Held::listing( $filters, $page, 50 ); $rows = $list['rows'];
		self::held_filters( $filters ); self::held_pagination( $list );
		echo '<p class="description">' . esc_html__( 'Rate a message explicitly as Not spam or Spam. Only its opaque check ID and your rating are sent to the service. Sending or deleting a message does not rate it. Older messages without a check ID cannot be rated.', 'formconfirmed' ) . '</p>';
		if ( ! $rows ) {
			echo '<div class="fc-card fc-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><p class="fc-empty-title">' . esc_html__( 'No held messages.', 'formconfirmed' ) . '</p>';
			echo '<p>' . esc_html__( 'Messages land here when the service flags them, blocks them, or gives no clear answer and the backup check did not pass. Nothing waits for review right now.', 'formconfirmed' ) . '</p></div>';
			return;
		}
		$tones = array( 'bad' => 0, 'warn' => 0, 'gray' => 0 );
		foreach ( $rows as $r ) {
			++$tones[ self::reason_tone( $r['reason'] ) ];
		}
		$tone_labels = array(
			'bad'  => __( 'Blocked by the service', 'formconfirmed' ),
			'warn' => __( 'Flagged as suspicious', 'formconfirmed' ),
			'gray' => __( 'No clear answer', 'formconfirmed' ),
		);
		?>
		<div class="fc-card fc-card-tight fc-held-summary" data-fc-held-summary>
			<h2 class="fc-held-summary-title"><?php esc_html_e( 'Why the messages on this page were held', 'formconfirmed' ); ?></h2>
			<div class="fc-dist-bar" aria-hidden="true">
				<?php foreach ( $tones as $tone => $n ) : ?>
					<?php if ( $n ) : ?>
						<span class="fc-seg-<?php echo esc_attr( $tone ); ?>" style="flex-grow:<?php echo esc_attr( (string) $n ); ?>"></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<ul class="fc-legend">
				<?php foreach ( $tones as $tone => $n ) : ?>
					<?php if ( $n ) : ?>
						<li><span class="fc-legend-item" data-fc-reason="<?php echo esc_attr( $tone ); ?>"><span class="fc-dot fc-dot-<?php echo esc_attr( $tone ); ?>" aria-hidden="true"></span> <?php echo esc_html( $tone_labels[ $tone ] ); ?> <strong><?php echo esc_html( number_format_i18n( $n ) ); ?></strong></span></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</div>
		<div class="fc-table-scroll"><table class="widefat striped fc-held">
			<thead><tr><th scope="col"><?php esc_html_e( 'Received', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'Form', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'Why', 'formconfirmed' ); ?></th><th scope="col"><?php esc_html_e( 'Message', 'formconfirmed' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'formconfirmed' ); ?></span></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<?php $left = self::days_left( $r['date'] ); ?>
				<tr data-fc-reason="<?php echo esc_attr( self::reason_tone( $r['reason'] ) ); ?>">
					<td><?php self::when( (int) strtotime( $r['date'] . ' UTC' ) ); ?>
						<span class="fc-ago"><?php echo esc_html( self::ago( strtotime( $r['date'] . ' UTC' ) ) ); ?></span>
						<span class="fc-keep<?php echo $left <= 3 ? ' is-soon' : ''; ?>">
							<span class="fc-keep-bar" aria-hidden="true"><span style="<?php echo esc_attr( 'width:' . round( $left / Formconfirmed_Held::DAYS * 100 ) . '%' ); ?>"></span></span>
							<?php
							echo esc_html(
								$left > 0
									/* translators: %d: number of days until the held message is removed */
									? sprintf( _n( 'Removed in %d day', 'Removed in %d days', $left, 'formconfirmed' ), $left )
									: __( 'Removed with the next cleanup', 'formconfirmed' )
							);
							?>
						</span></td>
					<td><span class="fc-form-name"><?php echo esc_html( $r['form'] ); ?></span></td>
					<td><?php $why = array( self::reason_tone( $r['reason'] ), array( 'bad' => 'dismiss', 'warn' => 'flag', 'gray' => 'warning' )[ self::reason_tone( $r['reason'] ) ] ); ?>
						<span class="fc-why fc-why-<?php echo esc_attr( $why[0] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $why[1] ); ?>" aria-hidden="true"></span> <?php echo esc_html( Formconfirmed_Held::reason_text( $r['reason'] ) ); ?></span></td>
					<td>
						<?php foreach ( $r['pairs'] as $pair ) : ?>
							<div><strong><?php echo esc_html( (string) $pair[0] ); ?>:</strong> <?php echo esc_html( wp_trim_words( (string) $pair[1], 40 ) ); ?></div>
						<?php endforeach; ?>
					</td>
					<td class="fc-nowrap">
						<?php if ( $r['released'] ) : ?>
							<span class="fc-badge fc-badge-on"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span> <?php esc_html_e( 'Passed to mailer', 'formconfirmed' ); ?></span>
						<?php elseif ( ! empty( $r['release_state'] ) ) : ?>
							<span class="fc-badge"><?php esc_html_e( 'Delivery pending or uncertain; check before resending.', 'formconfirmed' ); ?></span>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="formconfirmed_release">
								<input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
								<?php wp_nonce_field( 'formconfirmed_release_' . $r['id'] ); ?>
								<button class="button button-small button-primary" type="submit"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span> <?php esc_html_e( 'Send', 'formconfirmed' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( ! empty( $r['feedback_available'] ) ) : ?>
							<div class="fc-feedback" role="group" aria-label="<?php esc_attr_e( 'Rate this held message', 'formconfirmed' ); ?>">
							<?php foreach ( array( 'ham' => __( 'Not spam', 'formconfirmed' ), 'spam' => __( 'Spam', 'formconfirmed' ) ) as $label => $text ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="formconfirmed_feedback">
									<input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
									<input type="hidden" name="label" value="<?php echo esc_attr( $label ); ?>">
									<?php wp_nonce_field( 'formconfirmed_feedback_' . $r['id'] . '_' . $label ); ?>
									<button type="submit" class="button button-small" <?php disabled( $r['feedback'], $label ); ?>><?php echo esc_html( $text ); ?><?php echo $r['feedback'] === $label ? ' ✓' : ''; ?></button>
								</form>
							<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<a class="button button-small fc-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=formconfirmed_delete&id=' . $r['id'] ), 'formconfirmed_delete' ) ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span> <?php esc_html_e( 'Delete', 'formconfirmed' ); ?><span class="screen-reader-text"> <?php echo esc_html( $r['form'] ); ?></span></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php self::held_pagination( $list ); ?>
		<?php
	}

	/** Colour group of a reason: bad (blocked), warn (flagged) or gray (no clear answer). */
	private static function reason_tone( $reason ) {
		return 'fc_block' === $reason ? 'bad' : ( 'fc_flag' === $reason ? 'warn' : 'gray' );
	}

	/** Whole days a held message still waits before the cleanup removes it (0 = due). */
	private static function days_left( $date_gmt ) {
		$age = max( 0, time() - (int) strtotime( $date_gmt . ' UTC' ) );
		return max( 0, Formconfirmed_Held::DAYS - (int) floor( $age / DAY_IN_SECONDS ) );
	}

	private static function held_filters( $f ) {
		?><form method="get" action="<?php echo esc_url(admin_url('options-general.php')); ?>" class="fc-filter">
		<input type="hidden" name="page" value="formconfirmed"><input type="hidden" name="tab" value="held">
		<label><?php esc_html_e('Status','formconfirmed'); ?><select name="held_status"><?php foreach(array('all'=>__('All','formconfirmed'),'held'=>__('Waiting for review','formconfirmed'),'uncertain'=>__('Delivery uncertain','formconfirmed'),'sent'=>__('Passed to mailer','formconfirmed')) as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($f['status'],$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e('Form name','formconfirmed'); ?><input type="search" name="held_form" value="<?php echo esc_attr($f['form']); ?>" maxlength="100"></label>
		<label><?php esc_html_e('From (UTC)','formconfirmed'); ?><input type="date" name="held_after" value="<?php echo esc_attr($f['after']); ?>"></label>
		<label><?php esc_html_e('Through (UTC)','formconfirmed'); ?><input type="date" name="held_before" value="<?php echo esc_attr($f['before']); ?>"></label>
		<button class="button"><?php esc_html_e('Filter','formconfirmed'); ?></button><a class="button" href="<?php echo esc_url(self::url(array('tab'=>'held'))); ?>"><?php esc_html_e('Reset filters','formconfirmed'); ?></a></form><?php
	}

	private static function held_pagination( $list ) {
		$f=$list['filters'];$args=array('tab'=>'held','held_status'=>$f['status'],'held_form'=>$f['form'],'held_after'=>$f['after'],'held_before'=>$f['before']);
		echo '<nav class="fc-pagination" aria-label="'.esc_attr__('Held message pages','formconfirmed').'">';
		echo '<span>'.esc_html(sprintf(/* translators: 1: current page, 2: number of pages, 3: number of messages */ __('Page %1$d of %2$d — %3$d messages','formconfirmed'),$list['page'],$list['pages'],$list['total'])).'</span> ';
		if($list['page']>1)echo '<a class="button" rel="prev" href="'.esc_url(self::url(array_merge($args,array('held_page'=>$list['page']-1)))).'">'.esc_html__('Previous','formconfirmed').'</a> ';
		if($list['page']<$list['pages'])echo '<a class="button" rel="next" href="'.esc_url(self::url(array_merge($args,array('held_page'=>$list['page']+1)))).'">'.esc_html__('Next','formconfirmed').'</a>';
		echo '</nav>';
	}

	private static function page_fields() {
		$choices=array();$labels=Formconfirmed_Core::labels();
		foreach(Formconfirmed_Core::PER_FORM as $adapter)foreach(Formconfirmed_Core::forms_of($adapter) as $id=>$title)$choices[$adapter.':'.$id]=$labels[$adapter].' — '.$title;
		$pick=self::query_arg('mapping');
		if(!isset($choices[$pick]))$pick=$choices?array_key_first($choices):'';
		?><p class="fc-lead"><?php esc_html_e('Choose which fields supply the name, email and message. Only saved form definitions are shown; no visitor values are loaded. Automatic uses the detected field type and identifier.','formconfirmed'); ?></p>
		<form method="get" action="<?php echo esc_url(admin_url('options-general.php')); ?>" class="fc-filter"><input type="hidden" name="page" value="formconfirmed"><input type="hidden" name="tab" value="fields"><label><?php esc_html_e('Form','formconfirmed'); ?><select name="mapping"><?php foreach($choices as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($value,$pick); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label><button class="button"><?php esc_html_e('Show fields','formconfirmed'); ?></button></form>
		<p class="description"><?php esc_html_e('Hidden fields, passwords, uploads, sensitive identifiers and unknown field types stay excluded. Elementor uses its server-owned record definitions and the developer filter; this form selector covers the five plugins with a form catalogue.','formconfirmed'); ?></p><?php
		if(!$pick){echo '<p>'.esc_html__('No supported forms found.','formconfirmed').'</p>';return;}
		list($adapter,$id)=explode(':',$pick,2);$defs=Formconfirmed_Fields::definitions($adapter,(int)$id);$saved=Formconfirmed_Fields::saved_roles($adapter,(int)$id);
		?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="formconfirmed_save_fields"><input type="hidden" name="adapter" value="<?php echo esc_attr($adapter); ?>"><input type="hidden" name="form_id" value="<?php echo (int)$id; ?>"><?php wp_nonce_field('formconfirmed_fields_'.$adapter.'_'.$id); ?>
		<div class="fc-table-scroll"><table class="widefat striped fc-stack"><thead><tr><th scope="col"><?php esc_html_e('Field','formconfirmed'); ?></th><th scope="col"><?php esc_html_e('Type','formconfirmed'); ?></th><th scope="col"><?php esc_html_e('Use as','formconfirmed'); ?></th><th scope="col"><?php esc_html_e('Detected use','formconfirmed'); ?></th></tr></thead><tbody>
		<?php foreach($defs as $field):$fid=(string)$field['id'];$allowed=Formconfirmed_Fields::eligible($field);$probe=$field;$probe['value']='preview@example.invalid';$mapped=Formconfirmed_Fields::map(array($probe),$adapter,(int)$id);$detected=$mapped['name']!==''?__('Name','formconfirmed'):($mapped['content']!==''?__('Message','formconfirmed'):($mapped['email']!==''?__('Email','formconfirmed'):__('Not sent for the text check','formconfirmed'))); ?>
		<tr><th scope="row"><?php $flabel=(string)($field['label']??$fid); echo esc_html($flabel); if($flabel!==$fid): ?><br><code><?php echo esc_html($fid); ?></code><?php endif; ?></th><td data-label="<?php esc_attr_e('Type','formconfirmed'); ?>"><?php echo esc_html($field['type']); ?></td><td data-label="<?php esc_attr_e('Use as','formconfirmed'); ?>"><?php if($allowed): ?><select aria-label="<?php echo esc_attr(sprintf(/* translators: %s: field label */ __('Role for %s','formconfirmed'),$field['label']??$fid)); ?>" name="roles[<?php echo esc_attr($fid); ?>]"><?php foreach(array('auto'=>__('Automatic','formconfirmed'),'name'=>__('Name','formconfirmed'),'email'=>__('Email','formconfirmed'),'content'=>__('Message','formconfirmed'),'ignore'=>__('Ignore','formconfirmed')) as $role=>$label): ?><option value="<?php echo esc_attr($role); ?>" <?php selected($saved[$fid]??'auto',$role); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select><?php else:esc_html_e('Excluded','formconfirmed');endif; ?></td><td data-label="<?php esc_attr_e('Detected use','formconfirmed'); ?>"><?php echo esc_html($allowed?$detected:__('Excluded','formconfirmed')); ?></td></tr><?php endforeach; ?>
		</tbody></table></div><?php submit_button(__('Save field mapping','formconfirmed')); ?></form><?php
	}

	public static function action_save_fields() {
		if(!current_user_can('manage_options'))wp_die(esc_html__('Not allowed.','formconfirmed'));
		if(!self::is_post())wp_die(esc_html__('Use the save button.','formconfirmed'));
		$adapter=isset($_POST['adapter'])&&is_string($_POST['adapter'])?sanitize_key(wp_unslash($_POST['adapter'])):'';
		$id=isset($_POST['form_id'])&&is_scalar($_POST['form_id'])?absint($_POST['form_id']):0;
		check_admin_referer('formconfirmed_fields_'.$adapter.'_'.$id);
		$posted=isset($_POST['roles'])&&is_array($_POST['roles'])?map_deep(wp_unslash($_POST['roles']),'sanitize_text_field'):array();
		$ok=Formconfirmed_Fields::save_roles($adapter,$id,$posted);
		set_transient('formconfirmed_msg',array($ok?'ok':'error',$ok?__('Field mapping saved. Clear the page cache if your form changed.','formconfirmed'):__('The form could not be found. No mapping was saved.','formconfirmed')),120);
		wp_safe_redirect(self::url(array('tab'=>'fields','mapping'=>$adapter.':'.$id)));exit;
	}

	private static function page_developers() {
		$php = "<?php\n"
			. "// In the form (inside <form>):\n"
			. "echo formconfirmed_widget( 'contact' );   // same as the shortcode [formconfirmed]\n\n"
			. "// In the handler of the form:\n"
			. "\$r = formconfirmed_check( array(\n"
			. "    'purpose' => 'contact',\n"
			. "    'content' => \$message,            // optional, for the content check\n"
			. "    'email'   => \$email,              // optional\n"
			. "    'name'    => \$name,               // optional, for the name check\n"
			. "    'form'    => 'Callback form',      // optional: keep a copy when not passed ...\n"
			. "    'fields'  => array( array( 'Name', \$name ), array( 'Message', \$message ) ), // ... with these fields\n"
			. ") );\n"
			. "if ( \$r['pass'] ) {\n"
			. "    // send or store the message\n"
			. "} elseif ( 'hold' === \$r['decision'] ) {\n"
			. "    // not sure: keep it for review (a copy is under Held messages when 'form' and 'fields' were given)\n"
			. "} else {\n"
			. "    // refused: show \$r['message'] to the visitor\n"
			. '}';
		?>
		<p class="fc-lead"><?php esc_html_e( 'Protect forms that no supported form plugin renders: theme templates, landing pages, custom plugins.', 'formconfirmed' ); ?></p>
		<div class="fc-card">
			<h2><?php esc_html_e( 'Shortcode', 'formconfirmed' ); ?></h2>
			<p><?php esc_html_e( 'Inside the form, where the badge should appear:', 'formconfirmed' ); ?></p>
			<pre class="fc-code"><code>[formconfirmed]
[formconfirmed purpose="newsletter"]</code></pre>
			<p class="description"><?php esc_html_e( 'purpose binds the token to what the form is for (lower case letters, digits, - and _; default contact). Use the same purpose in formconfirmed_check(). The shortcode prints nothing while the keys are missing.', 'formconfirmed' ); ?></p>
		</div>
		<div class="fc-card">
			<h2><?php esc_html_e( 'PHP', 'formconfirmed' ); ?></h2>
			<pre class="fc-code"><code><?php echo esc_html( $php ); ?></code></pre>
			<p class="description"><?php esc_html_e( 'formconfirmed_check() follows the same rules as the built-in forms: a clear "allow" passes, "block" is refused, "flag" and no clear answer are held - unless the backup check on this site passed (contact and comment forms).', 'formconfirmed' ); ?></p>
		</div>
		<div class="fc-card">
			<h2>Contact Form 7</h2>
			<p><?php esc_html_e( 'The widget is added at the end of every protected form. To place it yourself, put the form tag into the form:', 'formconfirmed' ); ?></p>
			<pre class="fc-code"><code>[formconfirmed]</code></pre>
		</div>
		<div class="fc-card">
			<h2><?php esc_html_e( 'Filters and constants', 'formconfirmed' ); ?></h2>
			<table class="widefat striped fc-hooks">
				<tbody>
					<tr><td><code>formconfirmed_field_roles</code></td><td><?php esc_html_e( 'Override field roles by stable field ID: name, email, content or ignore. Arguments: roles, adapter and form ID. Excluded field types stay excluded.', 'formconfirmed' ); ?></td></tr>
					<tr><td><code>formconfirmed_client_ip</code></td><td><?php esc_html_e( 'The visitor\'s IP address, for sites behind a proxy or CDN.', 'formconfirmed' ); ?></td></tr>
					<tr><td><code>formconfirmed_held_recipient</code></td><td><?php esc_html_e( 'Where delivered held messages go (default: the site\'s e-mail address).', 'formconfirmed' ); ?></td></tr>
					<tr><td><code>formconfirmed_pow_max</code></td><td><?php esc_html_e( 'Difficulty of the proof of work of the backup check (default 50,000).', 'formconfirmed' ); ?></td></tr>
					<tr><td><code>FORMCONFIRMED_API</code></td><td><?php esc_html_e( 'wp-config.php: another instance of the service, for staging.', 'formconfirmed' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	// ------------------------------------------------------------------ actions

	public static function action_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_save' );
		$o        = Formconfirmed_Core::opt();
		$site_key = isset( $_POST['site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['site_key'] ) ) : '';
		$secret   = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';
		$o['site_key'] = preg_replace( '/[^a-z0-9_]/', '', strtolower( $site_key ) );
		if ( '' !== $secret ) {
			$o['secret'] = $secret;
		}
		if ( ! empty( $_POST['remove_keys'] ) ) {
			$o['site_key'] = '';
			$o['secret']   = '';
		}
		$o['content']   = ! empty( $_POST['content'] );
		$o['backup']    = ! empty( $_POST['backup'] );
		$uncertain      = isset( $_POST['uncertain'] ) ? sanitize_key( wp_unslash( $_POST['uncertain'] ) ) : 'hold';
		$o['uncertain'] = 'reject' === $uncertain ? 'reject' : 'hold';
		Formconfirmed_Core::save_opt( $o );
		$warn = '' !== $o['site_key'] && ! preg_match( '/^[a-z]{2,8}_pub_[a-f0-9]{24}$/', $o['site_key'] );
		set_transient( 'formconfirmed_msg', $warn ? array( 'warning', __( 'Saved. The site key does not look like a key of the service - please check it.', 'formconfirmed' ) ) : array( 'ok', __( 'Saved. If a page cache or CDN serves your pages, clear it so the forms show the change.', 'formconfirmed' ) ), 120 );
		wp_safe_redirect( self::url( array( 'tab' => 'settings' ) ) );
		exit;
	}

	/** Forms tab: form plugins on/off, single forms on/off, new forms. */
	public static function action_save_forms() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_save_forms' );
		$o        = Formconfirmed_Core::opt();
		$adapters = isset( $_POST['adapters'] ) && is_array( $_POST['adapters'] ) ? array_map( 'sanitize_key', array_keys( map_deep( wp_unslash( $_POST['adapters'] ), 'sanitize_key' ) ) ) : array();
		$o['adapters']  = array_values( array_intersect( Formconfirmed_Core::ADAPTERS, $adapters ) );
		$o['new_forms'] = ! empty( $_POST['new_forms'] );
		$seen           = isset( $_POST['seen'] ) && is_array( $_POST['seen'] ) ? map_deep( wp_unslash( $_POST['seen'] ), 'absint' ) : array();
		$on             = isset( $_POST['forms'] ) && is_array( $_POST['forms'] ) ? map_deep( wp_unslash( $_POST['forms'] ), 'absint' ) : array();
		foreach ( Formconfirmed_Core::PER_FORM as $a ) {
			if ( empty( $seen[ $a ] ) || ! is_array( $seen[ $a ] ) ) {
				continue;   // not shown (plugin not installed): keep what was saved
			}
			foreach ( $seen[ $a ] as $id ) {
				$id = (string) absint( $id );
				if ( '0' === $id ) {
					continue;
				}
				$o['forms'][ $a ][ $id ] = ! empty( $on[ $a ][ $id ] );
			}
		}
		Formconfirmed_Core::save_opt( $o );
		set_transient( 'formconfirmed_msg', array( 'ok', __( 'Saved. If a page cache or CDN serves your pages, clear it so the forms show the change.', 'formconfirmed' ) ), 120 );
		wp_safe_redirect( self::url( array( 'tab' => 'forms' ) ) );
		exit;
	}

	/** "Test the connection": the health endpoint, the secret key (an empty response is refused, the code tells why), the backup check. */
	public static function action_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_test' );
		$h = wp_remote_get( FORMCONFIRMED_API . '/health', array( 'timeout' => Formconfirmed_Core::TIMEOUT ) );
		if ( is_wp_error( $h ) || 200 !== (int) wp_remote_retrieve_response_code( $h ) ) {
			/* translators: %s: error message or HTTP status */
			$msg = array( 'error', sprintf( __( 'The service did not answer (%s). Until it does, messages are delivered only if the backup check passed; otherwise they are held or refused.', 'formconfirmed' ), is_wp_error( $h ) ? __( 'network error', 'formconfirmed' ) : 'HTTP ' . (int) wp_remote_retrieve_response_code( $h ) ) );
		} else {
			$r     = wp_remote_post( FORMCONFIRMED_API . '/verify', array(
				'timeout' => Formconfirmed_Core::TIMEOUT,
				'body'    => array( 'secret' => Formconfirmed_Core::opt()['secret'], 'response' => '' ),
			) );
			$j     = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
			$codes = is_array( $j ) && isset( $j['error-codes'] ) ? array_filter( (array) $j['error-codes'], 'is_string' ) : array();
			if ( in_array( 'missing-input-response', $codes, true ) ) {
				$o          = Formconfirmed_Core::opt();
				$o['ok_at'] = time();
				Formconfirmed_Core::save_opt( $o );
				Formconfirmed_Core::report_integration( true );   // part of the connection test; starts the hourly report
				$msg = array( 'ok', __( 'Connected: the service answers and accepts the secret key.', 'formconfirmed' ) );
			} elseif ( $codes ) {
				$msg = array( 'error', self::problem_text( implode( ',', $codes ) ) );
			} else {
				$msg = array( 'error', __( 'The service gave an answer this plugin does not understand.', 'formconfirmed' ) );
			}
		}
		if ( Formconfirmed_Backup::own() ) {
			$t = Formconfirmed_Backup::self_test();
			if ( is_wp_error( $t ) ) {
				$msg = array( 'ok' === $msg[0] ? 'warning' : 'error', $msg[1] . ' ' . __( 'The backup self-test failed.', 'formconfirmed' ) );
			} else {
				$msg[1] .= ' ' . __( 'Backup check: self-test passed.', 'formconfirmed' );
			}
		}
		set_transient( 'formconfirmed_msg', $msg, 120 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Keys from the account the formexposed plugin connected this site to (POST /api/plugin/protect). */
	public static function action_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'formconfirmed' ) );
		}
		check_admin_referer( 'formconfirmed_connect' );
		if ( ! self::formexposed_linked() ) {
			wp_safe_redirect( self::url( array( 'tab' => 'settings' ) ) );
			exit;
		}
		$r = wp_remote_post( FORMEXPOSED_API . '/api/plugin/protect', array(
			'timeout' => 15,
			'body'    => array(
				'site'   => Formexposed_Core::host(),
				'key'    => Formexposed_Core::key(),
				'secret' => Formexposed_Core::secret(),
			),
		) );
		$j = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_array( $j ) && 'success' === ( isset( $j['status'] ) ? $j['status'] : '' ) && ! empty( $j['site_key'] ) && ! empty( $j['secret'] ) ) {
			$o             = Formconfirmed_Core::opt();
			$o['site_key'] = preg_replace( '/[^a-z0-9_]/', '', strtolower( sanitize_text_field( (string) $j['site_key'] ) ) );
			$o['secret']   = sanitize_text_field( (string) $j['secret'] );
			Formconfirmed_Core::save_opt( $o );
			set_transient( 'formconfirmed_msg', array( 'ok', __( 'Connected. The forms are protected now.', 'formconfirmed' ) ), 120 );
		} else {
			$m = is_array( $j ) && ! empty( $j['message'] ) ? sanitize_text_field( (string) $j['message'] ) : ( is_wp_error( $r ) ? $r->get_error_message() : __( 'The service did not answer.', 'formconfirmed' ) );
			set_transient( 'formconfirmed_msg', array( 'error', $m ), 120 );
		}
		wp_safe_redirect( self::url( array( 'tab' => 'settings' ) ) );
		exit;
	}

	/** Paragraph for the privacy policy guide (Settings -> Privacy). */
	public static function privacy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'Our forms are protected by formconfirmed, a service of LW IT Solutions with servers in the EU. On pages with a protected form your browser loads a script of the service and solves a small calculation task; no cookies are set and nothing is stored on your device. When you send the form, this website sends the result, your IP address, the e-mail address entered in the form and - if enabled - the mapped contact name, registration name or comment author and the message text to the service, which checks them for spam and returns a decision. The message text is processed briefly on the service servers. AI checks use a temporary internal queue. The IP address is only kept shortened and hashed. If the check cannot be completed, your message is delivered only after an independent check on this website; otherwise it is held for review or refused, not delivered unchecked. Messages that are not passed are kept on this website for 14 days so they can be reviewed.', 'formconfirmed' );
		wp_add_privacy_policy_content( 'formconfirmed', wpautop( esc_html( $text ) ) );
	}
}
