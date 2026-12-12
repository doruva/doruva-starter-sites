<?php
/**
 * Step-based importer. Each REST request runs one short step so the admin UI
 * can show progress and no request runs into a time-out.
 *
 * @package Doruva_Starter_Sites
 */

namespace Doruva\StarterSites;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
class Importer {

	/**
	 * Images processed per request.
	 */
	const IMAGE_BATCH = 3;

	/**
	 * Ordered list of steps.
	 *
	 * @return array<string,string> Step => label.
	 */
	public static function steps() {
		$steps = array(
			'media'   => __( 'Getting the photos and videos', 'doruva-starter-sites' ),
			'prepare' => __( 'Preparing the theme', 'doruva-starter-sites' ),
			'styles'  => __( 'Applying the style variation', 'doruva-starter-sites' ),
			'images'  => __( 'Importing images', 'doruva-starter-sites' ),
			'content' => __( 'Creating pages and posts', 'doruva-starter-sites' ),
			'site'    => __( 'Setting up menus, header and footer', 'doruva-starter-sites' ),
			'seo'     => __( 'Configuring search engine data', 'doruva-starter-sites' ),
			'finish'  => __( 'Finishing', 'doruva-starter-sites' ),
		);
		/**
		 * Filters the import steps. Add a step and handle it with the
		 * `doruva_ss_import_step_{step}` filter.
		 *
		 * @param array $steps Step => label.
		 */
		return apply_filters( 'doruva_ss_import_steps', $steps );
	}

	/**
	 * Runs one step.
	 *
	 * @param string $slug  Demo slug.
	 * @param string $step  Step name.
	 * @param array  $args  Extra arguments (reset, offset).
	 * @return array|\WP_Error
	 */
	public static function run( $slug, $step, $args = array() ) {
		$steps = self::steps();
		if ( ! isset( $steps[ $step ] ) ) {
			return new \WP_Error( 'doruva_ss_bad_step', __( 'Unknown import step.', 'doruva-starter-sites' ) );
		}
		$data = Demos::content( $slug );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 'media' === $step ? 420 : 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Downloads and image processing can be slow on small hosts.
		}

		switch ( $step ) {
			case 'media':
				// Runs before anything on the site changes, so a failed download leaves the site as it was.
				$result = Assets::prepare( $slug, $data, $args );
				break;
			case 'prepare':
				$result = self::prepare( $slug, $data, ! empty( $args['reset'] ) );
				break;
			case 'styles':
				$result = self::styles( $data );
				break;
			case 'images':
				$result = self::images( $slug, $data, isset( $args['offset'] ) ? absint( $args['offset'] ) : 0, $args );
				break;
			case 'content':
				$result = self::content( $data );
				break;
			case 'site':
				$result = self::site( $data );
				break;
			case 'seo':
				$result = self::seo( $data );
				break;
			case 'finish':
				$result = self::finish( $slug );
				break;
			default:
				/**
				 * Handles a custom import step.
				 *
				 * @param array|\WP_Error $result Result with 'message' and optional 'offset'.
				 * @param array           $data   Demo pack data.
				 * @param array           $args   Request arguments.
				 */
				$result = apply_filters( 'doruva_ss_import_step_' . $step, array( 'message' => '' ), $data, $args );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$keys = array_keys( $steps );
		$pos  = array_search( $step, $keys, true );
		$next = isset( $result['offset'] ) ? $step : ( $keys[ $pos + 1 ] ?? '' );

		return array(
			'step'    => $step,
			'next'    => $next,
			'offset'  => $result['offset'] ?? 0,
			'message' => $result['message'] ?? $steps[ $step ],
			'done'    => '' === $next,
		);
	}

	/* --------------------------------------------------------------- Steps */

	/**
	 * Optionally resets, activates the theme and starts a fresh state.
	 *
	 * @param string $slug  Demo slug.
	 * @param array  $data  Pack data.
	 * @param bool   $reset Remove previous demo content first.
	 * @return array|\WP_Error
	 */
	private static function prepare( $slug, $data, $reset ) {
		$theme = wp_get_theme( DORUVA_SS_THEME );
		if ( ! $theme->exists() ) {
			return new \WP_Error( 'doruva_ss_no_theme', __( 'Doruva Thema is not installed. Install the theme from Appearance → Themes first.', 'doruva-starter-sites' ) );
		}
		$required = self::require_plugins( $data );
		if ( is_wp_error( $required ) ) {
			return $required;
		}
		if ( $reset ) {
			State::reset();
		}

		/**
		 * Fires before a starter site import starts.
		 *
		 * @param string $slug Demo slug.
		 * @param array  $data Pack data.
		 */
		do_action( 'doruva_ss_before_import', $slug, $data );

		if ( get_stylesheet() !== DORUVA_SS_THEME ) {
			switch_theme( DORUVA_SS_THEME );
		}

		$old   = State::get();
		$state = array(
			'demo'          => $slug,
			'date'          => current_time( 'mysql' ),
			'finished'      => false,
			'options'       => $old['options'] ?? array(),
			'theme_mods'    => $old['theme_mods'] ?? array(),
			'restore_posts' => $old['restore_posts'] ?? array(),
			'images'        => array(),
			'pages'         => array(),
			'nav'           => 0,
			'users'         => array(),
		);
		State::set( $state );

		return array( 'message' => __( 'Theme is active.', 'doruva-starter-sites' ) );
	}

	/**
	 * Writes the style variation into the user's global styles.
	 *
	 * @param array $data Pack data.
	 * @return array|\WP_Error
	 */
	private static function styles( $data ) {
		$variation = sanitize_file_name( $data['variation'] ?? '' );
		$file      = get_theme_file_path( 'styles/' . $variation . '.json' );
		$json      = $variation && file_exists( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
		if ( ! is_array( $json ) ) {
			$json = array();
		}

		$config = array(
			'version'                     => 3,
			'isGlobalStylesUserThemeJSON' => true,
			'settings'                    => $json['settings'] ?? new \stdClass(),
			'styles'                      => $json['styles'] ?? new \stdClass(),
		);
		if ( ! empty( $json['title'] ) ) {
			$config['title'] = $json['title'];
		}

		$existing = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), false );
		$state    = State::get();
		if ( ! empty( $existing['ID'] ) ) {
			$post_id = (int) $existing['ID'];
			if ( ! get_post_meta( $post_id, State::META, true ) && ! isset( $state['restore_posts'][ $post_id ] ) ) {
				$state['restore_posts'][ $post_id ] = get_post_field( 'post_content', $post_id, 'raw' );
				State::set( $state );
			}
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( wp_json_encode( $config ) ),
				)
			);
		} else {
			$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
			if ( $post_id ) {
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_content' => wp_slash( wp_json_encode( $config ) ),
					)
				);
				update_post_meta( $post_id, State::META, sanitize_key( $data['slug'] ?? '1' ) );
			}
		}
		\WP_Theme_JSON_Resolver::clean_cached_data();

		/* translators: %s: style variation name. */
		return array( 'message' => sprintf( __( 'Style “%s” applied.', 'doruva-starter-sites' ), $json['title'] ?? $variation ) );
	}

	/**
	 * Imports a batch of images into the media library.
	 *
	 * @param string $slug   Demo slug.
	 * @param array  $data   Pack data.
	 * @param int    $offset Index to start at.
	 * @param array  $args   Step arguments.
	 * @return array|\WP_Error
	 */
	private static function images( $slug, $data, $offset, $args = array() ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$media_dir = Assets::source_dir( $slug );
		if ( is_wp_error( $media_dir ) ) {
			// Callers that start at "prepare" (older scripts) get local media here. Never download
			// at this point: the site has already changed and a download belongs in the first step.
			$ready = Assets::prepare( $slug, $data, array_merge( $args, array( 'no_download' => true ) ) );
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			$media_dir = Assets::source_dir( $slug );
			if ( is_wp_error( $media_dir ) ) {
				return $media_dir;
			}
		}

		$images = (array) ( $data['images'] ?? array() );
		$keys   = array_keys( $images );
		$total  = count( $keys );
		$state  = State::get();
		$batch  = array_slice( $keys, $offset, self::IMAGE_BATCH );

		if ( $batch && ! WP_Filesystem() ) {
			return new \WP_Error( 'doruva_ss_fs', __( 'Could not access the file system.', 'doruva-starter-sites' ) );
		}
		global $wp_filesystem;

		foreach ( $batch as $key ) {
			if ( ! empty( $state['images'][ $key ] ) && get_post( $state['images'][ $key ] ) ) {
				continue;
			}
			$image = $images[ $key ];
			$file  = sanitize_file_name( $image['file'] ?? '' );
			$src   = $media_dir . '/' . $file;
			if ( ! $file || ! is_readable( $src ) ) {
				/* translators: %s: file name. */
				return new \WP_Error( 'doruva_ss_missing_file', sprintf( __( 'The media pack is missing %s.', 'doruva-starter-sites' ), $file ) );
			}
			$tmp = wp_tempnam( $file );
			if ( ! $tmp || ! $wp_filesystem->copy( $src, $tmp, true ) ) {
				return new \WP_Error( 'doruva_ss_copy', __( 'An image could not be copied.', 'doruva-starter-sites' ) );
			}
			$file_array = array(
				'name'     => sanitize_file_name( $slug . '-' . $file ),
				'tmp_name' => $tmp,
			);
			$title  = ! empty( $image['title'] ) ? $image['title'] : ( $image['alt'] ?? $key );
			$att_id = media_handle_sideload( $file_array, 0, $title );
			if ( is_wp_error( $att_id ) && 'upload_error' === $att_id->get_error_code() ) {
				// A locked file with the same name can block the move on some hosts; retry once under a fresh name.
				$tmp = wp_tempnam( $file );
				if ( $tmp && $wp_filesystem->copy( $src, $tmp, true ) ) {
					$info       = pathinfo( $file );
					$file_array = array(
						'name'     => sanitize_file_name( $slug . '-' . $info['filename'] . '-' . strtolower( wp_generate_password( 4, false, false ) ) . '.' . $info['extension'] ),
						'tmp_name' => $tmp,
					);
					$att_id     = media_handle_sideload( $file_array, 0, $title );
				}
			}
			if ( is_wp_error( $att_id ) ) {
				wp_delete_file( $tmp );
				return $att_id;
			}
			update_post_meta( $att_id, '_wp_attachment_image_alt', sanitize_text_field( $image['alt'] ?? '' ) );
			update_post_meta( $att_id, State::META, $slug );
			$state['images'][ $key ] = $att_id;
			State::set( $state );
		}

		$done = min( $offset + self::IMAGE_BATCH, $total );
		/* translators: 1: images done, 2: total images. */
		$message = sprintf( __( 'Imported %1$d of %2$d images.', 'doruva-starter-sites' ), $done, $total );
		if ( $done < $total ) {
			return array(
				'offset'  => $done,
				'message' => $message,
				'percent' => $total ? (int) round( 100 * $done / $total ) : 100,
			);
		}
		return array( 'message' => $message );
	}

	/**
	 * Creates categories, pages and posts.
	 *
	 * @param array $data Pack data.
	 * @return array
	 */
	private static function content( $data ) {
		$slug  = sanitize_key( $data['slug'] );
		$state = State::get();

		// Categories.
		$state['terms'] = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $cat ) {
			$existing = get_term_by( 'slug', $cat['slug'], 'category' );
			if ( $existing ) {
				$state['terms'][ $cat['slug'] ] = (int) $existing->term_id;
				continue;
			}
			$term = wp_insert_term(
				$cat['name'],
				'category',
				array(
					'slug'        => sanitize_title( $cat['slug'] ),
					'description' => $cat['description'] ?? '',
				)
			);
			if ( ! is_wp_error( $term ) ) {
				add_term_meta( $term['term_id'], State::META, $slug, true );
				$state['terms'][ $cat['slug'] ] = (int) $term['term_id'];
			}
		}

		// Tags with a description (e.g. a blog's series); posts can also create plain tags by name.
		foreach ( (array) ( $data['tags'] ?? array() ) as $tag ) {
			if ( empty( $tag['name'] ) || term_exists( $tag['name'], 'post_tag' ) ) {
				continue;
			}
			$term = wp_insert_term(
				$tag['name'],
				'post_tag',
				array(
					'slug'        => sanitize_title( $tag['slug'] ?? $tag['name'] ),
					'description' => $tag['description'] ?? '',
				)
			);
			if ( ! is_wp_error( $term ) ) {
				add_term_meta( $term['term_id'], State::META, $slug, true );
			}
		}

		// Authors (with a local profile photo and a short bio for author pages and structured data).
		$state['users'] = self::authors( $data, $state );
		State::set( $state );

		// Pages: insert first so every page can link to every other page.
		$state['pages'] = array();
		foreach ( (array) ( $data['pages'] ?? array() ) as $page ) {
			$id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => sanitize_text_field( $page['title'] ),
					'post_name'      => sanitize_title( $page['slug'] ),
					'post_content'   => '',
					'post_excerpt'   => $page['excerpt'] ?? '',
					'menu_order'     => (int) ( $page['order'] ?? 0 ),
					'comment_status' => 'closed',
					'meta_input'     => array( State::META => $slug ),
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				$state['pages'][ $page['key'] ] = $id;
				if ( ! empty( $page['template'] ) ) {
					update_post_meta( $id, '_wp_page_template', sanitize_key( $page['template'] ) );
				}
				if ( ! empty( $page['image'] ) && ! empty( $state['images'][ $page['image'] ] ) ) {
					set_post_thumbnail( $id, $state['images'][ $page['image'] ] );
				}
			}
		}
		// Parent pages (e.g. /hizmetler/strateji-ve-buyume/).
		foreach ( (array) ( $data['pages'] ?? array() ) as $page ) {
			if ( ! empty( $page['parent'] ) && ! empty( $state['pages'][ $page['key'] ] ) && ! empty( $state['pages'][ $page['parent'] ] ) ) {
				wp_update_post(
					array(
						'ID'          => $state['pages'][ $page['key'] ],
						'post_parent' => $state['pages'][ $page['parent'] ],
					)
				);
			}
		}
		State::set( $state );

		// Posts.
		$state['posts'] = array();
		foreach ( (array) ( $data['posts'] ?? array() ) as $post ) {
			$cats = array();
			foreach ( (array) ( $post['categories'] ?? array() ) as $c ) {
				if ( isset( $state['terms'][ $c ] ) ) {
					$cats[] = $state['terms'][ $c ];
				}
			}
			$id = wp_insert_post(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'post_title'     => sanitize_text_field( $post['title'] ),
					'post_name'      => sanitize_title( $post['slug'] ),
					'post_excerpt'   => $post['excerpt'] ?? '',
					'post_date'      => $post['date'] ?? current_time( 'mysql' ),
					'post_content'   => '',
					'post_category'  => $cats,
					'post_author'    => ! empty( $post['author'] ) && ! empty( $state['users'][ $post['author'] ] ) ? (int) $state['users'][ $post['author'] ] : get_current_user_id(),
					'comment_status' => 'closed',
					'meta_input'     => array( State::META => $slug ),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			$state['posts'][ $post['slug'] ] = $id;
			if ( ! empty( $post['tags'] ) ) {
				$tag_ids = array();
				foreach ( (array) $post['tags'] as $tag_name ) {
					$tag = term_exists( $tag_name, 'post_tag' );
					if ( ! $tag ) {
						$tag = wp_insert_term( $tag_name, 'post_tag' );
						if ( ! is_wp_error( $tag ) ) {
							add_term_meta( $tag['term_id'], State::META, $slug, true );
						}
					}
					if ( $tag && ! is_wp_error( $tag ) ) {
						$tag_ids[] = (int) $tag['term_id'];
					}
				}
				wp_set_post_terms( $id, $tag_ids, 'post_tag' );
			}
			if ( ! empty( $post['image'] ) && ! empty( $state['images'][ $post['image'] ] ) ) {
				set_post_thumbnail( $id, $state['images'][ $post['image'] ] );
			}
		}
		State::set( $state );

		// Second pass: content with resolved links and images.
		foreach ( (array) ( $data['pages'] ?? array() ) as $page ) {
			if ( empty( $state['pages'][ $page['key'] ] ) ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'           => $state['pages'][ $page['key'] ],
					'post_content' => wp_slash( self::adapt( self::tokens( $page['content'] ?? '', $state ) ) ),
				)
			);
		}
		foreach ( (array) ( $data['posts'] ?? array() ) as $post ) {
			if ( empty( $state['posts'][ $post['slug'] ] ) ) {
				continue;
			}
			// A pack can pin the "last modified" date (e.g. the date of the last medical review);
			// otherwise the second pass would stamp every post with the import time.
			$modified = ! empty( $post['modified'] ) ? self::clean_date( $post['modified'] ) : '';
			if ( $modified ) {
				self::$modified = $modified;
				add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_modified' ), 99 );
			}
			wp_update_post(
				array(
					'ID'           => $state['posts'][ $post['slug'] ],
					'post_content' => wp_slash( self::adapt( self::tokens( $post['content'] ?? '', $state ) ) ),
				)
			);
			if ( $modified ) {
				remove_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_modified' ), 99 );
				self::$modified = '';
			}
		}

		/* translators: 1: number of pages, 2: number of posts. */
		return array( 'message' => sprintf( __( 'Created %1$d pages and %2$d posts.', 'doruva-starter-sites' ), count( $state['pages'] ), count( $state['posts'] ) ) );
	}

	/**
	 * Navigation, template parts, templates and site options.
	 *
	 * @param array $data Pack data.
	 * @return array
	 */
	private static function site( $data ) {
		$slug  = sanitize_key( $data['slug'] );
		$state = State::get();

		// Navigation menu.
		$menu = $data['menu'] ?? array();
		if ( ! empty( $menu['items'] ) ) {
			$links = '';
			foreach ( $menu['items'] as $item ) {
				$links .= self::nav_link( $item, $state );
			}
			$nav_id = wp_insert_post(
				array(
					'post_type'    => 'wp_navigation',
					'post_status'  => 'publish',
					'post_title'   => sanitize_text_field( $menu['title'] ?? $data['name'] ),
					'post_content' => wp_slash( $links ),
					'meta_input'   => array( State::META => $slug ),
				)
			);
			if ( $nav_id && ! is_wp_error( $nav_id ) ) {
				$state['nav'] = $nav_id;
			}
		}
		State::set( $state );

		// Template parts and templates.
		foreach ( (array) ( $data['parts'] ?? array() ) as $part => $markup ) {
			self::save_template( 'wp_template_part', sanitize_key( $part ), self::adapt( self::tokens( $markup, $state ) ), $slug );
		}
		foreach ( (array) ( $data['templates'] ?? array() ) as $template => $markup ) {
			self::save_template( 'wp_template', sanitize_key( $template ), self::adapt( self::tokens( $markup, $state ) ), $slug );
		}

		// Site options.
		$site = $data['site'] ?? array();
		foreach ( array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'site_logo', 'site_icon', 'wp_page_for_privacy_policy' ) as $opt ) {
			State::backup_option( $opt );
		}
		if ( ! empty( $site['title'] ) ) {
			update_option( 'blogname', sanitize_text_field( $site['title'] ) );
		}
		foreach ( array( 'date_format', 'time_format', 'start_of_week' ) as $opt ) {
			if ( isset( $site['options'][ $opt ] ) ) {
				State::backup_option( $opt );
				update_option( $opt, sanitize_text_field( (string) $site['options'][ $opt ] ) );
			}
		}
		if ( isset( $site['tagline'] ) ) {
			update_option( 'blogdescription', sanitize_text_field( $site['tagline'] ) );
		}
		$front = $data['front_page'] ?? '';
		if ( $front && ! empty( $state['pages'][ $front ] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $state['pages'][ $front ] );
		}
		$privacy = $data['privacy_page'] ?? '';
		if ( $privacy && ! empty( $state['pages'][ $privacy ] ) ) {
			update_option( 'wp_page_for_privacy_policy', $state['pages'][ $privacy ] );
		}
		$blog = $data['posts_page'] ?? '';
		if ( $blog && ! empty( $state['pages'][ $blog ] ) ) {
			update_option( 'page_for_posts', $state['pages'][ $blog ] );
		}

		$state = State::get();
		if ( ! array_key_exists( 'custom_logo', (array) ( $state['theme_mods'] ?? array() ) ) ) {
			$state['theme_mods']['custom_logo'] = get_theme_mod( 'custom_logo', null );
			State::set( $state );
		}
		$logo = ! empty( $site['logo'] ) && ! empty( $state['images'][ $site['logo'] ] ) ? (int) $state['images'][ $site['logo'] ] : 0;
		if ( $logo ) {
			update_option( 'site_logo', $logo );
			set_theme_mod( 'custom_logo', $logo );
		} else {
			delete_option( 'site_logo' );
			remove_theme_mod( 'custom_logo' );
		}
		if ( ! empty( $site['icon'] ) && ! empty( $state['images'][ $site['icon'] ] ) ) {
			update_option( 'site_icon', (int) $state['images'][ $site['icon'] ] );
		}

		return array( 'message' => __( 'Menus, header, footer and homepage are set.', 'doruva-starter-sites' ) );
	}

	/**
	 * Marks the import as complete.
	 *
	 * @param string $slug Demo slug.
	 * @return array
	 */
	private static function finish( $slug ) {
		Assets::cleanup();
		$state             = State::get();
		$state['finished'] = true;
		State::set( $state );
		\WP_Theme_JSON_Resolver::clean_cached_data();
		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'theme_json' );
		}

		/**
		 * Fires after a starter site was imported.
		 *
		 * @param string $slug  Demo slug.
		 * @param array  $state Import state (created IDs).
		 */
		do_action( 'doruva_ss_after_import', $slug, $state );

		return array( 'message' => __( 'Your starter site is ready.', 'doruva-starter-sites' ) );
	}

	/* ------------------------------------------------------------- Helpers */

	/**
	 * Modified date to keep while a post is updated (site time, Y-m-d H:i:s).
	 *
	 * @var string
	 */
	private static $modified = '';

	/**
	 * Validates a "Y-m-d H:i:s" date from a pack.
	 *
	 * @param string $date Date.
	 * @return string Valid date or empty string.
	 */
	private static function clean_date( $date ) {
		$date = sanitize_text_field( (string) $date );
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ? $date : '';
	}

	/**
	 * Keeps the pack's modified date on the post being updated.
	 *
	 * @param array $data Slashed post data.
	 * @return array
	 */
	public static function keep_modified( $data ) {
		if ( self::$modified ) {
			$data['post_modified']     = self::$modified;
			$data['post_modified_gmt'] = get_gmt_from_date( self::$modified );
		}
		return $data;
	}

	/**
	 * Replaces {{tokens}} in block markup.
	 *
	 * Supported: {{img:key}} (full size), {{imgl:key}} (large), {{imgt:key}} (thumbnail), {{id:key}}, {{url:page-key}}, {{post:slug}},
	 * {{cat:slug}}, {{catid:slug}} (one demo category ID), {{tag:slug}}, {{catids}} (all demo category IDs), {{nav}}, {{home}}, {{author:login}},
	 * {{theme:file}} (an image bundled with Doruva Thema).
	 *
	 * @param string $markup Markup.
	 * @param array  $state  Import state.
	 * @return string
	 */
	public static function tokens( $markup, $state ) {
		return preg_replace_callback(
			'/\{\{(img|imgl|imgt|id|url|post|catid|cat|catids|nav|home|theme|author|tag)(?::([a-z0-9\-_.]+))?\}\}/',
			static function ( $m ) use ( $state ) {
				$key = $m[2] ?? '';
				switch ( $m[1] ) {
					case 'img':
						return ! empty( $state['images'][ $key ] ) ? (string) wp_get_attachment_url( $state['images'][ $key ] ) : '';
					case 'imgl':
					case 'imgt':
						if ( empty( $state['images'][ $key ] ) ) {
							return '';
						}
						$src = wp_get_attachment_image_url( $state['images'][ $key ], 'imgt' === $m[1] ? 'thumbnail' : 'large' );
						return $src ? (string) $src : (string) wp_get_attachment_url( $state['images'][ $key ] );
					case 'id':
						return ! empty( $state['images'][ $key ] ) ? (string) (int) $state['images'][ $key ] : '0';
					case 'url':
						return ! empty( $state['pages'][ $key ] ) ? (string) get_permalink( $state['pages'][ $key ] ) : home_url( '/' );
					case 'post':
						return ! empty( $state['posts'][ $key ] ) ? (string) get_permalink( $state['posts'][ $key ] ) : home_url( '/' );
					case 'cat':
						return ! empty( $state['terms'][ $key ] ) ? (string) get_category_link( $state['terms'][ $key ] ) : home_url( '/' );
					case 'catid':
						return ! empty( $state['terms'][ $key ] ) ? (string) (int) $state['terms'][ $key ] : '0';
					case 'catids':
						return implode( ',', array_map( 'intval', array_values( (array) ( $state['terms'] ?? array() ) ) ) );
					case 'nav':
						return (string) (int) ( $state['nav'] ?? 0 );
					case 'home':
						return home_url( '/' );
					case 'theme':
						return get_theme_file_uri( 'assets/images/' . sanitize_file_name( $key ) );
					case 'author':
						return ! empty( $state['users'][ $key ] ) ? (string) get_author_posts_url( (int) $state['users'][ $key ] ) : home_url( '/' );
					case 'tag':
						$tag = get_term_by( 'slug', $key, 'post_tag' );
						return $tag ? (string) get_tag_link( $tag ) : home_url( '/' );
				}
				return '';
			},
			(string) $markup
		);
	}

	/**
	 * Activates plugins a pack depends on when they are installed.
	 *
	 * @param array $data Pack data.
	 * @return true|\WP_Error
	 */
	private static function require_plugins( $data ) {
		$required = array_filter( array_map( 'sanitize_key', (array) ( $data['requires'] ?? array() ) ) );
		if ( ! $required ) {
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed = get_plugins();
		foreach ( $required as $slug ) {
			$file = '';
			foreach ( array_keys( $installed ) as $plugin_file ) {
				if ( 0 === strpos( $plugin_file, $slug . '/' ) ) {
					$file = $plugin_file;
					break;
				}
			}
			if ( ! $file ) {
				/* translators: %s: plugin slug. */
				return new \WP_Error( 'doruva_ss_missing_plugin', sprintf( __( 'This starter site needs the “%s” plugin. Install it from Plugins → Add New, then start the import again.', 'doruva-starter-sites' ), $slug ) );
			}
			if ( ! is_plugin_active( $file ) ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return new \WP_Error( 'doruva_ss_cannot_activate', __( 'You are not allowed to activate the plugins this starter site needs.', 'doruva-starter-sites' ) );
				}
				$activated = activate_plugin( $file );
				if ( is_wp_error( $activated ) ) {
					return $activated;
				}
			}
		}
		return true;
	}

	/**
	 * Creates the demo authors (role "author", random password, no e-mail sent).
	 *
	 * @param array $data  Pack data.
	 * @param array $state Import state.
	 * @return array Login => user ID.
	 */
	private static function authors( $data, $state ) {
		$users = (array) ( $state['users'] ?? array() );
		$slug  = sanitize_key( $data['slug'] );
		foreach ( (array) ( $data['authors'] ?? array() ) as $author ) {
			$login = sanitize_user( $author['login'] ?? '', true );
			if ( '' === $login ) {
				continue;
			}
			$key  = $login;
			$user = get_user_by( 'login', $login );
			// Never write demo content or profile data into a real account that happens to share the demo login.
			if ( $user && ! get_user_meta( $user->ID, State::META, true ) ) {
				$login = sanitize_user( $login . '-' . $slug . '-demo', true );
				$user  = get_user_by( 'login', $login );
			}
			if ( $user && get_user_meta( $user->ID, State::META, true ) ) {
				$id = (int) $user->ID;
			} elseif ( $user ) {
				continue;
			} else {
				$id = wp_insert_user(
					array(
						'user_login'   => $login,
						'user_pass'    => wp_generate_password( 32, true, true ),
						'user_email'   => $login . '@' . $slug . '.example',
						'first_name'   => sanitize_text_field( $author['first'] ?? '' ),
						'last_name'    => sanitize_text_field( $author['last'] ?? '' ),
						'display_name' => sanitize_text_field( $author['display'] ?? $login ),
						'nickname'     => sanitize_text_field( $author['display'] ?? $login ),
						'description'  => sanitize_textarea_field( $author['bio'] ?? '' ),
						'role'         => 'author',
					)
				);
				if ( is_wp_error( $id ) ) {
					continue;
				}
				update_user_meta( $id, State::META, $slug );
			}
			if ( ! empty( $author['image'] ) && ! empty( $state['images'][ $author['image'] ] ) ) {
				update_user_meta( $id, 'doruva_blocks_avatar_id', (int) $state['images'][ $author['image'] ] );
			}
			if ( ! empty( $author['linkedin'] ) ) {
				update_user_meta( $id, 'doruva_seo_linkedin', esc_url_raw( $author['linkedin'] ) );
			}
			if ( ! empty( $author['instagram'] ) ) {
				update_user_meta( $id, 'doruva_seo_instagram', esc_url_raw( $author['instagram'] ) );
			}
			$users[ $key ] = (int) $id;
		}
		return $users;
	}

	/**
	 * Adapts markup to the plugins that are active: without Doruva SEO its FAQ
	 * block becomes core Details blocks and its breadcrumbs are dropped.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	public static function adapt( $markup ) {
		$seo_blocks = class_exists( '\Doruva\SEO\Modules' ) && \Doruva\SEO\Modules::is_active( 'schema' );
		/**
		 * Filters whether Doruva SEO blocks (FAQ, breadcrumbs) can be imported as they are.
		 *
		 * @param bool $seo_blocks True when Doruva SEO and its schema module are active.
		 */
		if ( apply_filters( 'doruva_ss_use_seo_blocks', $seo_blocks ) ) {
			return $markup;
		}
		$markup = preg_replace( '#<!-- wp:doruva-seo/breadcrumbs(?: \{.*?\})? /-->#s', '', (string) $markup );
		return preg_replace_callback(
			'#<!-- wp:doruva-seo/faq (\{.*?\}) /-->#s',
			static function ( $m ) {
				$attrs = json_decode( $m[1], true );
				$out   = '';
				foreach ( (array) ( $attrs['questions'] ?? array() ) as $q ) {
					if ( empty( $q['question'] ) ) {
						continue;
					}
					$out .= '<!-- wp:details --><details class="wp-block-details"><summary>' . wp_kses( $q['question'], array( 'em' => array(), 'strong' => array() ) ) . '</summary><!-- wp:paragraph --><p>' . wp_kses_post( $q['answer'] ?? '' ) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->' . "\n";
				}
				return $out;
			},
			(string) $markup
		);
	}

	/**
	 * Configures Doruva SEO (when active): organisation entity, logo, address,
	 * opening hours, about/contact pages and page-level schema templates.
	 *
	 * @param array $data Pack data.
	 * @return array
	 */
	private static function seo( $data ) {
		$seo = $data['seo'] ?? array();
		if ( ! $seo || ! class_exists( '\Doruva\SEO\Options' ) ) {
			return array( 'message' => __( 'Doruva SEO is not active; search engine data skipped.', 'doruva-starter-sites' ) );
		}
		$state = State::get();
		State::backup_option( 'doruva_seo_titles' );

		$titles = (array) ( $seo['titles'] ?? array() );
		if ( ! empty( $seo['logo'] ) && ! empty( $state['images'][ $seo['logo'] ] ) ) {
			$titles['kg_logo_id'] = (int) $state['images'][ $seo['logo'] ];
			$titles['kg_logo']    = (string) wp_get_attachment_url( $titles['kg_logo_id'] );
		}
		if ( ! empty( $seo['og_image'] ) && ! empty( $state['images'][ $seo['og_image'] ] ) ) {
			$titles['og_default_image_id'] = (int) $state['images'][ $seo['og_image'] ];
			$titles['og_default_image']    = (string) wp_get_attachment_image_url( $titles['og_default_image_id'], 'large' );
		}
		// A personal site: the photo of the person the site represents (Person entity).
		if ( ! empty( $seo['person_image'] ) && ! empty( $state['images'][ $seo['person_image'] ] ) ) {
			$titles['kg_person_image'] = (string) wp_get_attachment_image_url( (int) $state['images'][ $seo['person_image'] ], 'large' );
		}
		foreach ( array( 'about' => 'kg_about_page', 'contact' => 'kg_contact_page' ) as $key => $option ) {
			if ( ! empty( $seo[ $key ] ) && ! empty( $state['pages'][ $seo[ $key ] ] ) ) {
				$titles[ $option ] = (int) $state['pages'][ $seo[ $key ] ];
			}
		}
		$titles['kg_name'] = sanitize_text_field( $titles['kg_name'] ?? get_bloginfo( 'name' ) );
		\Doruva\SEO\Options::update( 'titles', map_deep( $titles, array( __CLASS__, 'clean_scalar' ) ) );

		$count = 0;
		if ( class_exists( '\Doruva\SEO\Schema\Templates' ) ) {
			foreach ( (array) ( $seo['schema'] ?? array() ) as $tpl ) {
				$conditions = $tpl['conditions'] ?? array();
				$target     = 0;
				if ( ! empty( $tpl['page'] ) ) {
					$target = (int) ( $state['pages'][ $tpl['page'] ] ?? 0 );
				} elseif ( ! empty( $tpl['post'] ) ) {
					$target = (int) ( $state['posts'][ $tpl['post'] ] ?? 0 );
				}
				if ( ! empty( $tpl['page'] ) || ! empty( $tpl['post'] ) ) {
					if ( ! $target ) {
						continue;
					}
					$conditions = array(
						'include' => array(
							array(
								'rule' => 'post',
								'ids'  => array( $target ),
							),
						),
					);
				}
				// A built-in Doruva SEO type (e.g. MedicalWebPage) takes field data; anything else is raw JSON-LD.
				$type    = sanitize_text_field( $tpl['type'] ?? 'Custom' );
				$payload = array(
					'title'      => sanitize_text_field( $tpl['title'] ?? $type ),
					'type'       => $type,
					'conditions' => $conditions,
				);
				if ( 'Custom' === $type ) {
					$payload['json'] = self::tokens( wp_json_encode( $tpl['json'] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $state );
				} else {
					$fields          = json_decode( self::tokens( wp_json_encode( $tpl['data'] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $state ), true );
					$payload['data'] = is_array( $fields ) ? $fields : array();
				}
				$id = \Doruva\SEO\Schema\Templates::save( $payload );
				if ( ! is_wp_error( $id ) ) {
					update_post_meta( $id, State::META, sanitize_key( $data['slug'] ) );
					++$count;
				}
			}
		}

		/* translators: %d: number of schema templates. */
		return array( 'message' => sprintf( __( 'Organisation details and %d schema templates configured in Doruva SEO.', 'doruva-starter-sites' ), $count ) );
	}

	/**
	 * Sanitizes scalar option values.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function clean_scalar( $value ) {
		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * Builds one navigation-link block.
	 *
	 * @param array $item  Menu item: page|url, label, optional children (a submenu).
	 * @param array $state Import state.
	 * @return string
	 */
	private static function nav_link( $item, $state ) {
		$attrs = array( 'label' => $item['label'] ?? '' );
		if ( ! empty( $item['page'] ) && ! empty( $state['pages'][ $item['page'] ] ) ) {
			$id = $state['pages'][ $item['page'] ];
			if ( '' === $attrs['label'] ) {
				$attrs['label'] = get_the_title( $id );
			}
			$attrs['type'] = 'page';
			$attrs['id']   = $id;
			$attrs['url']  = get_permalink( $id );
			$attrs['kind'] = 'post-type';
		} elseif ( ! empty( $item['cat'] ) && ! empty( $state['terms'][ $item['cat'] ] ) ) {
			$attrs['type'] = 'category';
			$attrs['id']   = $state['terms'][ $item['cat'] ];
			$attrs['url']  = get_category_link( $state['terms'][ $item['cat'] ] );
			$attrs['kind'] = 'taxonomy';
		} else {
			$attrs['url'] = self::tokens( $item['url'] ?? '{{home}}', $state );
		}
		if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
			$inner = '';
			foreach ( $item['children'] as $child ) {
				$inner .= self::nav_link( (array) $child, $state );
			}
			return '<!-- wp:navigation-submenu ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' -->' . $inner . '<!-- /wp:navigation-submenu -->';
		}
		return '<!-- wp:navigation-link ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
	}

	/**
	 * Creates or updates a user template / template part for the active theme.
	 *
	 * @param string $type    wp_template or wp_template_part.
	 * @param string $name    Slug, e.g. header.
	 * @param string $content Block markup.
	 * @param string $slug    Demo slug.
	 */
	private static function save_template( $type, $name, $content, $slug ) {
		$theme    = get_stylesheet();
		$existing = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'draft' ),
				'name'           => $name,
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $theme,
					),
				),
			)
		);
		if ( $existing ) {
			$post  = $existing[0];
			$state = State::get();
			if ( ! get_post_meta( $post->ID, State::META, true ) && ! isset( $state['restore_posts'][ $post->ID ] ) ) {
				$state['restore_posts'][ $post->ID ] = $post->post_content;
				State::set( $state );
			}
			wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( $content ),
				)
			);
			return;
		}

		$id = wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_name'    => $name,
				'post_title'   => ucwords( str_replace( '-', ' ', $name ) ),
				'post_content' => wp_slash( $content ),
				'meta_input'   => array( State::META => $slug ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return;
		}
		wp_set_object_terms( $id, $theme, 'wp_theme' );
		if ( 'wp_template_part' === $type ) {
			$area = 0 === strpos( $name, 'footer' ) ? 'footer' : ( 0 === strpos( $name, 'header' ) ? 'header' : 'uncategorized' );
			wp_set_object_terms( $id, $area, 'wp_template_part_area' );
		}
	}
}
