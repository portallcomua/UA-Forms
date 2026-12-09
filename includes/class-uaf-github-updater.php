<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight GitHub Releases updater for UA Forms.
 * Uses a static raw GitHub manifest (not the GitHub API), avoiding API rate limits.
 */
final class UAF_GitHub_Updater {
	const MANIFEST = 'https://raw.githubusercontent.com/portallcomua/UA-Forms/main/update.json';
	const PACKAGE  = 'https://github.com/portallcomua/UA-Forms/releases/latest/download/ua-forms-pro.zip';
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_information' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache' ), 10, 2 );
	}

	private function plugin_file() {
		return plugin_basename( UAF_FILE );
	}

	private function manifest( $force = false ) {
		$cached = get_transient( 'uaf_github_update_manifest' );
		if ( ! $force && is_array( $cached ) && ! empty( $cached['version'] ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			self::MANIFEST,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'headers'     => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'UA-Forms-WordPress-Updater',
				),
			)
		);
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return is_array( $cached ) ? $cached : array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['package'] ) ) {
			return is_array( $cached ) ? $cached : array();
		}
		set_transient( 'uaf_github_update_manifest', $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}

	public function check_now() {
		delete_transient( 'uaf_github_update_manifest' );
		if ( ! class_exists( 'UAF_PayBox' ) ) {
			return new WP_Error( 'uaf_pro_payment_unavailable', uaf_t( 'Модуль оплати UA Forms PRO недоступний.', 'UA Forms Pro payment module is unavailable.' ) );
		}
		$license = UAF_PayBox::status( true );
		if ( is_wp_error( $license ) ) {
			return $license;
		}
		if ( empty( $license['premium'] ) ) {
			return new WP_Error( 'uaf_pro_license_required', uaf_t( 'Для оновлень UA Forms PRO потрібна активна ліцензія Pay Box.', 'An active Pay Box entitlement is required for UA Forms Pro updates.' ) );
		}
		$manifest = $this->manifest( true );
		delete_site_transient( 'update_plugins' );
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
		return $manifest;
	}

	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( ! class_exists( 'UAF_PayBox' ) ) {
			unset( $transient->response[ $this->plugin_file() ] );
			return $transient;
		}
		$license = UAF_PayBox::status();
		if ( is_wp_error( $license ) || empty( $license['premium'] ) ) {
			unset( $transient->response[ $this->plugin_file() ] );
			return $transient;
		}
		$manifest = $this->manifest();
		if ( empty( $manifest['version'] ) || empty( $manifest['package'] ) ) {
			return $transient;
		}

		if ( version_compare( UAF_VERSION, sanitize_text_field( $manifest['version'] ), '<' ) ) {
			$transient->response[ $this->plugin_file() ] = (object) array(
				'id'           => 'https://github.com/portallcomua/UA-Forms',
				'slug'         => 'ua-forms',
				'plugin'       => $this->plugin_file(),
				'new_version'  => sanitize_text_field( $manifest['version'] ),
				'url'          => 'https://github.com/portallcomua/UA-Forms',
				'package'      => esc_url_raw( $manifest['package'] ),
				'tested'       => sanitize_text_field( $manifest['tested'] ?? '' ),
				'requires'     => sanitize_text_field( $manifest['requires'] ?? '6.0' ),
				'requires_php' => sanitize_text_field( $manifest['requires_php'] ?? '7.4' ),
			);
		} else {
			unset( $transient->response[ $this->plugin_file() ] );
		}
		return $transient;
	}

	/**
	 * Clear cached release metadata after UA Forms has been upgraded.
	 */
	public function clear_cache( $upgrader, $options ) {
		if ( empty( $options['action'] ) || $options['action'] !== 'update' || empty( $options['type'] ) || $options['type'] !== 'plugin' ) {
			return;
		}
		$plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
		if ( ! in_array( $this->plugin_file(), $plugins, true ) ) {
			return;
		}
		delete_transient( 'uaf_github_update_manifest' );
		delete_site_transient( 'update_plugins' );
	}

	public function plugin_information( $result, $action, $args ) {
		if ( $action !== 'plugin_information' || empty( $args->slug ) || $args->slug !== 'ua-forms' ) {
			return $result;
		}
		$manifest = $this->manifest();
		if ( empty( $manifest['version'] ) ) {
			return $result;
		}

		return (object) array(
			'name'          => 'UA Forms',
			'slug'          => 'ua-forms',
			'version'       => sanitize_text_field( $manifest['version'] ),
			'author'        => '<a href="https://uaserver.pp.ua/">UAServer</a>',
			'homepage'      => 'https://github.com/portallcomua/UA-Forms',
			'download_link' => esc_url_raw( $manifest['package'] ?? self::PACKAGE ),
			'requires'      => sanitize_text_field( $manifest['requires'] ?? '6.0' ),
			'requires_php'  => sanitize_text_field( $manifest['requires_php'] ?? '7.4' ),
			'tested'        => sanitize_text_field( $manifest['tested'] ?? '' ),
			'sections'      => array(
				'description' => 'Visual drag-and-drop form builder for WordPress with reusable templates, secure submissions and Pro extensions.',
				'changelog'   => wp_kses_post( $manifest['changelog'] ?? 'See the project changelog on GitHub.' ),
			),
		);
	}
}
