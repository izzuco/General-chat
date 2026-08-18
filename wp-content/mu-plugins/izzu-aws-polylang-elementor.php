<?php
/**
 * Plugin Name: Izzu AWS Polylang + Elementor Fixes
 * Description: Stops Polylang language redirects from breaking Elementor on translated pages, keeps Elementor scripts from being deferred, and reports AWS filesystem issues that block plugin updates.
 * Version: 1.0.0
 * Author: Izzu
 *
 * Drop this file in wp-content/mu-plugins/ (must-use plugins load automatically).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Izzu_AWS_Polylang_Elementor {
	const VERSION = '1.0.0';

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_disable_script_concat' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_tools_page' ) );
		add_action( 'admin_notices', array( __CLASS__, 'writable_notice' ) );
	}

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'disable_preview_canonicals' ), 0 );
		add_filter( 'pll_check_canonical_url', array( __CLASS__, 'disable_polylang_canonical' ), 1, 2 );
		add_filter( 'pll_redirect_home', array( __CLASS__, 'disable_home_redirect' ) );
		add_action( 'parse_query', array( __CLASS__, 'lock_query_language' ), 1 );
		add_filter( 'elementor/document/urls/preview', array( __CLASS__, 'preview_url_by_post_id' ), 20, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'unfilter_theme_builder_query' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'keep_elementor_scripts_blocking' ), 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'strip_defer_async_on_elementor' ), 100, 3 );
		add_filter( 'rocket_exclude_defer_js', array( __CLASS__, 'exclude_elementor_from_wp_rocket' ) );
		add_filter( 'autoptimize_filter_js_exclude', array( __CLASS__, 'exclude_elementor_from_autoptimize' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'exclude_elementor_from_litespeed' ) );
	}

	public static function is_elementor_editor_request() {
		if ( is_admin() && isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		$keys = array( 'elementor-preview', 'elementor_library' );
		foreach ( $keys as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}

		if ( isset( $_REQUEST['action'] ) && in_array( $_REQUEST['action'], array( 'elementor_ajax', 'elementor_render_widget' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( $_SERVER['REQUEST_URI'], '/elementor/' ) ) {
			return true;
		}

		return false;
	}

	public static function edited_post_id() {
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['elementor-preview'] );
		}
		if ( isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['post'] );
		}
		if ( isset( $_GET['page_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['page_id'] );
		}
		if ( isset( $_GET['p'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['p'] );
		}
		return 0;
	}

	/**
	 * Polylang directory URLs (/fr/...) often 301 the Elementor preview iframe.
	 * That redirected HTML has no elementorFrontendConfig, so the editor never loads.
	 */
	public static function disable_preview_canonicals() {
		if ( ! self::is_elementor_editor_request() ) {
			return;
		}

		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	public static function disable_polylang_canonical( $redirect_url, $language ) {
		unset( $language );
		if ( self::is_elementor_editor_request() ) {
			return false;
		}
		return $redirect_url;
	}

	public static function disable_home_redirect( $redirect ) {
		if ( self::is_elementor_editor_request() ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Keep the preview query on the translation being edited, not the default language.
	 */
	public static function lock_query_language( $query ) {
		if ( ! self::is_elementor_editor_request() || ! $query->is_main_query() ) {
			return;
		}

		$post_id = self::edited_post_id();
		if ( ! $post_id || ! function_exists( 'pll_get_post_language' ) ) {
			return;
		}

		$lang = pll_get_post_language( $post_id );
		if ( $lang ) {
			$query->set( 'lang', $lang );
		}
	}

	/**
	 * Preview via ?page_id= / ?p= so Polylang language prefixes cannot double-up (/en/en/).
	 *
	 * @param string $url      Default preview URL.
	 * @param object $document Elementor document.
	 * @return string
	 */
	public static function preview_url_by_post_id( $url, $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return $url;
		}

		$post_id = (int) $document->get_main_id();
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return $url;
		}

		$args = array(
			'elementor-preview' => $post_id,
			'ver'               => time(),
		);

		if ( 'page' === $post->post_type ) {
			$args['page_id'] = $post_id;
		} else {
			$args['p'] = $post_id;
			if ( 'post' !== $post->post_type ) {
				$args['post_type'] = $post->post_type;
			}
		}

		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = pll_get_post_language( $post_id );
			if ( $lang ) {
				$args['lang'] = $lang;
			}
		}

		$home = untrailingslashit( (string) get_option( 'home' ) );
		return set_url_scheme( add_query_arg( $args, $home . '/' ) );
	}

	/**
	 * Elementor Pro Theme Builder rebuilds conditions with WP_Query. Polylang
	 * language-filters that query and can wipe headers/footers when saving a translation.
	 */
	public static function unfilter_theme_builder_query( $query ) {
		if ( ! $query instanceof WP_Query ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		$meta_key  = $query->get( 'meta_key' );
		$is_library = ( 'elementor_library' === $post_type )
			|| ( is_array( $post_type ) && in_array( 'elementor_library', $post_type, true ) );

		if ( $is_library && '_elementor_conditions' === $meta_key ) {
			$query->set( 'lang', '' );
		}
	}

	public static function keep_elementor_scripts_blocking() {
		if ( ! self::is_elementor_editor_request() ) {
			return;
		}

		if ( function_exists( 'wp_scripts' ) ) {
			$wp_scripts = wp_scripts();
			foreach ( array( 'elementor-frontend', 'elementor-frontend-modules', 'elementor-webpack-runtime' ) as $handle ) {
				if ( isset( $wp_scripts->registered[ $handle ] ) ) {
					$wp_scripts->add_data( $handle, 'strategy', false );
					$wp_scripts->add_data( $handle, 'group', 1 );
				}
			}
		}
	}

	public static function strip_defer_async_on_elementor( $tag, $handle, $src ) {
		unset( $src );
		if ( false === strpos( (string) $handle, 'elementor' ) ) {
			return $tag;
		}
		$tag = preg_replace( '/\s+defer(=["\'][^"\']*["\'])?/', '', $tag );
		$tag = preg_replace( '/\s+async(=["\'][^"\']*["\'])?/', '', $tag );
		return $tag;
	}

	public static function exclude_elementor_from_wp_rocket( $exclude ) {
		$exclude   = (array) $exclude;
		$exclude[] = '/wp-content/plugins/elementor';
		$exclude[] = '/wp-content/plugins/elementor-pro';
		return $exclude;
	}

	public static function exclude_elementor_from_autoptimize( $exclude ) {
		$exclude = is_string( $exclude ) ? $exclude : '';
		return $exclude . ', elementor, elementor-pro, webpack.runtime, frontend.min.js';
	}

	public static function exclude_elementor_from_litespeed( $exclude ) {
		$exclude   = (array) $exclude;
		$exclude[] = 'elementor';
		$exclude[] = 'elementor-pro';
		$exclude[] = 'frontend.min.js';
		return $exclude;
	}

	public static function maybe_disable_script_concat() {
		if ( is_admin() && ! defined( 'CONCATENATE_SCRIPTS' ) ) {
			define( 'CONCATENATE_SCRIPTS', false );
		}
	}

	public static function filesystem_report() {
		$plugins = WP_CONTENT_DIR . '/plugins';
		$upgrade = WP_CONTENT_DIR . '/upgrade';
		$mu      = WP_CONTENT_DIR . '/mu-plugins';

		$disallow = defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS;
		$method   = defined( 'FS_METHOD' ) ? FS_METHOD : '(not set)';

		$php_user = function_exists( 'get_current_user' ) ? get_current_user() : '';
		if ( function_exists( 'posix_geteuid' ) && function_exists( 'posix_getpwuid' ) ) {
			$pw = posix_getpwuid( posix_geteuid() );
			if ( is_array( $pw ) && ! empty( $pw['name'] ) ) {
				$php_user = $pw['name'];
			}
		}

		return array(
			'php_user'           => $php_user,
			'fs_method'          => $method,
			'disallow_file_mods' => $disallow,
			'plugins_writable'   => is_writable( $plugins ),
			'upgrade_writable'   => is_dir( $upgrade ) ? is_writable( $upgrade ) : is_writable( WP_CONTENT_DIR ),
			'mu_writable'        => is_writable( $mu ) || is_writable( WP_CONTENT_DIR ),
			'plugins_path'       => $plugins,
			'upgrade_path'       => $upgrade,
			'polylang_active'    => defined( 'POLYLANG_VERSION' ) ? POLYLANG_VERSION : ( function_exists( 'pll_current_language' ) ? 'yes' : 'no' ),
			'elementor_version'  => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : 'not loaded',
			'force_ssl_admin'    => defined( 'FORCE_SSL_ADMIN' ) && FORCE_SSL_ADMIN,
		);
	}

	public static function updates_are_blocked() {
		$r = self::filesystem_report();
		return $r['disallow_file_mods'] || ! $r['plugins_writable'] || ! $r['upgrade_writable'] || ( '(not set)' === $r['fs_method'] && ! $r['plugins_writable'] );
	}

	public static function writable_notice() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->id ) ) {
			return;
		}
		if ( false === strpos( $screen->id, 'plugins' ) && 'update-core' !== $screen->id && 'tools_page_izzu-aws-health' !== $screen->id ) {
			return;
		}
		if ( ! self::updates_are_blocked() ) {
			return;
		}
		$url = admin_url( 'tools.php?page=izzu-aws-health' );
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'WordPress cannot write plugin files on this AWS host. Plugin updates will fail until filesystem ownership is fixed.', 'izzu-aws-polylang-elementor' );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the health check', 'izzu-aws-polylang-elementor' ) . '</a>.';
		echo '</p></div>';
	}

	public static function register_tools_page() {
		add_management_page(
			'AWS / Polylang / Elementor',
			'AWS WP Health',
			'update_plugins',
			'izzu-aws-health',
			array( __CLASS__, 'render_tools_page' )
		);
	}

	public static function render_tools_page() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'izzu-aws-polylang-elementor' ) );
		}

		$r = self::filesystem_report();
		echo '<div class="wrap"><h1>AWS / Polylang / Elementor health</h1>';
		echo '<p>Use this after deploying the MU plugin. Fix red items over SSH, then retry plugin updates and Elementor on a translated page.</p>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( $r as $key => $value ) {
			$ok    = true;
			$label = $key;
			if ( in_array( $key, array( 'plugins_writable', 'upgrade_writable' ), true ) ) {
				$ok = (bool) $value;
			}
			if ( 'disallow_file_mods' === $key && $value ) {
				$ok = false;
			}
			$display = is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value;
			$color   = $ok ? '#008a20' : '#b32d2e';
			echo '<tr><th style="width:240px">' . esc_html( $label ) . '</th><td style="color:' . esc_attr( $color ) . '"><code>' . esc_html( $display ) . '</code></td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>If plugin updates fail</h2>';
		echo '<ol>';
		echo '<li>SSH to the EC2 / Lightsail / Bitnami instance.</li>';
		echo '<li>Run <code>scripts/aws-fix-wordpress-plugin-updates.sh</code> from this repo (edit the WordPress path first).</li>';
		echo '<li>Add <code>define( \'FS_METHOD\', \'direct\' );</code> to <code>wp-config.php</code> if it is missing.</li>';
		echo '<li>On more than one EC2 instance, plugin files must live on shared storage (EFS) or updates only hit one box.</li>';
		echo '</ol>';

		echo '<h2>If Elementor will not open translated pages</h2>';
		echo '<ol>';
		echo '<li>This MU plugin disables Polylang canonical redirects during Elementor preview and builds preview URLs with <code>page_id</code> + <code>lang</code>.</li>';
		echo '<li>Assign a language to every translated page, template, and header/footer (Languages metabox).</li>';
		echo '<li>Languages → Settings → Custom post types: enable translation for Pages and Elementor templates if you edit them per language.</li>';
		echo '<li>After plugin updates: Elementor → Tools → Regenerate CSS &amp; Data, then Sync Library.</li>';
		echo '<li>If CloudFront sits in front of the site, do not cache <code>/wp-admin/*</code>, <code>/wp-json/*</code>, or URLs with <code>elementor-preview</code>.</li>';
		echo '</ol></div>';
	}
}

Izzu_AWS_Polylang_Elementor::init();
