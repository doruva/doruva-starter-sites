<?php
/**
 * WP-CLI commands: wp doruva-starter-sites <list|import|reset>.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * Imports and removes Doruva starter sites from the command line.
 */
class CLI {

	/**
	 * Lists the starter sites and where their media would come from.
	 *
	 * ## EXAMPLES
	 *
	 *     wp doruva-starter-sites list
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$rows = array();
		foreach ( Demos::all() as $slug => $demo ) {
			$rows[] = array(
				'slug'   => $slug,
				'title'  => $demo['title'] ?? $slug,
				'media'  => ! empty( $demo['assets']['size'] ) ? size_format( (int) $demo['assets']['size'], 1 ) : '-',
				'source' => Assets::has_local( $slug ) ? 'local (uploads/doruva-demo-assets)' : Assets::url( $slug ),
			);
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'slug', 'title', 'media', 'source' ) );
	}

	/**
	 * Imports a starter site.
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Demo slug, e.g. kerte.
	 *
	 * [--reset]
	 * : Remove previously imported demo content first.
	 *
	 * [--assets=<path>]
	 * : Use a local media pack: a <slug>.zip (checked against its sha256) or a folder with the images.
	 *
	 * [--offline]
	 * : Never download; fail unless a local media pack is found.
	 *
	 * ## EXAMPLES
	 *
	 *     wp doruva-starter-sites import kerte --reset
	 *     wp doruva-starter-sites import kerte --assets=/path/to/kerte.zip
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function import( $args, $assoc_args ) {
		$slug = sanitize_key( $args[0] );
		if ( ! Demos::get( $slug ) ) {
			\WP_CLI::error( sprintf( 'Unknown starter site "%s". Run "wp doruva-starter-sites list".', $slug ) );
		}
		self::ensure_user();
		$keys   = array_keys( Importer::steps() );
		$step   = $keys[0];
		$offset = 0;
		$start  = microtime( true );
		while ( $step ) {
			$result = Importer::run(
				$slug,
				$step,
				array(
					'offset'      => $offset,
					'reset'       => ! empty( $assoc_args['reset'] ) && 'prepare' === $step,
					'assets'      => $assoc_args['assets'] ?? '',
					'no_download' => ! empty( $assoc_args['offline'] ),
				)
			);
			if ( is_wp_error( $result ) ) {
				\WP_CLI::error( $step . ': ' . $result->get_error_message() );
			}
			\WP_CLI::log( sprintf( '%-8s %s', $step, $result['message'] ) );
			$offset = $result['offset'] ?? 0;
			$step   = $result['next'] ?? '';
		}
		\WP_CLI::success( sprintf( '%s imported in %.1fs.', $slug, microtime( true ) - $start ) );
	}

	/**
	 * Removes everything the importer created and restores the backed-up settings.
	 *
	 * ## EXAMPLES
	 *
	 *     wp doruva-starter-sites reset
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function reset( $args, $assoc_args ) {
		self::ensure_user();
		Assets::cleanup();
		$result = State::reset();
		\WP_CLI::success( sprintf( 'Removed %d items.', $result['removed'] ) );
	}

	/**
	 * Runs as the first administrator when no --user was given.
	 */
	private static function ensure_user() {
		if ( get_current_user_id() ) {
			return;
		}
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		if ( $admins ) {
			wp_set_current_user( (int) $admins[0] );
		}
	}
}
