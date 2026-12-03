<?php

namespace lsx;

/**
 * IPLocate_Database Main Class
 *
 * Looks up a visitor's country in the free IPLocate.io IP to Country database
 * (https://github.com/iplocate/ip-address-databases), licensed CC BY-SA 4.0.
 * The MMDB file is too big to ship with the plugin, so it is downloaded to
 * uploads/lsx-geo-content/ and refreshed weekly by WP-Cron.
 *
 * @package   Geo_Content
 * @author    LightSpeed
 * @license   GPL-3.0+
 */
class IPLocate_Database {

	/**
	 * Where the free IP to Country database is downloaded from.
	 */
	const URL = 'https://media.githubusercontent.com/media/iplocate/ip-address-databases/main/ip-to-country/ip-to-country.mmdb';

	/**
	 * Database file name.
	 */
	const FILE = 'ip-to-country.mmdb';

	/**
	 * Cron hook that refreshes the database.
	 */
	const CRON_HOOK = 'lsx_geo_content_update_database';

	/**
	 * Option holding the time the database was last downloaded.
	 */
	const UPDATED_OPTION = 'lsx_geo_content_database_updated';

	/**
	 * Holds instance of the class
	 */
	private static $instance;

	/**
	 * The open database reader.
	 *
	 * @var \MaxMind\Db\Reader|null|false Null until opened, false when it can't be.
	 */
	private $reader = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( self::CRON_HOOK, array( $this, 'update' ) );
		add_action( 'init', array( $this, 'schedule' ) );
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
	 * Load the bundled MaxMind DB reader, unless another plugin already has.
	 *
	 * @return bool
	 */
	public static function load_reader() {
		if ( class_exists( '\MaxMind\Db\Reader' ) ) {
			return true;
		}
		$dir = LSX_GEO_PATH . 'includes/lib/maxmind-db-reader/src/MaxMind/Db/';
		foreach ( array( 'Reader/InvalidDatabaseException', 'Reader/UnsupportedPlatformException', 'Reader/Util', 'Reader/Decoder', 'Reader/Metadata', 'Reader' ) as $file ) {
			require_once $dir . $file . '.php';
		}
		return class_exists( '\MaxMind\Db\Reader' );
	}

	/**
	 * Path to the database file.
	 *
	 * @return string
	 */
	public static function path() {
		$uploads = wp_upload_dir( null, false );
		$path    = trailingslashit( $uploads['basedir'] ) . 'lsx-geo-content/' . self::FILE;

		/**
		 * Filters the path to the IP to Country database file.
		 *
		 * @param string $path Absolute path to the .mmdb file.
		 */
		return apply_filters( 'lsx_geo_content_database_path', $path );
	}

	/**
	 * Whether the database file is in place.
	 *
	 * @return bool
	 */
	public static function exists() {
		return is_readable( self::path() );
	}

	/**
	 * Look up an IP address.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return array|false Array with country_code, country_name and continent_code, or false.
	 */
	public function lookup( $ip ) {
		$reader = $this->reader();
		if ( false === $reader || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		try {
			$record = $reader->get( $ip );
		} catch ( \Exception $e ) {
			return false;
		}

		if ( ! is_array( $record ) || empty( $record['country_code'] ) ) {
			return false;
		}

		return array(
			'country_code'   => strtoupper( $record['country_code'] ),
			'country_name'   => isset( $record['country_name'] ) ? $record['country_name'] : '',
			'continent_code' => isset( $record['continent_code'] ) ? $record['continent_code'] : '',
		);
	}

	/**
	 * Open the database.
	 *
	 * @return \MaxMind\Db\Reader|false
	 */
	private function reader() {
		if ( null === $this->reader ) {
			$this->reader = false;
			if ( self::exists() && self::load_reader() ) {
				try {
					$this->reader = new \MaxMind\Db\Reader( self::path() );
				} catch ( \Exception $e ) {
					$this->reader = false;
				}
			}
		}
		return $this->reader;
	}

	/**
	 * Schedule the weekly refresh, and an early download if the file is missing.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + ( self::exists() ? WEEK_IN_SECONDS : MINUTE_IN_SECONDS ), 'weekly', self::CRON_HOOK );
		}
	}

	/**
	 * On activation, download the database in the background if it is missing.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! self::exists() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Clear the scheduled refresh.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Download the latest database and swap it in once it has been checked.
	 *
	 * @return true|\WP_Error
	 */
	public function update() {
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		/**
		 * Filters the URL the IP to Country database is downloaded from.
		 *
		 * @param string $url Database URL.
		 */
		$url = apply_filters( 'lsx_geo_content_database_url', self::URL );
		$tmp = download_url( $url, 120 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$valid = false;
		if ( self::load_reader() ) {
			try {
				$reader = new \MaxMind\Db\Reader( $tmp );
				$valid  = is_array( $reader->get( '8.8.8.8' ) );
				$reader->close();
			} catch ( \Exception $e ) {
				$valid = false;
			}
		}
		if ( ! $valid ) {
			wp_delete_file( $tmp );
			return new \WP_Error( 'lsx_geo_content_invalid_database', __( 'The downloaded IP database could not be read.', 'lsx-geo-content' ) );
		}

		$path = self::path();
		if ( ! wp_mkdir_p( dirname( $path ) ) || ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $tmp );
			return new \WP_Error( 'lsx_geo_content_move_failed', __( 'The IP database could not be saved to the uploads folder.', 'lsx-geo-content' ) );
		}

		$this->reader = null;
		update_option( self::UPDATED_OPTION, time(), false );
		return true;
	}

	/**
	 * When the database was built, from its metadata.
	 *
	 * @return int|false Unix time, or false.
	 */
	public function build_time() {
		$reader = $this->reader();
		return false === $reader ? false : (int) $reader->metadata()->buildEpoch;
	}
}
