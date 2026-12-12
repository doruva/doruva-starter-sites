<?php
/**
 * Settings and import state, plus the reset routine.
 *
 * Everything the importer creates is tagged with the `_doruva_ss_demo` meta
 * key, and every option it changes is backed up first. Reset only removes
 * tagged items and restores the backed-up options.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * State helper.
 */
class State {

	const META          = '_doruva_ss_demo';
	const OPTION_STATE  = 'doruva_ss_state';
	const OPTION_CONFIG = 'doruva_ss_settings';

	/**
	 * Reads a setting.
	 *
	 * @param string $key Setting key: purge.
	 * @return bool
	 */
	public static function setting( $key ) {
		$settings = get_option( self::OPTION_CONFIG, array() );
		return ! empty( $settings[ $key ] );
	}

	/**
	 * Saves settings.
	 *
	 * @param array $values Key => bool.
	 */
	public static function save_settings( $values ) {
		$settings = (array) get_option( self::OPTION_CONFIG, array() );
		foreach ( array( 'purge' ) as $key ) {
			if ( isset( $values[ $key ] ) ) {
				$settings[ $key ] = (bool) $values[ $key ];
			}
		}
		update_option( self::OPTION_CONFIG, $settings, false );
	}

	/**
	 * Returns the stored import state.
	 *
	 * @return array
	 */
	public static function get() {
		$state = get_option( self::OPTION_STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Persists the import state.
	 *
	 * @param array $state State.
	 */
	public static function set( $state ) {
		update_option( self::OPTION_STATE, $state, false );
	}

	/**
	 * Backs up an option once per import so reset can restore it.
	 *
	 * @param string $name Option name.
	 */
	public static function backup_option( $name ) {
		$state = self::get();
		if ( ! isset( $state['options'] ) || ! is_array( $state['options'] ) ) {
			$state['options'] = array();
		}
		if ( ! array_key_exists( $name, $state['options'] ) ) {
			$value                     = get_option( $name, null );
			$state['options'][ $name ] = array(
				'exists' => null !== $value,
				'value'  => $value,
			);
			self::set( $state );
		}
	}

	/**
	 * Number of items created by previous imports.
	 *
	 * @return int
	 */
	public static function count_items() {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'no_found_rows'  => true,
			)
		);
		$extra = get_posts(
			array(
				'post_type'      => array( 'attachment', 'wp_navigation', 'wp_template', 'wp_template_part', 'doruva_schema' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'no_found_rows'  => true,
			)
		);
		return count( array_unique( array_merge( $posts, $extra ) ) );
	}

	/**
	 * Summary for the admin UI.
	 *
	 * @return array
	 */
	public static function summary() {
		$state = self::get();
		return array(
			'demo'     => $state['demo'] ?? '',
			'finished' => ! empty( $state['finished'] ),
			'date'     => $state['date'] ?? '',
			'items'    => self::count_items(),
		);
	}

	/**
	 * Absolute paths of an attachment's original file and all generated sizes.
	 *
	 * @param int $id Attachment ID.
	 * @return string[]
	 */
	private static function attachment_files( $id ) {
		$file = get_attached_file( $id );
		if ( ! $file ) {
			return array();
		}
		$files = array( $file );
		$meta  = wp_get_attachment_metadata( $id );
		$dir   = trailingslashit( dirname( $file ) );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $dir . wp_basename( $size['file'] );
				}
			}
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = $dir . wp_basename( $meta['original_image'] );
		}
		return $files;
	}

	/**
	 * Removes everything earlier imports created and restores options.
	 *
	 * @return array{removed:int}
	 */
	public static function reset() {
		$removed = 0;
		$types   = array( 'post', 'page', 'attachment', 'wp_navigation', 'wp_template', 'wp_template_part', 'doruva_schema' );
		$ids     = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$type = get_post_type( $id );
			if ( 'attachment' === $type ) {
				$files = self::attachment_files( $id );
				$ok    = wp_delete_attachment( $id, true );
				// Some hosts (e.g. Windows paths) leave generated sizes behind; remove leftovers.
				foreach ( $files as $file ) {
					if ( file_exists( $file ) ) {
						wp_delete_file( $file );
					}
				}
			} else {
				$ok = wp_delete_post( $id, true );
			}
			if ( $ok ) {
				++$removed;
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => array( 'category', 'post_tag' ),
				'hide_empty' => false,
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( wp_delete_term( $term->term_id, $term->taxonomy ) ) {
					++$removed;
				}
			}
		}

		// Demo authors.
		$users = get_users(
			array(
				'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'   => 'ID',
			)
		);
		if ( $users ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( $users as $user_id ) {
				if ( (int) $user_id !== get_current_user_id() && wp_delete_user( (int) $user_id, get_current_user_id() ? get_current_user_id() : null ) ) {
					++$removed;
				}
			}
		}

		$state = self::get();

		// Restore existing template parts / global styles the importer modified.
		foreach ( (array) ( $state['restore_posts'] ?? array() ) as $post_id => $content ) {
			if ( get_post( (int) $post_id ) ) {
				wp_update_post(
					array(
						'ID'           => (int) $post_id,
						'post_content' => wp_slash( $content ),
					)
				);
			}
		}

		foreach ( (array) ( $state['options'] ?? array() ) as $name => $backup ) {
			if ( empty( $backup['exists'] ) ) {
				delete_option( $name );
			} else {
				update_option( $name, $backup['value'] );
			}
		}

		if ( ! empty( $state['theme_mods'] ) && is_array( $state['theme_mods'] ) ) {
			foreach ( $state['theme_mods'] as $mod => $value ) {
				if ( null === $value ) {
					remove_theme_mod( $mod );
				} else {
					set_theme_mod( $mod, $value );
				}
			}
		}

		if ( class_exists( '\WP_Theme_JSON_Resolver' ) ) {
			\WP_Theme_JSON_Resolver::clean_cached_data();
		}

		delete_option( self::OPTION_STATE );

		/**
		 * Fires after imported demo content was removed.
		 *
		 * @param int   $removed Number of removed items.
		 * @param array $state   The state before reset.
		 */
		do_action( 'doruva_ss_after_reset', $removed, $state );

		return array( 'removed' => $removed );
	}
}
