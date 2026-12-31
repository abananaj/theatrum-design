<?php
/**
 * Breakpoint audit — config-driven capture manifest.
 *
 * Everything that used to be a const array now comes from ../config.json, so a renamed
 * taxonomy term changes one JSON line instead of silently misfiling a whole category.
 * Loaded by cli.php; ct_audit_build() returns entries plus drift warnings.
 */

// Guards direct web access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ct_audit_get( $arr, $key, $default = null ) {
	return isset( $arr[ $key ] ) ? $arr[ $key ] : $default;
}

/** Read and decode config.json. */
function ct_audit_config( $path = null ) {
	$path = $path ? $path : untrailingslashit( THEATRUM_AUDIT_DIR ) . '/config.json';
	if ( ! file_exists( $path ) ) {
		return new WP_Error( 'ct_audit_no_config', "config.json not found at $path" );
	}
	$config = json_decode( file_get_contents( $path ), true );
	if ( ! is_array( $config ) ) {
		return new WP_Error( 'ct_audit_bad_config', 'config.json is not valid JSON: ' . json_last_error_msg() );
	}
	return $config;
}

function ct_audit_slugify( $title ) {
	$slug = sanitize_title( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );
	return $slug ? $slug : 'untitled';
}

/** Strip wp:query regions, innermost first, so we can see what needs singular context. */
function ct_audit_strip_queries( $content ) {
	$prev = null;
	while ( $prev !== $content ) {
		$prev    = $content;
		$content = preg_replace( '/<!--\s*wp:query\b(?:(?!<!--\s*wp:query\b).)*?<!--\s*\/wp:query\s*-->/s', '', $content );
	}
	return $content;
}

/** Pick the host post a pattern should render on. Context-free patterns always use the plain page. */
function ct_audit_pattern_host( $title, $content ) {
	// Blocks inside a wp:query supply their own loop context, so only look outside one.
	$bare_content = ct_audit_strip_queries( $content );
	if ( ! preg_match( '/<!--\s*wp:(post-|theatrum\/meta)/', $bare_content ) ) {
		return 'page';
	}

	$t = strtolower( $title );

	$bracket = array(
		'/\[(teaching\s+)?artist/' => 'artist',
		'/\[class/'                => 'class',
		'/\[event/'                => 'event',
		'/\[(press|post|blog)\]/'  => 'post',
		'/\[supporter/'            => 'supporter',
		'/\[venue/'                => 'venue',
		'/\[production/'           => 'production',
	);
	foreach ( $bracket as $re => $host ) {
		if ( preg_match( $re, $t ) ) {
			return $host;
		}
	}

	$bare = array(
		'/\bartist/'        => 'artist',
		'/\bclass\b/'       => 'class',
		'/\bevent\b/'       => 'event',
		'/\bsupporter\b/'   => 'supporter',
		'/\bvenue\b/'       => 'venue',
		'/\bproduction\b/'  => 'production',
		'/\b(post|blog)\b/' => 'post',
	);
	foreach ( $bare as $re => $host ) {
		if ( preg_match( $re, $t ) ) {
			return $host;
		}
	}

	// Needs context but the title says nothing useful — production is the most common case.
	return 'production';
}

/** Resolve a host key to a front-end URL. '@front' is the static front page, so nothing needs provisioning. */
function ct_audit_host_url( $key, $config, $host_page = 0 ) {
	if ( empty( $config['hosts'][ $key ] ) ) {
		return new WP_Error( 'ct_audit_host', "unknown host '$key'" );
	}
	$host = $config['hosts'][ $key ];

	if ( isset( $host['term'] ) ) {
		return get_term_link( (int) $host['term'], $host['taxonomy'] );
	}

	$id = $host['post'];
	if ( '@front' === $id ) {
		$id = $host_page ? $host_page : (int) get_option( 'page_on_front' );
		if ( ! $id ) {
			return new WP_Error( 'ct_audit_host', "host '$key' is @front but no static front page is set; pass --host-page=<id>" );
		}
	}
	$post = get_post( (int) $id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return new WP_Error( 'ct_audit_host', "host '$key' post $id is missing or not published" );
	}
	return get_permalink( $post );
}

/** Human label for a host key, for doctor and drift output. */
function ct_audit_host_label( $key, $config, $host_page = 0 ) {
	$host = ct_audit_get( $config['hosts'], $key, array() );
	if ( isset( $host['term'] ) ) {
		$term = get_term( (int) $host['term'], $host['taxonomy'] );
		return ( is_wp_error( $term ) || ! $term )
			? "term {$host['term']} in {$host['taxonomy']} (MISSING)"
			: "term {$host['term']} ({$term->name}) in {$host['taxonomy']}";
	}
	$front = '@front' === $host['post'];
	$id    = $front ? ( $host_page ? $host_page : (int) get_option( 'page_on_front' ) ) : (int) $host['post'];
	$p     = get_post( $id );
	$via   = $front ? ' via @front' : '';
	if ( ! $p ) {
		return "post $id (MISSING)$via";
	}
	$state = 'publish' === $p->post_status ? '' : " [{$p->post_status}]";
	return "post $id ({$p->post_title})$state$via";
}

/** True when a term should organize items into a folder, per the preset's rules. */
function ct_audit_term_organizes( $term, $preset ) {
	if ( in_array( $term->slug, (array) ct_audit_get( $preset, 'ignoreTerms', array() ), true ) ) {
		return false;
	}

	// Explicit allowlist of organizing slugs, for taxonomies with no naming convention to key on.
	$allowlist = (array) ct_audit_get( $preset, 'organizeTermSlugs', array() );
	if ( $allowlist ) {
		return in_array( $term->slug, $allowlist, true );
	}

	$prefix = ct_audit_get( $preset, 'organizeTermNamePrefix', '' );
	$suffix = ct_audit_get( $preset, 'organizeTermNameSuffix', '' );
	if ( '' !== $prefix && 0 !== strpos( $term->name, $prefix ) ) {
		return false;
	}
	if ( '' !== $suffix && substr( $term->name, -strlen( $suffix ) ) !== $suffix ) {
		return false;
	}
	return true;
}

/**
 * Build manifest entries for the requested types.
 *
 * @param array $config Decoded config.json.
 * @param array $types  Preset names or registered post types.
 * @param array $opts   only[], taxonomy, host_page, limit.
 * @return array { entries, warnings, errors }
 */
function ct_audit_build( $config, $types, $opts = array() ) {
	$entries  = array();
	$warnings = array();
	$errors   = array();
	$notices  = array();

	foreach ( $types as $type ) {
		$preset = ct_audit_get( $config['presets'], $type, null );

		// A post type with no preset: organize by whatever taxonomy the caller named.
		if ( ! $preset ) {
			if ( ! post_type_exists( $type ) ) {
				$errors[] = "unknown type '$type' — not a preset in config.json and not a registered post type";
				continue;
			}
			$preset = array(
				'postType'    => $type,
				'taxonomy'    => (string) ct_audit_get( $opts, 'taxonomy', '' ),
				'dir'         => $type,
				'editUrl'     => 'post.php?post={id}&action=edit',
				'fallbackDir' => 'untagged',
				'folders'     => array(),
			);
			if ( ! $preset['taxonomy'] ) {
				$warnings[] = "type '$type' has no preset and no --taxonomy; everything files under $type/untagged/";
			}
		}

		$result = isset( $preset['entries'] )
			? ct_audit_build_fixed( $type, $preset, $config, $opts )
			: ct_audit_build_queried( $type, $preset, $config, $opts );

		$entries  = array_merge( $entries, $result['entries'] );
		$warnings = array_merge( $warnings, $result['warnings'] );
		$errors   = array_merge( $errors, $result['errors'] );
		$notices  = array_merge( $notices, ct_audit_get( $result, 'notices', array() ) );
	}

	$only = (array) ct_audit_get( $opts, 'only', array() );
	if ( $only ) {
		$entries = array_values(
			array_filter(
				$entries,
				function ( $e ) use ( $only ) {
					return in_array( (string) $e['id'], $only, true );
				}
			)
		);
	}

	return compact( 'entries', 'warnings', 'errors', 'notices' );
}

/** Templates and anything else defined as a fixed list rather than a query. */
function ct_audit_build_fixed( $type, $preset, $config, $opts ) {
	$entries   = array();
	$warnings  = array();
	$errors    = array();
	$notices   = array();
	$host_page = (int) ct_audit_get( $opts, 'host_page', 0 );

	foreach ( $preset['entries'] as $spec ) {
		$name = $spec['name'];

		if ( isset( $spec['url'] ) ) {
			$url = str_replace( '@home', untrailingslashit( home_url() ), $spec['url'] );
		} else {
			$url = ct_audit_host_url( $spec['host'], $config, $host_page );
			if ( is_wp_error( $url ) ) {
				$errors[] = "$type '$name': " . $url->get_error_message();
				continue;
			}
		}

		$file = ct_audit_get( $spec, 'file', $name );

		$entries[] = array(
			'kind'    => $type,
			'id'      => $name,
			'title'   => $name,
			'slug'    => $name,
			'url'     => $url,
			'editUrl' => admin_url( str_replace( array( '{file}', '{id}' ), array( $file, $name ), $preset['editUrl'] ) ),
			'dirs'    => array( $preset['dir'] ),
		);
	}

	return compact( 'entries', 'warnings', 'errors', 'notices' );
}

/** Post types organized by a taxonomy — the pattern and page cases, and any CPT. */
function ct_audit_build_queried( $type, $preset, $config, $opts ) {
	$entries   = array();
	$warnings  = array();
	$errors    = array();
	$host_page = (int) ct_audit_get( $opts, 'host_page', 0 );
	$taxonomy  = (string) ct_audit_get( $preset, 'taxonomy', '' );
	$folders   = (array) ct_audit_get( $preset, 'folders', array() );
	$exclude_t = (array) ct_audit_get( $preset, 'excludeTerms', array() );
	$exclude_i = (array) ct_audit_get( $preset, 'excludeIds', array() );
	$base_dir  = $preset['dir'];

	$posts = get_posts(
		array(
			'post_type'   => $preset['postType'],
			'post_status' => 'publish',
			'numberposts' => (int) ct_audit_get( $opts, 'limit', -1 ),
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);

	$seen_slugs  = array();

	foreach ( $posts as $p ) {
		if ( in_array( $p->ID, $exclude_i, true ) ) {
			continue;
		}

		$terms = $taxonomy ? wp_get_object_terms( $p->ID, $taxonomy ) : array();
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		$slugs    = wp_list_pluck( $terms, 'slug' );
		$excluded = (bool) array_intersect( $slugs, $exclude_t );

		$dirs = array();
		if ( $excluded ) {
			$dirs[] = "$base_dir/archived";
		} else {
			foreach ( $terms as $term ) {
				$seen_slugs[ $term->slug ] = true;
				if ( ! ct_audit_term_organizes( $term, $preset ) ) {
					continue;
				}
				// Folder name is the term slug; 'folders' only renames the odd one.
				$dirs[] = "$base_dir/" . ct_audit_get( $folders, $term->slug, $term->slug );
			}
		}
		if ( ! $dirs ) {
			$dirs[] = "$base_dir/" . ct_audit_get( $preset, 'fallbackDir', 'untagged' );
		}

		$entry = array(
			'kind'    => $excluded ? 'archived' : $type,
			'id'      => $p->ID,
			'title'   => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
			'slug'    => ct_audit_slugify( $p->post_title ),
			'url'     => '',
			'editUrl' => admin_url( str_replace( '{id}', $p->ID, $preset['editUrl'] ) ),
			'terms'   => array_values( $slugs ),
			'dirs'    => array_values( array_unique( $dirs ) ),
		);

		// Patterns have no public URL — render them on a host post through the preview shim.
		if ( ct_audit_get( $preset, 'resolveHost', false ) ) {
			$overrides = (array) ct_audit_get( $config, 'hostOverrides', array() );
			$host      = ct_audit_get( $overrides, (string) $p->ID, null );
			if ( ! $host ) {
				$host = ct_audit_pattern_host( $p->post_title, $p->post_content );
			}

			$host_url = ct_audit_host_url( $host, $config, $host_page );
			if ( is_wp_error( $host_url ) ) {
				$errors[] = "{$p->ID} {$entry['title']}: " . $host_url->get_error_message();
				continue;
			}
			$entry['host'] = $host;
			$entry['url']  = add_query_arg( ct_audit_get( $preset, 'previewQueryVar', 'ctpattern' ), $p->ID, $host_url );
		} else {
			$entry['url']    = get_permalink( $p->ID );
			$entry['parent'] = (int) $p->post_parent;
		}

		$entries[] = $entry;
	}

	$notices = array();
	// Real drift: a mapping left in config.json for a term nothing carries any more,
	// which is how a rename (page-headers -> template-headers) surfaces.
	foreach ( $folders as $slug => $dir ) {
		if ( ! isset( $seen_slugs[ $slug ] ) ) {
			$warnings[] = "config.json maps '$slug' -> $base_dir/$dir/ but no published $type carries that term";
		}
	}

	return compact( 'entries', 'warnings', 'errors', 'notices' );
}
