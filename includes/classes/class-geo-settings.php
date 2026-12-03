<?php

namespace lsx;

/**
 * Geo_Settings Main Class
 *
 * The plugin's settings page under Settings → Geo Content, built with the
 * WordPress Settings API. All settings are saved in one option.
 *
 * @package   Geo_Content
 * @author    LightSpeed
 * @license   GPL-3.0+
 * @link
 * @copyright 2017 LightSpeedDevelopment
 */
class Geo_Settings {

	/**
	 * Option name the settings are saved in.
	 */
	const OPTION = 'lsx_geo_content_settings';

	/**
	 * Settings page slug.
	 */
	const PAGE = 'lsx-geo-content';

	/**
	 * Holds instance of the class
	 */
	private static $instance;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LSX_GEO_CORE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_lsx_geo_content_update_database', array( $this, 'update_database' ) );
	}

	/**
	 * Return an instance of this class.
	 */
	public static function init() {

		// If the single instance hasn't been set, set it now.
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * The default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'debug_log' => false,
		);
	}

	/**
	 * Get one setting, or all of them.
	 *
	 * @param string $key Setting key, or '' for all settings.
	 * @return mixed
	 */
	public static function get( $key = '' ) {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		if ( '' === $key ) {
			return $settings;
		}
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Add the page under Settings.
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'Geo Content', 'lsx-geo-content' ),
			__( 'Geo Content', 'lsx-geo-content' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the option, section and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section( 'general', __( 'General', 'lsx-geo-content' ), '__return_false', self::PAGE );
		add_settings_section( 'database', __( 'IP database', 'lsx-geo-content' ), array( $this, 'render_database_section' ), self::PAGE );

		add_settings_field(
			'debug_log',
			__( 'Lookup log', 'lsx-geo-content' ),
			array( $this, 'render_checkbox' ),
			self::PAGE,
			'general',
			array(
				'key'         => 'debug_log',
				'label_for'   => self::OPTION . '-debug_log',
				'label'       => __( 'Show how each visitor\'s location was found in the admin bar', 'lsx-geo-content' ),
				'description' => __( 'The log always shows when WP_DEBUG is on.', 'lsx-geo-content' ),
			)
		);
	}

	/**
	 * Sanitize the saved settings.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'debug_log' => ! empty( $input['debug_log'] ),
		);
	}

	/**
	 * Render a checkbox field.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function render_checkbox( $args ) {
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[%3$s]" value="1" %4$s /> %5$s</label>',
			esc_attr( $args['label_for'] ),
			esc_attr( self::OPTION ),
			esc_attr( $args['key'] ),
			checked( (bool) self::get( $args['key'] ), true, false ),
			esc_html( $args['label'] )
		);
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
		}
	}

	/**
	 * Show the IP database status, an Update now button and the attribution.
	 *
	 * @return void
	 */
	public function render_database_section() {
		$database = \lsx\IPLocate_Database::init();
		$updated  = (int) get_option( \lsx\IPLocate_Database::UPDATED_OPTION, 0 );
		$built    = $database->build_time();
		$next     = wp_next_scheduled( \lsx\IPLocate_Database::CRON_HOOK );
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		echo '<p>' . wp_kses(
			__( 'Visitors\' countries come from Cloudflare\'s country header when the site is behind Cloudflare, and otherwise from the free <a href="https://github.com/iplocate/ip-address-databases">IPLocate.io IP to Country database</a>. The database is refreshed weekly.', 'lsx-geo-content' ),
			array( 'a' => array( 'href' => array() ) )
		) . '</p>';

		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row">%s</th><td>%s</td></tr>',
			esc_html__( 'Status', 'lsx-geo-content' ),
			false === $built
				? '<strong>' . esc_html__( 'Not downloaded yet. Countries are only detected through Cloudflare until it is.', 'lsx-geo-content' ) . '</strong>'
				/* translators: %s: date the database was built */
				: esc_html( sprintf( __( 'Installed, built %s', 'lsx-geo-content' ), wp_date( $format, $built ) ) )
		);
		if ( $updated ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Last downloaded', 'lsx-geo-content' ), esc_html( wp_date( $format, $updated ) ) );
		}
		if ( $next ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Next refresh', 'lsx-geo-content' ), esc_html( wp_date( $format, $next ) ) );
		}
		printf(
			'<tr><th scope="row">%s</th><td><a class="button" href="%s">%s</a></td></tr>',
			esc_html__( 'Update', 'lsx-geo-content' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lsx_geo_content_update_database' ), 'lsx_geo_content_update_database' ) ),
			esc_html__( 'Update now', 'lsx-geo-content' )
		);
		echo '</tbody></table>';

		echo '<p class="description">' . wp_kses(
			__( 'The database is licensed under CC BY-SA 4.0, which asks sites that use it to credit IPLocate.io, for example with "IP address data powered by <a href="https://www.iplocate.io">IPLocate.io</a>". Use <code>lsx_geo_content_attribution()</code> to print that line in a footer.', 'lsx-geo-content' ),
			array(
				'a'    => array( 'href' => array() ),
				'code' => array(),
			)
		) . '</p>';
	}

	/**
	 * Download the IP database now, from the Update now button.
	 *
	 * @return void
	 */
	public function update_database() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to update the IP database.', 'lsx-geo-content' ) );
		}
		check_admin_referer( 'lsx_geo_content_update_database' );

		$result = \lsx\IPLocate_Database::init()->update();
		if ( is_wp_error( $result ) ) {
			add_settings_error( self::OPTION, 'database', $result->get_error_message(), 'error' );
		} else {
			add_settings_error( self::OPTION, 'database', __( 'The IP database has been updated.', 'lsx-geo-content' ), 'success' );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&settings-updated=true' ) );
		exit;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
				esc_html__( 'Settings', 'lsx-geo-content' )
			)
		);
		return $links;
	}
}
