<?php
/**
 * Pattern nesting audit — builds the wp_block reference graph from the live database.
 *
 * Answers "what breaks if I change this pattern?": every page, template and CPT post that
 * references a synced pattern, and every pattern that references another one.
 * Loaded by audit/bootstrap.php; ct_np_build() returns the graph plus flags.
 */

// Guards direct web access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Collect core/block refs in document order, recursing through innerBlocks. */
function ct_np_refs( $content ) {
	$refs = array();
	if ( ! is_string( $content ) || '' === trim( $content ) ) {
		return $refs;
	}
	// parse_blocks, not a regex: pattern overrides put nested JSON in the same comment.
	$walk = function ( $blocks ) use ( &$walk, &$refs ) {
		foreach ( $blocks as $block ) {
			if ( 'core/block' === ct_audit_get( $block, 'blockName', '' ) && ! empty( $block['attrs']['ref'] ) ) {
				$refs[] = (int) $block['attrs']['ref'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$walk( $block['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $content ) );
	return $refs;
}

/** Every wp_block post, any status, keyed by ID — trashed included so refs can be labelled. */
function ct_np_patterns() {
	$patterns = array();
	$posts    = get_posts(
		array(
			'post_type'   => 'wp_block',
			// Explicit list, not 'any': 'any' silently excludes trash, and a ref to a trashed
			// pattern must read as trashed rather than as a missing post.
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash' ),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	foreach ( $posts as $p ) {
		$patterns[ $p->ID ] = array(
			'id'       => $p->ID,
			'title'    => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
			'slug'     => $p->post_name,
			'status'   => $p->post_status,
			'children' => ct_np_refs( $p->post_content ),
		);
	}
	return $patterns;
}

/**
 * Templates as WordPress resolves them: a wp_template row shadows the theme file.
 * Returns one entry per template, naming which source actually won.
 */
function ct_np_templates( $config ) {
	$entries   = array();
	$shadowed  = array();
	$theme     = get_stylesheet();
	$theme_dir = get_stylesheet_directory();
	$dirs      = (array) ct_audit_get( ct_audit_get( $config, 'nesting', array() ), 'themeDirs', array( 'templates', 'parts' ) );

	// Index DB overrides by "<post_type>:<post_name>", scoped to the active theme.
	$db = array();
	foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
		$posts = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'any',
				'numberposts' => -1,
				'tax_query'   => array(
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $theme,
					),
				),
			)
		);
		foreach ( $posts as $p ) {
			$db[ "$type:{$p->post_name}" ] = $p;
		}
	}

	$used = array();
	foreach ( $dirs as $dir ) {
		$type = 'parts' === $dir ? 'wp_template_part' : 'wp_template';
		foreach ( (array) glob( "$theme_dir/$dir/*.html" ) as $file ) {
			$name = basename( $file, '.html' );
			$key  = "$type:$name";
			$row  = ct_audit_get( $db, $key, null );

			if ( $row ) {
				$used[ $key ] = true;
				$shadowed[]   = array(
					'file' => "$dir/$name.html",
					'id'   => $row->ID,
					'type' => $type,
				);
			}

			$entries[] = array(
				'key'    => "$dir/$name",
				'kind'   => 'parts' === $dir ? 'part' : 'template',
				'name'   => $name,
				'file'   => "$dir/$name.html",
				'source' => $row ? "DB override ($type {$row->ID})" : "$dir/$name.html",
				'fromDb' => (bool) $row,
				'id'     => $row ? $row->ID : null,
				'refs'   => ct_np_refs( $row ? $row->post_content : (string) file_get_contents( $file ) ),
			);
		}
	}

	// A DB row with no matching theme file is a template of its own, not an override.
	foreach ( $db as $key => $row ) {
		if ( isset( $used[ $key ] ) ) {
			continue;
		}
		$entries[] = array(
			'key'    => $key,
			'kind'   => 'wp_template_part' === $row->post_type ? 'part' : 'template',
			'name'   => $row->post_name,
			'file'   => null,
			'source' => "DB only ({$row->post_type} {$row->ID})",
			'fromDb' => true,
			'id'     => $row->ID,
			'refs'   => ct_np_refs( $row->post_content ),
		);
	}

	usort(
		$entries,
		function ( $a, $b ) {
			return strcmp( $a['key'], $b['key'] );
		}
	);

	return array(
		'entries'  => $entries,
		'shadowed' => $shadowed,
	);
}

/** Consumers of one post type — pages and the CPTs that embed patterns directly. */
function ct_np_posts( $post_type, $statuses ) {
	$entries = array();
	$posts   = get_posts(
		array(
			'post_type'   => $post_type,
			'post_status' => $statuses,
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	foreach ( $posts as $p ) {
		$entries[] = array(
			'id'     => $p->ID,
			'title'  => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
			'slug'   => $p->post_name,
			'status' => $p->post_status,
			'refs'   => ct_np_refs( $p->post_content ),
		);
	}
	return $entries;
}

/**
 * Post types holding a pattern reference that nothing scanned covers.
 * Cheap SQL, and the only thing standing between a new CPT and a silently incomplete report.
 */
function ct_np_unscanned_types( $scanned, $statuses ) {
	global $wpdb;
	$skip = array_merge( $scanned, array( 'wp_block', 'wp_template', 'wp_template_part', 'revision' ) );
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_type, COUNT(*) n FROM {$wpdb->posts}
			 WHERE post_status IN (" . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ")
			   AND LOCATE('wp:block', post_content) > 0
			 GROUP BY post_type",
			$statuses
		)
	);
	$found = array();
	foreach ( (array) $rows as $row ) {
		if ( ! in_array( $row->post_type, $skip, true ) ) {
			$found[ $row->post_type ] = (int) $row->n;
		}
	}
	return $found;
}

/**
 * Expand a ref list into a tree, following pattern->pattern edges.
 * $stack carries this branch's ancestors so a cycle terminates instead of recursing.
 */
function ct_np_tree( $refs, $patterns, $max_depth, $stack = array(), &$cycles = array() ) {
	$nodes = array();
	foreach ( $refs as $ref ) {
		$known = ct_audit_get( $patterns, $ref, null );
		$node  = array(
			'id'       => $ref,
			'title'    => $known ? $known['title'] : null,
			'slug'     => $known ? $known['slug'] : null,
			'status'   => $known ? $known['status'] : 'missing',
			'cycle'    => false,
			'children' => array(),
		);

		if ( in_array( $ref, $stack, true ) ) {
			$node['cycle'] = true;
			$cycles[]      = array_merge( $stack, array( $ref ) );
			$nodes[]       = $node;
			continue;
		}

		if ( $known && $known['children'] && count( $stack ) < $max_depth ) {
			$node['children'] = ct_np_tree( $known['children'], $patterns, $max_depth, array_merge( $stack, array( $ref ) ), $cycles );
		}

		$nodes[] = $node;
	}
	return $nodes;
}

/** Flatten a tree back to the ids it touches, for use counting. */
function ct_np_flatten( $nodes, &$ids ) {
	foreach ( $nodes as $node ) {
		$ids[] = $node['id'];
		if ( $node['children'] ) {
			ct_np_flatten( $node['children'], $ids );
		}
	}
}

/**
 * Build the whole nesting graph.
 *
 * @param array $config Decoded config.json.
 * @param array $opts   post_types[] to restrict the consumer scan.
 * @return array { sections, patterns, edges, flags, counts, used_by, unreferenced }
 */
function ct_np_build( $config, $opts = array() ) {
	$nesting   = (array) ct_audit_get( $config, 'nesting', array() );
	$statuses  = (array) ct_audit_get( $nesting, 'postStatuses', array( 'publish', 'private' ) );
	$max_depth = (int) ct_audit_get( $nesting, 'maxDepth', 12 );
	$asked     = (array) ct_audit_get( $opts, 'post_types', array() );
	$types     = $asked ? $asked : (array) ct_audit_get( $nesting, 'postTypes', array( 'page' ) );

	$patterns = ct_np_patterns();
	$cycles   = array();
	$sections = array();
	$counts   = array();
	$flags    = array(
		'trashed'   => array(),
		'missing'   => array(),
		'shadowed'  => array(),
		'cycles'    => array(),
		'abandoned' => array(),
		'unscanned' => array(),
		'errors'    => array(),
	);

	// Templates first: they apply site-wide, so they are the widest blast radius.
	if ( ! $asked || in_array( 'template', $asked, true ) ) {
		$tpl  = ct_np_templates( $config );
		$rows = array();
		foreach ( $tpl['entries'] as $e ) {
			$rows[] = array(
				'label'  => $e['key'],
				'meta'   => $e['source'],
				'id'     => $e['id'],
				'slug'   => $e['name'],
				'kind'   => $e['kind'],
				'status' => 'publish',
				'tree'   => ct_np_tree( $e['refs'], $patterns, $max_depth, array(), $cycles ),
			);
		}
		$sections[]               = array(
			'key'     => 'template',
			'label'   => 'Templates',
			'rows'    => $rows,
			'scanned' => count( $rows ),
			'listAll' => true,
		);
		$counts['template']       = count( $rows );
		$counts['templateFromDb'] = count(
			array_filter(
				$tpl['entries'],
				function ( $e ) {
					return $e['fromDb'];
				}
			)
		);
		$flags['shadowed']        = $tpl['shadowed'];
	}

	foreach ( $types as $type ) {
		if ( 'template' === $type ) {
			continue;
		}
		if ( ! post_type_exists( $type ) ) {
			$flags['errors'][] = "post type '$type' is not registered";
			continue;
		}
		$obj     = get_post_type_object( $type );
		$posts   = ct_np_posts( $type, $statuses );
		// Pages are listed in full because the checkboxes are a review pass over all of them;
		// 1200 blog posts that use no pattern are noise, so those types list only the users.
		$list_all = in_array( $type, (array) ct_audit_get( $nesting, 'listAll', array( 'page' ) ), true );
		$rows     = array();
		foreach ( $posts as $p ) {
			if ( ! $list_all && ! $p['refs'] ) {
				continue;
			}
			$rows[] = array(
				'label'  => $p['title'],
				'meta'   => '',
				'id'     => $p['id'],
				'slug'   => $p['slug'],
				'status' => $p['status'],
				'tree'   => ct_np_tree( $p['refs'], $patterns, $max_depth, array(), $cycles ),
			);
		}
		$sections[]      = array(
			'key'     => $type,
			'label'   => $obj->labels->name,
			'rows'    => $rows,
			'scanned' => count( $posts ),
			'listAll' => $list_all,
		);
		$counts[ $type ] = count( $rows );
	}

	// Pattern -> pattern edges, the parent/child table.
	$edges = array();
	foreach ( $patterns as $p ) {
		if ( 'publish' !== $p['status'] ) {
			continue;
		}
		foreach ( $p['children'] as $child ) {
			$edges[] = array(
				'parent' => $p['id'],
				'child'  => $child,
			);
		}
	}

	// Where each pattern is reached from, which drives use counts and the flags below.
	$used_by = array();
	foreach ( $sections as $section ) {
		foreach ( $section['rows'] as $row ) {
			$ids = array();
			ct_np_flatten( $row['tree'], $ids );
			foreach ( array_unique( $ids ) as $id ) {
				$used_by[ $id ][] = $section['key'] . ':' . $row['label'];
			}
		}
	}
	foreach ( $edges as $edge ) {
		$used_by[ $edge['child'] ][] = 'pattern:' . $edge['parent'];
	}

	foreach ( $used_by as $id => $sources ) {
		$known   = ct_audit_get( $patterns, $id, null );
		$sources = array_values( array_unique( $sources ) );
		if ( ! $known ) {
			$flags['missing'][] = array(
				'ref'     => $id,
				'sources' => $sources,
			);
		} elseif ( 'publish' !== $known['status'] ) {
			$flags['trashed'][] = array(
				'ref'     => $id,
				'title'   => $known['title'],
				'status'  => $known['status'],
				'sources' => $sources,
			);
		}
	}

	$words = (array) ct_audit_get( $nesting, 'abandonedTitleWords', array() );
	foreach ( $patterns as $p ) {
		foreach ( $words as $word ) {
			if ( false !== stripos( $p['title'], $word ) ) {
				$flags['abandoned'][] = $p;
				break;
			}
		}
	}
	$flags['cycles']    = $cycles;
	$flags['unscanned'] = ct_np_unscanned_types( wp_list_pluck( $sections, 'key' ), $statuses );

	$counts['patterns']        = count(
		array_filter(
			$patterns,
			function ( $p ) {
				return 'publish' === $p['status'];
			}
		)
	);
	$counts['patternsTrashed'] = count( $patterns ) - $counts['patterns'];
	$counts['parents']         = count( array_unique( wp_list_pluck( $edges, 'parent' ) ) );
	$counts['children']        = count( array_unique( wp_list_pluck( $edges, 'child' ) ) );

	// The actionable inverse the old hand-built doc never had.
	$unreferenced = array();
	foreach ( $patterns as $p ) {
		if ( 'publish' === $p['status'] && empty( $used_by[ $p['id'] ] ) ) {
			$unreferenced[] = $p;
		}
	}

	return compact( 'sections', 'patterns', 'edges', 'flags', 'counts', 'used_by', 'unreferenced' );
}
