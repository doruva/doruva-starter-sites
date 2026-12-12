<?php
/**
 * Demo registry: lists starter sites and locates their data packs.
 *
 * A pack is a folder with content.json. Packs are read from the plugin's own
 * demos/ folder or from extra folders added with the `doruva_ss_pack_dirs`
 * filter. The photos and videos of the bundled demos are separate media packs;
 * see Assets.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * Demo registry.
 */
class Demos {

	/**
	 * Category labels.
	 *
	 * @return array<string,string>
	 */
	public static function categories() {
		return array(
			'kurumsal'    => __( 'Corporate', 'doruva-starter-sites' ),
			'muhendislik' => __( 'Engineering & industry', 'doruva-starter-sites' ),
			'mobilya'  => __( 'Furniture', 'doruva-starter-sites' ),
			'saglik'   => __( 'Health', 'doruva-starter-sites' ),
			'blog'      => __( 'Blog', 'doruva-starter-sites' ),
			'kreatif'   => __( 'Creative', 'doruva-starter-sites' ),
			'mimarlik'  => __( 'Architecture', 'doruva-starter-sites' ),
			'restoran'  => __( 'Restaurant', 'doruva-starter-sites' ),
			'moda'      => __( 'Fashion', 'doruva-starter-sites' ),
			'teknoloji' => __( 'Technology', 'doruva-starter-sites' ),
			'portfolyo' => __( 'Portfolio', 'doruva-starter-sites' ),
			'icerik-uretici' => __( 'Influencer & content creator', 'doruva-starter-sites' ),
		);
	}

	/**
	 * Returns all registered demos keyed by slug.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$manifest = wp_json_file_decode( DORUVA_SS_DIR . 'demos/demos.json', array( 'associative' => true ) );
		$demos    = array();
		foreach ( (array) ( $manifest['demos'] ?? array() ) as $demo ) {
			if ( empty( $demo['slug'] ) ) {
				continue;
			}
			$slug           = sanitize_key( $demo['slug'] );
			$demo['slug']   = $slug;
			$demos[ $slug ] = $demo;
		}

		/**
		 * Filters the list of starter sites.
		 *
		 * Add a demo with 'slug', 'title', 'name', 'category', 'variation',
		 * 'description' and a pack folder (see doruva_ss_pack_dirs). Media can sit
		 * in the pack's images/ folder or come from a media pack described by
		 * 'assets' => array( 'file', 'size', 'sha256', optional 'url' ).
		 *
		 * @param array $demos Demos keyed by slug.
		 */
		$cache = apply_filters( 'doruva_ss_demos', $demos );
		return $cache;
	}

	/**
	 * Returns a single demo or null.
	 *
	 * @param string $slug Demo slug.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		return $all[ $slug ] ?? null;
	}

	/**
	 * Folders searched for packs, in order.
	 *
	 * @return string[]
	 */
	public static function pack_dirs() {
		$dirs = array( DORUVA_SS_DIR . 'demos' );
		/**
		 * Filters the folders that may contain demo packs (one sub-folder per slug
		 * with a content.json; an images/ folder next to it is used as the media).
		 *
		 * @param string[] $dirs Absolute paths.
		 */
		return (array) apply_filters( 'doruva_ss_pack_dirs', $dirs );
	}

	/**
	 * Finds the folder holding a demo's pack.
	 *
	 * @param string $slug Demo slug.
	 * @return string|null
	 */
	public static function find_pack( $slug ) {
		foreach ( self::pack_dirs() as $dir ) {
			$path = trailingslashit( $dir ) . $slug;
			if ( is_readable( $path . '/content.json' ) ) {
				return $path;
			}
		}
		return null;
	}

	/**
	 * Returns the pack folder.
	 *
	 * @param string $slug Demo slug.
	 * @return string|\WP_Error
	 */
	public static function pack_dir( $slug ) {
		$found = self::find_pack( $slug );
		if ( $found ) {
			return $found;
		}
		return new \WP_Error( 'doruva_ss_no_pack', __( 'The data for this starter site could not be found.', 'doruva-starter-sites' ) );
	}

	/**
	 * Loads and decodes a pack's content.json.
	 *
	 * @param string $slug Demo slug.
	 * @return array|\WP_Error
	 */
	public static function content( $slug ) {
		$dir = self::pack_dir( $slug );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$data = wp_json_file_decode( $dir . '/content.json', array( 'associative' => true ) );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'doruva_ss_bad_json', __( 'The starter site data is damaged.', 'doruva-starter-sites' ) );
		}
		$data['_dir'] = $dir;
		return $data;
	}

	/**
	 * Public URL of a file in the plugin's demos folder.
	 *
	 * @param string $slug Demo slug.
	 * @param string $file File name.
	 * @return string Empty string if the file does not exist.
	 */
	public static function asset_url( $slug, $file ) {
		$path = DORUVA_SS_DIR . 'demos/' . $slug . '/' . $file;
		return file_exists( $path ) ? DORUVA_SS_URL . 'demos/' . rawurlencode( $slug ) . '/' . rawurlencode( $file ) : '';
	}

	/**
	 * Demo data prepared for the admin UI.
	 *
	 * @return array[]
	 */
	public static function for_js() {
		$cats = self::categories();
		$out  = array();
		foreach ( self::all() as $demo ) {
			$out[] = array(
				'slug'        => $demo['slug'],
				'title'       => $demo['title'] ?? $demo['slug'],
				'name'        => $demo['name'] ?? '',
				'category'    => $demo['category'] ?? '',
				'categoryLbl' => $cats[ $demo['category'] ?? '' ] ?? '',
				'description' => $demo['description'] ?? '',
				'variation'   => $demo['variation'] ?? '',
				'thumb'       => self::asset_url( $demo['slug'], 'preview.webp' ),
				'full'        => Assets::preview_url( $demo['slug'], 'full' ),
				'mobile'      => Assets::preview_url( $demo['slug'], 'mobile' ),
				'previewUrl'  => esc_url_raw( $demo['preview_url'] ?? '' ),
				'mediaSize'   => ! empty( $demo['assets']['size'] ) ? size_format( (int) $demo['assets']['size'], 1 ) : '',
				'mediaLocal'  => Assets::has_local( $demo['slug'] ),
				'mediaHost'   => (string) wp_parse_url( Assets::url( $demo['slug'] ), PHP_URL_HOST ),
				'pages'       => (int) ( $demo['counts']['pages'] ?? 0 ),
				'posts'       => (int) ( $demo['counts']['posts'] ?? 0 ),
				'images'      => (int) ( $demo['counts']['images'] ?? 0 ),
			);
		}
		return $out;
	}
}
