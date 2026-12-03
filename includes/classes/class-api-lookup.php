<?php

namespace lsx;

use lsx\Get_IP;
use lsx\LSX_Logger;
use lsx\Country_Codes;

/**
 * API_Lookup Main Class
 *
 * @package   Geo_Content
 * @author    LightSpeed
 * @license   GPL-3.0+
 * @link
 * @copyright 2017 LightSpeedDevelopment
 */
class API_Lookup {

	/**
	 * Holds instance of the class
	 */
	private static $instance;

	/**
	 * Holds current users location data
	 */
	private $location_data = array();

	/**
	 * Holds the array of field keys
	 */
	private $fields = array( 'ip', 'country_name', 'country_code', 'continent_code' );

	/**
	 * Holds the IP object
	 */
	private $ip_obj = false;

	/**
	 * If the debug is active
	 */
	private $log_enabled = false;

	/**
	 * Holds the logger object
	 */
	private $logger = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		if ( ( defined( 'WP_DEBUG' ) && true === WP_DEBUG ) || \lsx\Geo_Settings::get( 'debug_log' ) ) {
			$this->log_enabled = true;
			$this->logger = \lsx\LSX_Logger::init();
		}
		$this->lookup();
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
	 * Queries the Geo Lookup APIs and saves the data
	 *
	 * @return void
	 */
	public function lookup() {
		$this->ip_obj = \lsx\Get_IP::init();
		$response = false;

		if ( ! is_admin() ) {
			$response = get_transient( 'lsx_geo_ip_' . $this->ip_obj->get_ip() );

			if ( false === $response ) {

				if ( $this->check_cloudfare() ) {
					return;
				}

				$this->check_database();
			} else {
				$this->location_data = $response;
				$this->maybe_log( 'transient', esc_html__( 'Location grabbed from ', 'lsx-geo-content' ) );
			}
			$this->maybe_log( 'location result', '<pre>' . print_r( $this->location_data, true ) . '</pre>' );
		} else {
			$this->location_data = array();
		}
	}

	/**
	 * Uses Cloudflare's country header when the site is behind Cloudflare.
	 *
	 * @return boolean Whether Cloudflare gave a country.
	 */
	public function check_cloudfare() {
		if ( empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			return false;
		}

		$country_code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );

		// XX is an unknown country and T1 is Tor, so fall back to the database.
		if ( ! preg_match( '/^[A-Z]{2}$/', $country_code ) || in_array( $country_code, array( 'XX', 'T1' ), true ) ) {
			return false;
		}

		$this->parse_file_response( $country_code, 'cloudfare' );
		return true;
	}

	/**
	 * Looks the IP up in the IPLocate.io IP to Country database.
	 *
	 * @return bool Whether the IP was found.
	 */
	public function check_database() {
		if ( false === $this->ip_obj->get_ip() ) {
			return false;
		}

		$record = \lsx\IPLocate_Database::init()->lookup( $this->ip_obj->get_ip() );
		if ( false === $record ) {
			$this->maybe_log( 'database', esc_html__( 'IP not found in the IPLocate.io database', 'lsx-geo-content' ) );
			return false;
		}

		$this->location_data = array_merge( array( 'ip' => $this->ip_obj->get_ip() ), $record );
		set_transient( 'lsx_geo_ip_' . $this->ip_obj->get_ip(), $this->location_data, HOUR_IN_SECONDS );
		$this->maybe_log( 'database', esc_html__( 'Location from the IPLocate.io database', 'lsx-geo-content' ) );
		return true;
	}

	/**
	 * Validate the response from the Data File
	 *
	 * @param $country_code string
	 * @param $log_key string
	 * @return void
	 */
	public function parse_file_response( $country_code, $log_key = 'file-search' ) {
		if ( false !== $this->ip_obj ) {
			$data = array(
				'ip' => $this->ip_obj->get_ip(),
				'country_code' => $country_code,
				'country_name' => \lsx\Country_Codes::get_country_name( $country_code ),
			);
			$this->location_data = $data;
			set_transient( 'lsx_geo_ip_' . $this->ip_obj->get_ip(), $data, 60 * 60 );
			$this->maybe_log( $log_key, esc_html__( 'Location from ', 'lsx-geo-content' ) );
		} else {
			$this->maybe_log( $log_key, esc_html__( 'Search failed ', 'lsx-geo-content' ) );
		}
	}

	/**
	 * Return a field from the location data
	 *
	 * @param $index string
	 * @return mixed
	 */
	public function get_field( $index ) {
		$return = false;
		if ( ! empty( $this->location_data ) && isset( $this->location_data[ $index ] ) ) {
			$return = $this->location_data[ $index ];
		}
		return $return;
	}

	/**
	 * Returns the array of fields
	 *
	 * @return array
	 */
	public function get_fields() {
		return $this->fields;
	}

	/**
	 * Logs a message with the LSX Logger if WP_Debug is enabled.
	 *
	 * @param $key string
	 * @param $message string
	 * @return void
	 */
	public function maybe_log( $key, $message ) {
		if ( $this->log_enabled ) {
			$this->logger->log( 'lsx-geo-content', $key, $message );
		}
	}
}
