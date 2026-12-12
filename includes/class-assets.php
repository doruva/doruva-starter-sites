<?php
/**
 * Demo media packs.
 *
 * The plugin ships each demo's content.json, settings and a small thumbnail.
 * The photos and videos of a demo live in one zip per demo ("media pack"),
 * which is fetched only when an administrator starts an import:
 *
 * 1. a local path given on the command line (`wp doruva-starter-sites import <slug> --assets=<path>`);
 * 2. an images/ folder inside the demo pack itself (packs added with the `doruva_ss_pack_dirs` filter);
 * 3. wp-content/uploads/doruva-demo-assets/<slug>/images/ (an unpacked pack, no network);
 * 4. wp-content/uploads/doruva-demo-assets/<slug>.zip (no network);
 * 5. a download from DORUVA_STARTER_SITES_ASSET_BASE (default https://doruva.com/demo-assets/) + <slug>.zip.
 *
 * Every zip is checked against the size and sha256 recorded in demos/demos.json
 * before it is unpacked into a temporary folder inside uploads, which is removed
 * when the import finishes.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * Media pack handling.
 */
class Assets {

	const DEFAULT_BASE = 'https://doruva.com/demo-assets/';
	const OPTION       = 'doruva_ss_media';

	/**
	 * Base URL the media packs are downloaded from (always ends with a slash).
	 *
	 * @return string
	 */
	public static function base_url() {
		$base = defined( 'DORUVA_STARTER_SITES_ASSET_BASE' ) ? (string) DORUVA_STARTER_SITES_ASSET_BASE : self::DEFAULT_BASE;
		/**
		 * Filters the base URL of the demo media packs.
		 *
		 * @param string $base Base URL, e.g. https://doruva.com/demo-assets/.
		 */
		$base = (string) apply_filters( 'doruva_ss_asset_base', $base );
		return trailingslashit( esc_url_raw( $base ) );
	}

	/**
	 * Pack metadata from demos.json: file, size, sha256, files (and an optional full url).
	 *
	 * @param string $slug Demo slug.
	 * @return array|null
	 */
	public static function info( $slug ) {
		$demo = Demos::get( $slug );
		if ( ! $demo || empty( $demo['assets'] ) || ! is_array( $demo['assets'] ) ) {
			return null;
		}
		$info         = $demo['assets'];
		$info['file'] = sanitize_file_name( $info['file'] ?? $slug . '.zip' );
		return $info;
	}

	/**
	 * Download URL of a demo's media pack.
	 *
	 * @param string $slug Demo slug.
	 * @return string
	 */
	public static function url( $slug ) {
		$info = self::info( $slug );
		$url  = '';
		if ( $info ) {
			$url = ! empty( $info['url'] ) ? (string) $info['url'] : self::base_url() . rawurlencode( $info['file'] );
		}
		/**
		 * Filters the download URL of one media pack.
		 *
		 * @param string $url  URL.
		 * @param string $slug Demo slug.
		 */
		return esc_url_raw( (string) apply_filters( 'doruva_ss_asset_url', $url, $slug ) );
	}

	/**
	 * Folder for local packs (offline fallback).
	 *
	 * @return string
	 */
	public static function local_root() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'doruva-demo-assets';
	}

	/**
	 * Folder for temporary, unpacked media (inside uploads).
	 *
	 * @return string
	 */
	public static function work_root() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'doruva-starter-sites-tmp';
	}

	/**
	 * Whether a demo's media can be used without a download.
	 *
	 * @param string $slug Demo slug.
	 * @return bool
	 */
	public static function has_local( $slug ) {
		$info = self::info( $slug );
		$root = trailingslashit( self::local_root() );
		return is_dir( $root . $slug . '/images' ) || ( $info && is_readable( $root . $info['file'] ) );
	}

	/**
	 * URL of a full-page or mobile preview image. A local copy in
	 * uploads/doruva-demo-assets/previews/ wins; otherwise the image is loaded
	 * from the asset base when the administrator opens the preview.
	 *
	 * @param string $slug Demo slug.
	 * @param string $kind full|mobile.
	 * @return string
	 */
	public static function preview_url( $slug, $kind ) {
		$demo = Demos::get( $slug );
		$path = $demo['previews'][ $kind ] ?? '';
		if ( ! $path || ! preg_match( '#^previews/[a-z0-9\-]+\.webp$#', $path ) ) {
			return '';
		}
		if ( is_readable( trailingslashit( self::local_root() ) . $path ) ) {
			$uploads = wp_upload_dir( null, false );
			return trailingslashit( $uploads['baseurl'] ) . 'doruva-demo-assets/' . $path;
		}
		return self::base_url() . $path;
	}

	/**
	 * The folder with the current import's media files.
	 *
	 * @param string $slug Demo slug.
	 * @return string|\WP_Error
	 */
	public static function source_dir( $slug ) {
		$current = get_option( self::OPTION, array() );
		if ( is_array( $current ) && ( $current['slug'] ?? '' ) === $slug && ! empty( $current['dir'] ) && is_dir( $current['dir'] ) ) {
			return $current['dir'];
		}
		return new \WP_Error( 'doruva_ss_no_media', __( 'The demo media are not ready yet.', 'doruva-starter-sites' ) );
	}

	/**
	 * Import step "media": finds, downloads, verifies and unpacks the media pack.
	 *
	 * @param string $slug Demo slug.
	 * @param array  $data Pack data (content.json).
	 * @param array  $args Step arguments; 'assets' (a local path) is only accepted from WP-CLI.
	 * @return array|\WP_Error
	 */
	public static function prepare( $slug, $data, $args = array() ) {
		$info = self::info( $slug );

		// 1. A path given on the command line.
		if ( ! empty( $args['assets'] ) ) {
			$path = wp_normalize_path( (string) $args['assets'] );
			if ( is_dir( $path ) ) {
				$dir = is_dir( $path . '/images' ) ? $path . '/images' : ( is_dir( $path . '/' . $slug . '/images' ) ? $path . '/' . $slug . '/images' : $path );
				return self::use_dir( $slug, $dir, false, __( 'Using the media folder given on the command line.', 'doruva-starter-sites' ) );
			}
			if ( is_readable( $path ) ) {
				return self::use_zip( $slug, $path, $info, __( 'Media pack from the command line verified and unpacked.', 'doruva-starter-sites' ) );
			}
			/* translators: %s: file path. */
			return new \WP_Error( 'doruva_ss_bad_path', sprintf( __( 'No media pack was found at %s.', 'doruva-starter-sites' ), $path ) );
		}

		// 2. A pack that carries its own images (e.g. added with doruva_ss_pack_dirs).
		if ( ! empty( $data['_dir'] ) && is_dir( $data['_dir'] . '/images' ) ) {
			return self::use_dir( $slug, $data['_dir'] . '/images', false, __( 'Using the images inside the demo pack.', 'doruva-starter-sites' ) );
		}

		// 3–4. Local fallback in uploads/doruva-demo-assets/.
		$root = trailingslashit( self::local_root() );
		if ( is_dir( $root . $slug . '/images' ) ) {
			return self::use_dir( $slug, $root . $slug . '/images', false, __( 'Using the local media folder; nothing was downloaded.', 'doruva-starter-sites' ) );
		}
		if ( $info && is_readable( $root . $info['file'] ) ) {
			return self::use_zip( $slug, $root . $info['file'], $info, __( 'Local media pack verified and unpacked; nothing was downloaded.', 'doruva-starter-sites' ) );
		}

		if ( ! $info ) {
			return new \WP_Error( 'doruva_ss_no_pack_info', __( 'This starter site has no media pack.', 'doruva-starter-sites' ) );
		}

		/**
		 * Filters whether media packs may be downloaded. Return false on hosts
		 * without outbound HTTP; imports then need a local pack.
		 *
		 * @param bool   $allow Default true.
		 * @param string $slug  Demo slug.
		 */
		if ( ! empty( $args['no_download'] ) || ! apply_filters( 'doruva_ss_allow_download', true, $slug ) ) {
			return new \WP_Error(
				'doruva_ss_download_disabled',
				/* translators: 1: zip file name, 2: folder. */
				sprintf( __( 'Downloading is turned off. Put %1$s into %2$s and try again.', 'doruva-starter-sites' ), $info['file'], 'wp-content/uploads/doruva-demo-assets/' )
			);
		}

		// 5. Download.
		$url = self::url( $slug );
		if ( ! $url || ! preg_match( '#^https?://#i', $url ) ) {
			return new \WP_Error( 'doruva_ss_bad_url', __( 'The media pack address is not valid.', 'doruva-starter-sites' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		/**
		 * Filters the download timeout in seconds.
		 *
		 * @param int $timeout Seconds.
		 */
		$timeout = (int) apply_filters( 'doruva_ss_download_timeout', 300 );
		$tmp     = download_url( $url, max( 30, $timeout ) );
		if ( is_wp_error( $tmp ) ) {
			return new \WP_Error(
				'doruva_ss_download_failed',
				sprintf(
					/* translators: 1: URL, 2: error message, 3: zip file name. */
					__( 'The photos and videos could not be downloaded from %1$s (%2$s). Check the connection and try again. Without internet access, put %3$s into wp-content/uploads/doruva-demo-assets/.', 'doruva-starter-sites' ),
					$url,
					$tmp->get_error_message(),
					$info['file']
				),
				array( 'status' => 502 )
			);
		}
		$result = self::use_zip( $slug, $tmp, $info, __( 'Media pack downloaded, verified and unpacked.', 'doruva-starter-sites' ) );
		wp_delete_file( $tmp );
		return $result;
	}

	/**
	 * Uses a folder as the media source.
	 *
	 * @param string $slug    Demo slug.
	 * @param string $dir     Folder.
	 * @param bool   $temp    Whether the folder is temporary.
	 * @param string $message Step message.
	 * @return array|\WP_Error
	 */
	private static function use_dir( $slug, $dir, $temp, $message ) {
		$dir = untrailingslashit( wp_normalize_path( $dir ) );
		if ( ! is_dir( $dir ) ) {
			return new \WP_Error( 'doruva_ss_no_media', __( 'The demo media folder could not be found.', 'doruva-starter-sites' ) );
		}
		update_option(
			self::OPTION,
			array(
				'slug' => $slug,
				'dir'  => $dir,
				'temp' => (bool) $temp,
			),
			false
		);
		return array( 'message' => $message );
	}

	/**
	 * Verifies and unpacks a zip into a temporary folder in uploads.
	 *
	 * @param string     $slug    Demo slug.
	 * @param string     $zip     Zip file.
	 * @param array|null $info    Expected size and sha256.
	 * @param string     $message Step message.
	 * @return array|\WP_Error
	 */
	private static function use_zip( $slug, $zip, $info, $message ) {
		$check = self::verify( $zip, $info );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			return new \WP_Error( 'doruva_ss_fs', __( 'Could not access the file system.', 'doruva-starter-sites' ) );
		}
		self::cleanup();
		$target = trailingslashit( self::work_root() ) . $slug . '-' . strtolower( wp_generate_password( 8, false, false ) );
		if ( ! wp_mkdir_p( $target ) ) {
			return new \WP_Error( 'doruva_ss_fs', __( 'Could not access the file system.', 'doruva-starter-sites' ) );
		}
		global $wp_filesystem;
		$wp_filesystem->put_contents( trailingslashit( self::work_root() ) . 'index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		$result = unzip_file( $zip, $target );
		if ( is_wp_error( $result ) ) {
			self::cleanup();
			return new \WP_Error(
				'doruva_ss_unzip',
				/* translators: %s: error message. */
				sprintf( __( 'The media pack could not be unpacked: %s', 'doruva-starter-sites' ), $result->get_error_message() )
			);
		}
		self::keep_media_only( $target );
		$dir = is_dir( $target . '/' . $slug . '/images' ) ? $target . '/' . $slug . '/images' : $target . '/images';
		if ( ! is_dir( $dir ) ) {
			self::cleanup();
			return new \WP_Error( 'doruva_ss_bad_pack', __( 'The media pack does not contain an images folder.', 'doruva-starter-sites' ) );
		}
		return self::use_dir( $slug, $dir, true, $message );
	}

	/**
	 * Deletes every unpacked file that is not an image or a video, so nothing executable
	 * or server-configuring can remain in the uploads folder, even for a pack that changed.
	 *
	 * @param string $dir Unpacked folder.
	 */
	private static function keep_media_only( $dir ) {
		$allowed = array( 'webp', 'png', 'jpg', 'jpeg', 'gif', 'avif', 'mp4', 'webm' );
		$items   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			if ( $item->isLink() || ( $item->isFile() && ! in_array( strtolower( $item->getExtension() ), $allowed, true ) ) ) {
				wp_delete_file( $item->getPathname() );
			}
		}
		file_put_contents( trailingslashit( $dir ) . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Folder created by this request; WP_Filesystem is already initialised above.
	}

	/**
	 * Checks a zip's size and sha256 against demos.json.
	 *
	 * @param string     $zip  File.
	 * @param array|null $info Expected values.
	 * @return true|\WP_Error
	 */
	public static function verify( $zip, $info ) {
		if ( ! $info || empty( $info['sha256'] ) ) {
			/**
			 * Filters whether a pack without a recorded checksum may be used.
			 *
			 * @param bool $allow Default false.
			 */
			return apply_filters( 'doruva_ss_allow_unverified_pack', false ) ? true : new \WP_Error( 'doruva_ss_no_checksum', __( 'The media pack has no checksum to verify against.', 'doruva-starter-sites' ) );
		}
		$size = (int) filesize( $zip );
		$hash = (string) hash_file( 'sha256', $zip );
		if ( ( ! empty( $info['size'] ) && (int) $info['size'] !== $size ) || ! hash_equals( strtolower( (string) $info['sha256'] ), $hash ) ) {
			return new \WP_Error(
				'doruva_ss_checksum',
				/* translators: %s: zip file name. */
				sprintf( __( 'The media pack %s is damaged or belongs to a different plugin version (checksum mismatch). Update the plugin, or replace the file, and try again.', 'doruva-starter-sites' ), $info['file'] ?? '' )
			);
		}
		return true;
	}

	/**
	 * Removes unpacked temporary media and forgets the current source.
	 */
	public static function cleanup() {
		delete_option( self::OPTION );
		$root = self::work_root();
		if ( ! is_dir( $root ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( $root, true );
		}
	}
}
