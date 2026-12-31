<?php
/**
 * Pattern nesting audit — `wp patterns` command family. Local dev tooling.
 *
 * Loaded by audit/bootstrap.php; no wp-cli config needed.
 * See README.md for the full reference.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class CT_Patterns_Command {

	private function config() {
		$config = ct_audit_config();
		if ( is_wp_error( $config ) ) {
			WP_CLI::error( $config->get_error_message() );
		}
		return $config;
	}

	/** Today as a short folder name — 'sept5'. Site timezone: gmdate() is already tomorrow after 5pm. */
	private function today( $config ) {
		$months = (array) ct_audit_get( $config, 'runMonths', array() );
		$month  = ct_audit_get( $months, (int) current_time( 'n' ) - 1, strtolower( current_time( 'M' ) ) );
		return $month . (int) current_time( 'j' );
	}

	/** Where the report goes: --out wins, otherwise <nesting.dir>/<run>/<nesting.file>. */
	private function out_path( $assoc, $config ) {
		$nesting = (array) ct_audit_get( $config, 'nesting', array() );

		$out = (string) ct_audit_get( $assoc, 'out', '' );
		if ( $out ) {
			// A relative path is relative to wp_root, not to wherever wp was invoked.
			$abs = preg_match( '#^([a-zA-Z]:[\\\\/]|/)#', $out ) ? $out : ABSPATH . $out;
			return array( str_replace( '\\', '/', $abs ), '' );
		}

		$run = (string) ct_audit_get( $assoc, 'run', '' );
		if ( ! $run ) {
			$run = $this->today( $config );
			WP_CLI::log( "Run: $run (today; pass --run to choose another)" );
		}
		$dir = ABSPATH . ct_audit_get( $nesting, 'dir', '.audit/patterns' ) . "/$run";
		return array( str_replace( '\\', '/', $dir . '/' . ct_audit_get( $nesting, 'file', 'PATTERN_NESTING.md' ) ), $dir );
	}

	/**
	 * Map every page, template and CPT post to the synced patterns it pulls in.
	 *
	 * Answers "what breaks if I change this pattern?" — direct references, patterns nested
	 * inside those patterns, and the flags worth acting on: trashed refs, database
	 * templates shadowing theme files, and patterns nothing references at all.
	 *
	 * ## OPTIONS
	 *
	 * [--run=<name>]
	 * : Folder under .audit/patterns/. Default: today, e.g. sept5.
	 *
	 * [--out=<path>]
	 * : Write to this exact path instead. Relative paths resolve from wp_root.
	 *
	 * [--post-type=<types>]
	 * : Comma-separated consumers to scan: template, page, production, event, post.
	 * Default: everything in config.json's nesting.postTypes, plus templates.
	 *
	 * [--overwrite]
	 * : Replace a report that already exists.
	 *
	 * [--stdout]
	 * : Print the markdown instead of writing it.
	 *
	 * [--dry-run]
	 * : Print the summary only, write nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp patterns nesting
	 *     wp patterns nesting --post-type=template,page
	 *     wp patterns nesting --out=wp-content/themes/chance-ollie/docs/CONTENT_INVENTORY.md --overwrite
	 *
	 * @when after_wp_load
	 */
	public function nesting( $args, $assoc ) {
		$config = $this->config();
		$stdout = isset( $assoc['stdout'] );
		$dry    = isset( $assoc['dry-run'] );

		$raw   = (string) ct_audit_get( $assoc, 'post-type', '' );
		$types = $raw ? array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) ) : array();

		list( $path, $dir ) = $stdout ? array( '', '' ) : $this->out_path( $assoc, $config );

		$graph = ct_np_build( $config, array( 'post_types' => $types ) );

		if ( ! $stdout ) {
			$this->summary( $graph );
		}

		foreach ( $graph['flags']['errors'] as $e ) {
			WP_CLI::warning( $e );
		}

		$markdown = $this->render( $graph );

		if ( $stdout ) {
			WP_CLI::print_value( $markdown );
			return;
		}
		if ( $dry ) {
			WP_CLI::log( '(dry run — nothing written)' );
			return;
		}
		if ( file_exists( $path ) && ! isset( $assoc['overwrite'] ) ) {
			WP_CLI::error(
				$this->relative( $path ) . " already exists.\n"
				. "         --overwrite    replace it\n"
				. '         --run=<name>   write somewhere else'
			);
		}
		if ( $dir && ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		file_put_contents( $path, $markdown );
		WP_CLI::success( 'Wrote ' . $this->relative( $path ) );
	}

	/** Path as the user would type it, from wp_root. */
	private function relative( $path ) {
		$root = str_replace( '\\', '/', ABSPATH );
		$path = str_replace( '\\', '/', $path );
		return 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : $path;
	}

	/** The terminal report — useful without opening the file. */
	private function summary( $graph ) {
		$counts = $graph['counts'];
		$flags  = $graph['flags'];

		$sources = array();
		foreach ( $graph['sections'] as $section ) {
			$sources[] = $this->source_label( $section, $counts );
		}
		WP_CLI::log( 'Sources: ' . implode( ', ', $sources ) );
		WP_CLI::log(
			sprintf(
				'Patterns: %d published, %d trashed — %d nest another pattern, %d distinct children',
				$counts['patterns'],
				$counts['patternsTrashed'],
				$counts['parents'],
				$counts['children']
			)
		);

		foreach ( $flags['trashed'] as $t ) {
			WP_CLI::warning( sprintf( 'ref %d "%s" is %s — referenced by %s', $t['ref'], $t['title'], $t['status'], implode( ', ', $t['sources'] ) ) );
		}
		foreach ( $flags['missing'] as $m ) {
			WP_CLI::warning( sprintf( 'ref %d does not exist — referenced by %s', $m['ref'], implode( ', ', $m['sources'] ) ) );
		}
		// Shadowed templates are permanent, known state (see report), not a per-run warning.
		foreach ( $flags['cycles'] as $c ) {
			WP_CLI::warning( 'circular reference: ' . implode( ' -> ', $c ) );
		}
		foreach ( $flags['unscanned'] as $type => $n ) {
			WP_CLI::warning( "$n '$type' post(s) reference a pattern but '$type' is not in config.json's nesting.postTypes" );
		}
		if ( $graph['unreferenced'] ) {
			WP_CLI::log( sprintf( '  · %d published patterns are referenced by nothing', count( $graph['unreferenced'] ) ) );
		}
	}

	/** "9 of 366 productions" — says what was skipped, so an absence never reads as an oversight. */
	private function source_label( $section, $counts ) {
		$n     = count( $section['rows'] );
		$label = strtolower( $section['label'] );
		if ( ! ct_audit_get( $section, 'listAll', true ) && $section['scanned'] > $n ) {
			return sprintf( '%d of %d %s use a pattern', $n, $section['scanned'], $label );
		}
		$extra = ( 'template' === $section['key'] && ct_audit_get( $counts, 'templateFromDb', 0 ) )
			? ' (' . $counts['templateFromDb'] . ' from DB)'
			: '';
		return "$n $label$extra";
	}

	/** Escape a value for a markdown table cell — "Section, boxed 50|50" would split the row. */
	private function cell( $text ) {
		return str_replace( '|', '\\|', (string) $text );
	}

	/** One tree node and its descendants, indented two spaces per level. */
	private function lines( $nodes, $depth = 0 ) {
		$out = array();
		foreach ( $nodes as $node ) {
			$label = null === $node['title'] ? "*missing pattern*" : $node['title'];
			$id    = $node['id'];
			$ref   = null === $node['slug'] ? "$id" : "`{$node['slug']}`, $id";
			$note  = '';
			if ( $node['cycle'] ) {
				$note = ' — **circular reference, not expanded**';
			} elseif ( 'missing' === $node['status'] ) {
				$note = ' — **missing**';
			} elseif ( 'publish' !== $node['status'] ) {
				$note = " — **{$node['status']}**";
			}
			$out[] = str_repeat( '  ', $depth + 1 ) . "- $label ($ref)$note";
			if ( $node['children'] ) {
				$out = array_merge( $out, $this->lines( $node['children'], $depth + 1 ) );
			}
		}
		return $out;
	}

	/** Assemble the markdown report. */
	private function render( $graph ) {
		$counts  = $graph['counts'];
		$flags   = $graph['flags'];
		$out     = array();
		$command = 'wp patterns nesting';

		$out[] = '# Pattern Nesting Audit';
		$out[] = '';
		$out[] = sprintf(
			'Generated %s by `%s`. For each page, template and post, the synced patterns (`wp_block` posts) it pulls in directly, with patterns nested inside those patterns indented beneath their parent.',
			current_time( 'Y-m-d H:i' ),
			$command
		);
		$out[] = '';
		$out[] = sprintf( 'Regenerate: `%s --overwrite`', $command );
		$out[] = '';
		$out[] = '**Method**: every source is parsed with WordPress\'s own `parse_blocks()`, collecting `core/block` references at any depth, then each reference is expanded recursively through the patterns it contains. Templates resolve the way WordPress resolves them — a `wp_template` row in the database shadows the theme file of the same name, and the winning source is named below.';
		$out[] = '';

		$out[] = '## Sources scanned';
		$out[] = '';
		$out[] = '| Source | Scanned | Listed below |';
		$out[] = '| --- | --- | --- |';
		foreach ( $graph['sections'] as $section ) {
			$label = $section['label'];
			if ( 'template' === $section['key'] && ct_audit_get( $counts, 'templateFromDb', 0 ) ) {
				$label .= ' (' . $counts['templateFromDb'] . ' from the database)';
			}
			$listed = ct_audit_get( $section, 'listAll', true )
				? 'all'
				: sprintf( '%d that use a pattern', count( $section['rows'] ) );
			$out[]  = sprintf( '| %s | %d | %s |', $label, $section['scanned'], $listed );
		}
		$out[] = sprintf( '| Patterns (`wp_block`) | %d published, %d trashed | all |', $counts['patterns'], $counts['patternsTrashed'] );
		$out[] = '';

		foreach ( $graph['sections'] as $section ) {
			$out[] = '--';
			$out[] = '';
			$out[] = '## ' . $section['label'];
			$out[] = '';
			if ( ! ct_audit_get( $section, 'listAll', true ) ) {
				$out[] = sprintf(
					'%d of %d scanned reference a pattern; the rest use none and are omitted.',
					count( $section['rows'] ),
					$section['scanned']
				);
				$out[] = '';
			}
			if ( ! $section['rows'] ) {
				$out[] = '*Nothing to scan.*';
				$out[] = '';
				continue;
			}
			foreach ( $section['rows'] as $row ) {
				$id     = $row['id'] ? ', ID ' . $row['id'] : '';
				$state  = ( $row['status'] && 'publish' !== $row['status'] ) ? " *({$row['status']})*" : '';
				$out[]  = sprintf( '- [ ]  %s (`%s`%s)%s', $row['label'], $row['slug'], $id, $state );
				if ( $row['meta'] ) {
					$out[] = '      source: ' . $row['meta'];
				}
				$lines = $this->lines( $row['tree'] );
				$out[] = $lines ? implode( "\n", $lines ) : '  - *No synced patterns used directly.*';
				$out[] = '';
			}
		}

		$out[] = '--';
		$out[] = '';
		$out[] = '## Patterns nested inside patterns';
		$out[] = '';
		if ( $graph['edges'] ) {
			$rows = array();
			foreach ( $graph['edges'] as $edge ) {
				$parent = $graph['patterns'][ $edge['parent'] ];
				$child  = ct_audit_get( $graph['patterns'], $edge['child'], null );
				$name   = $child ? $child['title'] : '*missing*';
				if ( $child && 'publish' !== $child['status'] ) {
					$name .= " ⚠ **{$child['status']}**";
				}
				// Keyed by id, not title: two patterns share a title here, and keying by title
				// would drop one of them. Title leads the key only so the table sorts readably.
				$key          = sprintf( '%s|%d|%d', $parent['title'], $parent['id'], $edge['child'] );
				$rows[ $key ] = sprintf( '| %s | %d | %s | %d |', $this->cell( $parent['title'] ), $parent['id'], $this->cell( $name ), $edge['child'] );
			}
			ksort( $rows );
			$out[] = sprintf(
				'%d patterns reference another pattern; %d references in total across %d distinct pairs, reaching %d distinct children. A parent that references the same child twice is listed once. Everything else in the master list is a leaf.',
				$counts['parents'],
				count( $graph['edges'] ),
				count( $rows ),
				$counts['children']
			);
			$out[] = '';
			$out[] = '| Parent | ID | Nested pattern | ID |';
			$out[] = '| --- | --- | --- | --- |';
			$out   = array_merge( $out, array_values( $rows ) );
		} else {
			$out[] = '*No pattern references another pattern.*';
		}
		$out[] = '';

		$out[] = '--';
		$out[] = '';
		$out[] = '## Pattern master list';
		$out[] = '';
		$out[] = sprintf( '%d patterns exist in `wp_block`. "Used by" counts the distinct pages, templates, posts and parent patterns that reach each one.', count( $graph['patterns'] ) );
		$out[] = '';
		$out[] = '| ID | Title | Slug | Status | Used by |';
		$out[] = '| --- | --- | --- | --- | --- |';
		foreach ( $graph['patterns'] as $p ) {
			$out[] = sprintf(
				'| %d | %s | %s | %s | %d |',
				$p['id'],
				$this->cell( $p['title'] ),
				$p['slug'],
				$p['status'],
				count( (array) ct_audit_get( $graph['used_by'], $p['id'], array() ) )
			);
		}
		$out[] = '';

		$out[] = '--';
		$out[] = '';
		$out[] = '## Unreferenced patterns';
		$out[] = '';
		if ( $graph['unreferenced'] ) {
			// Names the sources actually scanned: a --post-type run must not imply a full sweep.
			$scanned = array_map( 'strtolower', wp_list_pluck( $graph['sections'], 'label' ) );
			$out[]   = sprintf(
				'%d published patterns are referenced by nothing scanned above — no %s, and no parent pattern. Candidates for archiving, but check anything inserted by PHP or by a block variation first.',
				count( $graph['unreferenced'] ),
				implode( ', ', $scanned )
			);
			$out[] = '';
			foreach ( $graph['unreferenced'] as $p ) {
				$out[] = sprintf( '- [ ] %s (`%s`, %d)', $p['title'], $p['slug'], $p['id'] );
			}
		} else {
			$out[] = '*Every published pattern is referenced somewhere.*';
		}
		$out[] = '';

		$out[] = '--';
		$out[] = '';
		$out[] = '## Flags';
		$out[] = '';
		$any = false;
		foreach ( $flags['trashed'] as $t ) {
			$any   = true;
			$out[] = sprintf(
				'- **Reference to a %s pattern** — %d "%s" is referenced by %s. It renders as an empty placeholder wherever those appear.',
				$t['status'],
				$t['ref'],
				$t['title'],
				implode( ', ', $t['sources'] )
			);
		}
		foreach ( $flags['missing'] as $m ) {
			$any   = true;
			$out[] = sprintf( '- **Reference to a post that does not exist** — %d, referenced by %s.', $m['ref'], implode( ', ', $m['sources'] ) );
		}
		foreach ( $flags['shadowed'] as $s ) {
			$any   = true;
			$out[] = sprintf( '- **Theme file shadowed by the database** — `%s` is overridden by `%s` %d. Editing the file has no effect until that override is reset.', $s['file'], $s['type'], $s['id'] );
		}
		foreach ( $flags['cycles'] as $c ) {
			$any   = true;
			$out[] = '- **Circular reference** — ' . implode( ' → ', $c ) . '. Expansion stops at the repeat.';
		}
		foreach ( $flags['unscanned'] as $type => $n ) {
			$any   = true;
			$out[] = sprintf( '- **Post type not scanned** — %d `%s` post(s) reference a pattern, but `%s` is not in `nesting.postTypes` in config.json. Their usage is missing from this report.', $n, $type, $type );
		}
		if ( $flags['abandoned'] ) {
			$any    = true;
			$labels = array();
			foreach ( $flags['abandoned'] as $p ) {
				$labels[] = sprintf( '"%s" (%d)', $p['title'], $p['id'] );
			}
			$out[] = '- **Placeholder pattern titles** — ' . implode( ', ', $labels ) . '. These look like abandoned refactor markers.';
		}
		if ( ! $any ) {
			$out[] = '*Nothing flagged.*';
		}
		$out[] = '';
		$out[] = '--';
		$out[] = '';
		$out[] = '*Generated with [Claude Code](https://claude.com/claude-code).*';

		return implode( "\n", $out ) . "\n";
	}
}

WP_CLI::add_command( 'patterns', 'CT_Patterns_Command' );
