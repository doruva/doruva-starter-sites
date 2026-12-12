<?php
/**
 * Admin screen: Appearance → Starter Sites.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen.
 */
class Admin {

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'textdomain' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DORUVA_SS_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'doruva_thema_variations', array( __CLASS__, 'theme_previews' ) );
	}

	/**
	 * Loads translations shipped with the plugin.
	 */
	public static function textdomain() {
		load_plugin_textdomain( 'doruva-starter-sites', false, dirname( plugin_basename( DORUVA_SS_FILE ) ) . '/languages' );
	}

	/**
	 * Registers the page.
	 */
	public static function menu() {
		self::$hook = add_theme_page(
			__( 'Starter Sites', 'doruva-starter-sites' ),
			__( 'Starter Sites', 'doruva-starter-sites' ),
			'manage_options',
			'doruva-starter-sites',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Adds a "Starter Sites" link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'themes.php?page=doruva-starter-sites' ) ) . '">' . esc_html__( 'Starter Sites', 'doruva-starter-sites' ) . '</a>' );
		return $links;
	}

	/**
	 * Gives the theme's welcome screen real preview images.
	 *
	 * @param array $variations Variations from Doruva Thema.
	 * @return array
	 */
	public static function theme_previews( $variations ) {
		foreach ( Demos::all() as $demo ) {
			$variation = $demo['variation'] ?? '';
			if ( isset( $variations[ $variation ] ) && empty( $variations[ $variation ]['image'] ) ) {
				$variations[ $variation ]['image'] = Demos::asset_url( $demo['slug'], 'preview.webp' );
			}
		}
		return $variations;
	}

	/**
	 * Enqueues assets on this screen only.
	 *
	 * @param string $hook Current screen.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'doruva-ss-admin', DORUVA_SS_URL . 'assets/admin.css', array(), DORUVA_SS_VERSION );
		wp_enqueue_script( 'doruva-ss-admin', DORUVA_SS_URL . 'assets/admin.js', array( 'wp-api-fetch', 'wp-i18n', 'wp-dom-ready' ), DORUVA_SS_VERSION, true );
		wp_set_script_translations( 'doruva-ss-admin', 'doruva-starter-sites', DORUVA_SS_DIR . 'languages' );

		$theme = wp_get_theme( DORUVA_SS_THEME );
		$data  = array(
			'demos'      => Demos::for_js(),
			'categories' => Demos::categories(),
			'steps'      => Importer::steps(),
			'state'      => State::summary(),
			'settings'   => array(
				'purge' => State::setting( 'purge' ),
			),
			'theme'      => array(
				'installed' => $theme->exists(),
				'active'    => get_stylesheet() === DORUVA_SS_THEME,
				'install'   => admin_url( 'theme-install.php?search=' . rawurlencode( 'Doruva Thema' ) ),
			),
			'links'      => array(
				'site'   => home_url( '/' ),
				'editor' => admin_url( 'site-editor.php' ),
			),
			'assetBase'  => Assets::base_url(),
		);
		wp_add_inline_script( 'doruva-ss-admin', 'window.doruvaSS = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Renders the screen shell. The gallery is drawn by assets/admin.js.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap dss">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Starter Sites', 'doruva-starter-sites' ); ?></h1>
			<header class="dss-top">
				<div class="dss-brand">
					<svg class="dss-mark" width="32" height="32" viewBox="0 0 192 192" aria-hidden="true" focusable="false"><defs><linearGradient id="dssmark-g" x1="40" y1="30" x2="180" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#00E89A"/><stop offset=".55" stop-color="#01CF8B"/><stop offset="1" stop-color="#01946B"/></linearGradient><linearGradient id="dssmark-f" x1="140" y1="80" x2="165" y2="130" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#005E4B"/><stop offset="1" stop-color="#027055"/></linearGradient><linearGradient id="dssmark-s" x1="10" y1="70" x2="90" y2="133" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#02DC92"/><stop offset="1" stop-color="#01C784"/></linearGradient></defs><path fill="url(#dssmark-g)" d="M50 29H110A73 67 0 0 1 110 163H56Q49 163 53.5 157.5L77 127H110A35 32 0 0 0 110 63H65L46.5 36Q43.5 29 50 29Z"/><path fill="url(#dssmark-f)" d="M141.3 81Q164 98 169 128Q150 128 125.5 124A35 32 0 0 0 141.3 81Z"/><g fill="url(#dssmark-s)"><rect x="42" y="70" width="24" height="24" rx="3"/><rect x="10" y="88" width="19" height="19" rx="3"/><rect x="67" y="90" width="24" height="24" rx="3"/><rect x="27" y="108" width="25" height="25" rx="3"/></g></svg>
					<div>
						<p class="dss-brand__name"><?php esc_html_e( 'Doruva Starter Sites', 'doruva-starter-sites' ); ?></p>
						<p class="dss-brand__sub"><?php esc_html_e( 'Complete websites for Doruva Thema, imported in about a minute.', 'doruva-starter-sites' ); ?></p>
					</div>
				</div>
				<div class="dss-top__state" id="dss-state" aria-live="polite"></div>
			</header>
			<div id="dss-app" class="dss-app">
				<noscript><p><?php esc_html_e( 'Starter Sites needs JavaScript to run the import.', 'doruva-starter-sites' ); ?></p></noscript>
				<p class="dss-loading"><?php esc_html_e( 'Loading starter sites…', 'doruva-starter-sites' ); ?></p>
			</div>
		</div>
		<?php
	}
}
