<?php
/**
 * Breakpoint audit — `wp audit` command family. Local dev tooling.
 *
 * Loaded by audit/bootstrap.php; no wp-cli config needed.
 * See README.md for the full reference.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class CT_Audit_Command {

	/** Where runs and screenshots live — outside the plugin, in .audit/breakpoints. */
	private function base() {
		return untrailingslashit( THEATRUM_AUDIT_OUTPUT );
	}

	/** The node scripts, which ship with the plugin. */
	private function tools() {
		return untrailingslashit( THEATRUM_AUDIT_DIR ) . DIRECTORY_SEPARATOR . 'tools';
	}

	private function config() {
		$config = ct_audit_config();
		if ( is_wp_error( $config ) ) {
			WP_CLI::error( $config->get_error_message() );
		}
		return $config;
	}

	/**
	 * Today as a short folder name — 'sept5'. Site timezone, not UTC: after 5pm Pacific
	 * gmdate() is already tomorrow. Months come from config so PHP and node agree.
	 */
	private function today( $config ) {
		$months = (array) ct_audit_get( $config, 'runMonths', array() );
		$month  = ct_audit_get( $months, (int) current_time( 'n' ) - 1, strtolower( current_time( 'M' ) ) );
		return $month . (int) current_time( 'j' );
	}

	/** Resolve --run to an absolute directory; with no flag, today's date. */
	private function run_dir( $assoc, $config, $create = true ) {
		$name = ct_audit_get( $assoc, 'run', '' );

		if ( ! $name ) {
			$name = $this->today( $config );
			WP_CLI::log( "Run: $name (today; pass --run to choose another)" );
		}

		$dir = $this->base() . '/' . $name;
		if ( $create && ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
			WP_CLI::log( "Created $name/" );
		}
		return $dir;
	}

	/** Expand --post-type into a list of preset names or post types. */
	private function types( $assoc, $config ) {
		$raw = ct_audit_get( $assoc, 'post-type', ct_audit_get( $assoc, 'type', 'all' ) );
		if ( 'all' === $raw ) {
			return array_keys( $config['presets'] );
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
	}

	/** Kinds a given type owns in the manifest, so a partial rebuild replaces only its own rows. */
	private function kinds_for( $type, $config ) {
		$kinds  = array( $type );
		$preset = ct_audit_get( $config['presets'], $type, array() );
		if ( ct_audit_get( $preset, 'excludeTerms', array() ) ) {
			$kinds[] = 'archived';
		}
		return $kinds;
	}

	private function opts( $assoc ) {
		$only = ct_audit_get( $assoc, 'only', '' );
		return array(
			'only'      => $only ? array_map( 'trim', explode( ',', $only ) ) : array(),
			'taxonomy'  => ct_audit_get( $assoc, 'taxonomy', '' ),
			'host_page' => (int) ct_audit_get( $assoc, 'host-page', 0 ),
			'limit'     => (int) ct_audit_get( $assoc, 'limit', -1 ),
		);
	}

	/**
	 * Locate the node binary. WP-CLI's subshell does not inherit a shell PATH that
	 * includes nvm-managed installs, so a bare 'node' often fails where the terminal works.
	 * Set "nodeBin" in config.json to pin a specific one.
	 */
	private function node_bin() {
		static $bin = false;
		if ( false !== $bin ) {
			return $bin;
		}
		$program_files = getenv( 'ProgramFiles' );
		$candidates    = array_filter(
			array(
				(string) ct_audit_get( $this->config(), 'nodeBin', '' ),
				'node',
				'C:\\nvm4w\\nodejs\\node.exe',
				$program_files ? $program_files . '\\nodejs\\node.exe' : '',
			)
		);
		// Probe with real script execution: `node --version` short-circuits before the
		// crypto init that actually fails when node is spawned from PHP.
		foreach ( $candidates as $candidate ) {
			$out  = array();
			$code = 1;
			exec( escapeshellarg( $candidate ) . ' -e "process.stdout.write(String(1+1))" 2>&1', $out, $code );
			if ( 0 === $code && '2' === trim( implode( '', $out ) ) ) {
				$bin = $candidate;
				return $bin;
			}
		}
		$bin = null;
		return $bin;
	}

	/** Run one of the node tools, streaming its output. */
	private function node( $script, $args ) {
		$bin = $this->node_bin();
		if ( ! $bin ) {
			WP_CLI::error( 'node not found. Install it, or set "nodeBin" in the plugin config.json to its full path.' );
		}
		$cmd = escapeshellarg( $bin ) . ' ' . escapeshellarg( $this->tools() . DIRECTORY_SEPARATOR . $script );
		foreach ( $args as $k => $v ) {
			if ( true === $v ) {
				$cmd .= " --$k";
			} elseif ( '' !== $v && null !== $v && false !== $v ) {
				$cmd .= " --$k " . escapeshellarg( (string) $v );
			}
		}
		WP_CLI::debug( $cmd, 'audit' );
		// passthru, not WP_CLI::launch: node aborts on a CSPRNG assertion under WP-CLI's
		// proc_open on Windows, and passthru streams progress live for the long runs.
		$result = null;
		passthru( $cmd, $result );
		if ( 0 !== $result ) {
			WP_CLI::error( "$script exited with code $result" );
		}
	}

	/**
	 * Which viewports to shoot. --desktop/--tablet/--mobile name them and combine;
	 * --viewports= takes the raw config keys. Neither given means all of them.
	 */
	private function viewports( $assoc ) {
		$explicit = (string) ct_audit_get( $assoc, 'viewports', '' );
		if ( $explicit ) {
			return $explicit;
		}
		$picked = array();
		foreach ( array_keys( (array) ct_audit_get( $this->config(), 'viewports', array() ) ) as $key ) {
			// '1_desktop' answers to --desktop, so adding a viewport needs no code change.
			if ( isset( $assoc[ preg_replace( '/^\d+_/', '', $key ) ] ) ) {
				$picked[] = $key;
			}
		}
		return implode( ',', $picked );
	}

	/** Absolute path to config.json, which ships with the plugin. */
	private function config_path() {
		return untrailingslashit( THEATRUM_AUDIT_DIR ) . DIRECTORY_SEPARATOR . 'config.json';
	}

	/** Shared node args for the capture/scan/report scripts. */
	private function node_args( $assoc, $run_dir, $types ) {
		return array(
			'root'        => $run_dir,
			'config'      => $this->config_path(),
			'type'        => implode( ',', $types ),
			'only'        => ct_audit_get( $assoc, 'only', '' ),
			'concurrency' => ct_audit_get( $assoc, 'concurrency', '' ),
			'viewports'   => $this->viewports( $assoc ),
			'force'       => $this->overwriting( $assoc ),
		);
	}

	/**
	 * Preflight every assumption a run depends on, before spending an hour on screenshots.
	 *
	 * ## OPTIONS
	 *
	 * [--host-page=<id>]
	 * : Override the @front neutral host used for context-free patterns.
	 *
	 * ## EXAMPLES
	 *
	 *     wp audit doctor
	 *
	 * @when after_wp_load
	 */
	public function doctor( $args, $assoc ) {
		$config    = $this->config();
		$host_page = (int) ct_audit_get( $assoc, 'host-page', 0 );
		$fails     = 0;

		$check = function ( $label, $ok, $detail = '' ) use ( &$fails ) {
			if ( ! $ok ) {
				$fails++;
			}
			WP_CLI::log( sprintf( '  %s %s%s', $ok ? '✓' : '✗', $label, $detail ? " — $detail" : '' ) );
		};

		WP_CLI::log( 'Site' );
		$resp = wp_remote_get( home_url( '/' ), array( 'timeout' => 20, 'sslverify' => false ) );
		$code = is_wp_error( $resp ) ? $resp->get_error_message() : wp_remote_retrieve_response_code( $resp );
		$check( 'home_url responds', 200 === $code, "HTTP $code at " . home_url( '/' ) );

		// A maintenance-mode leak from a dev pull turns every screenshot into a 503 page.
		$env      = ABSPATH . '.env';
		$maint    = file_exists( $env ) && preg_match( '/^\s*CT_MAINTENANCE_MODE\s*=\s*(true|1)/mi', file_get_contents( $env ) );
		$check( 'CT_MAINTENANCE_MODE off', ! $maint, $maint ? 'set true in .env — screenshots would all be 503' : '' );

		WP_CLI::log( 'Tooling' );
		$check( 'pattern-preview shim', function_exists( 'ct_pattern_preview_id' ), 'inc/preview.php' );
		$check( 'output dir', is_dir( $this->base() ), $this->base() );
		$bin = $this->node_bin();
		$check( 'node available', (bool) $bin, $bin ? $bin : 'not found on the shell WP-CLI launches; set "nodeBin" in config.json' );
		$playwright = untrailingslashit( THEATRUM_AUDIT_NODE_MODULES ) . '/playwright';
		$check( 'playwright installed', is_dir( $playwright ), $playwright );

		WP_CLI::log( 'Hosts' );
		foreach ( array_keys( $config['hosts'] ) as $key ) {
			$url = ct_audit_host_url( $key, $config, $host_page );
			$check( str_pad( $key, 12 ), ! is_wp_error( $url ), is_wp_error( $url ) ? $url->get_error_message() : ct_audit_host_label( $key, $config, $host_page ) );
		}

		WP_CLI::log( 'Presets' );
		foreach ( $config['presets'] as $name => $preset ) {
			if ( isset( $preset['entries'] ) ) {
				$check( str_pad( $name, 12 ), true, count( $preset['entries'] ) . ' fixed entries' );
				continue;
			}
			$exists = post_type_exists( $preset['postType'] );
			$tax    = ! $preset['taxonomy'] || taxonomy_exists( $preset['taxonomy'] );
			$check( str_pad( $name, 12 ), $exists && $tax, "{$preset['postType']} / {$preset['taxonomy']}" );
		}

		if ( $fails ) {
			WP_CLI::error( "$fails check(s) failed." );
		}
		WP_CLI::success( 'All checks passed.' );
	}

	/**
	 * Rebuild the capture manifest from the live database and report config drift.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : pattern, page, template, any registered post type, comma-separated, or all.
	 * ---
	 * default: all
	 * ---
	 *
	 * [--run=<name>]
	 * : Output directory under .audit/breakpoints/. Default: today, e.g. sept5.
	 *
	 * [--taxonomy=<name>]
	 * : Taxonomy to organize by, for a post type with no preset.
	 *
	 * [--host-page=<id>]
	 * : Override the @front neutral host.
	 *
	 * [--only=<ids>]
	 * : Comma-separated ids to keep.
	 *
	 * [--limit=<n>]
	 * : Cap items per type.
	 *
	 * [--dry-run]
	 * : Print the summary, write nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp audit manifest --post-type=pattern
	 *     wp audit manifest --post-type=production --taxonomy=season --limit=12
	 *
	 * @when after_wp_load
	 */
	public function manifest( $args, $assoc ) {
		$config = $this->config();
		$dry    = isset( $assoc['dry-run'] );
		$types  = $this->types( $assoc, $config );
		$run    = $this->run_dir( $assoc, $config, ! $dry );

		$built = ct_audit_build( $config, $types, $this->opts( $assoc ) );

		// Keep rows for types this rebuild didn't touch, so a partial run isn't destructive.
		$path     = $run . '/manifest.json';
		$existing = file_exists( $path ) ? json_decode( file_get_contents( $path ), true ) : array();
		$owned    = array();
		foreach ( $types as $t ) {
			$owned = array_merge( $owned, $this->kinds_for( $t, $config ) );
		}
		$kept = array_values(
			array_filter(
				(array) $existing,
				function ( $e ) use ( $owned ) {
					return ! in_array( ct_audit_get( $e, 'kind', '' ), $owned, true );
				}
			)
		);
		$entries = array_merge( $kept, $built['entries'] );

		$by_kind = array();
		foreach ( $built['entries'] as $e ) {
			$by_kind[ $e['kind'] ] = ct_audit_get( $by_kind, $e['kind'], 0 ) + 1;
		}
		$summary = array();
		foreach ( $by_kind as $k => $n ) {
			$summary[] = "$n $k";
		}

		$vp = count( ct_audit_get( $config, 'viewports', array() ) );
		WP_CLI::log( sprintf( 'Manifest: %s — %d viewports, %d captures.', $summary ? implode( ', ', $summary ) : 'nothing', $vp, count( $built['entries'] ) * $vp ) );
		if ( $kept ) {
			WP_CLI::log( sprintf( '  %d existing rows for other types kept.', count( $kept ) ) );
		}

		foreach ( ct_audit_get( $built, 'notices', array() ) as $n ) {
			WP_CLI::log( "  · $n" );
		}
		foreach ( $built['warnings'] as $w ) {
			WP_CLI::warning( $w );
		}
		foreach ( $this->stale_dirs( $run, $entries ) as $w ) {
			WP_CLI::warning( $w );
		}
		foreach ( $built['errors'] as $e ) {
			WP_CLI::log( WP_CLI::colorize( "%r  ! $e%n" ) );
		}

		if ( $dry ) {
			WP_CLI::log( '(dry run — nothing written)' );
			return;
		}

		file_put_contents( $path, wp_json_encode( $entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		WP_CLI::success( 'Wrote ' . basename( $run ) . '/manifest.json (' . count( $entries ) . ' entries).' );
	}

	/** Folders holding PNGs that no manifest entry claims any more. */
	private function stale_dirs( $run, $entries ) {
		$claimed = array();
		foreach ( $entries as $e ) {
			foreach ( (array) ct_audit_get( $e, 'dirs', array() ) as $d ) {
				$claimed[ $d ] = true;
			}
		}
		$warnings = array();
		foreach ( (array) glob( $run . '/*/*', GLOB_ONLYDIR ) as $dir ) {
			$rel = str_replace( '\\', '/', substr( $dir, strlen( $run ) + 1 ) );
			if ( isset( $claimed[ $rel ] ) ) {
				continue;
			}
			$pngs = count( (array) glob( $dir . '/*.png' ) );
			if ( $pngs ) {
				$warnings[] = "$rel/ holds $pngs PNG(s) but no current item files there";
			}
		}
		return $warnings;
	}

	/**
	 * Screenshot every manifest entry at each viewport.
	 *
	 * Stops if the run folder already holds screenshots, so a day's work is never
	 * overwritten by accident — pass --overwrite or --resume to say which you meant.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : pattern, page, template, any registered post type, comma-separated, or all.
	 * ---
	 * default: all
	 * ---
	 *
	 * [--run=<name>]
	 * : Output directory under .audit/breakpoints/. Default: today, e.g. sept5.
	 *
	 * [--overwrite]
	 * : Replace screenshots that already exist in the run folder.
	 *
	 * [--resume]
	 * : Capture only what is missing, leaving existing screenshots alone.
	 *
	 * [--force]
	 * : Alias for --overwrite.
	 *
	 * [--only=<ids>]
	 * : Comma-separated ids to re-shoot.
	 *
	 * [--concurrency=<n>]
	 * : Parallel browser contexts. Default 4.
	 *
	 * [--viewports=<list>]
	 * : Subset of viewports, e.g. 3_mobile.
	 *
	 * [--desktop]
	 * : Capture the 1440px viewport. Combines with --tablet and --mobile.
	 *
	 * [--tablet]
	 * : Capture the 782px viewport. Combines with --desktop and --mobile.
	 *
	 * [--mobile]
	 * : Capture the 480px viewport. Combines with --desktop and --tablet.
	 *
	 * [--taxonomy=<name>]
	 * : Taxonomy to organize by, for a post type with no preset.
	 *
	 * [--host-page=<id>]
	 * : Override the @front neutral host.
	 *
	 * [--limit=<n>]
	 * : Cap items per type.
	 *
	 * [--skip-manifest]
	 * : Capture against the manifest as it stands, without rebuilding it.
	 *
	 * [--dry-run]
	 * : List what would be captured, write nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp audit capture --post-type=pattern
	 *     wp audit capture --post-type=page --overwrite
	 *     wp audit capture --post-type=pattern --run=_round3 --only=104207,105014
	 *
	 * @when after_wp_load
	 */
	public function capture( $args, $assoc ) {
		$config = $this->config();
		$types  = $this->types( $assoc, $config );
		$run    = $this->run_dir( $assoc, $config );

		if ( ! isset( $assoc['skip-manifest'] ) ) {
			// --only narrows what gets shot, not what the manifest knows about.
			$for_manifest = array_merge( $assoc, array( 'run' => basename( $run ) ) );
			unset( $for_manifest['only'] );
			$this->manifest( $args, $for_manifest );
		}

		$node = $this->node_args( $assoc, $run, $types );
		if ( isset( $assoc['dry-run'] ) ) {
			$node['dry-run'] = true;
		} else {
			$this->guard_existing( $run, $assoc );
		}
		$this->node( 'capture-batch.mjs', $node );
	}

	/** Refuse to write into a run that already holds screenshots without an explicit choice. */
	private function guard_existing( $run, $assoc ) {
		if ( $this->overwriting( $assoc ) || isset( $assoc['resume'] ) || isset( $assoc['only'] ) ) {
			return;
		}
		$found = 0;
		$iter  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $run, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $file ) {
			if ( 'png' === strtolower( $file->getExtension() ) ) {
				$found++;
			}
		}
		if ( ! $found ) {
			return;
		}
		$name = basename( $run );
		WP_CLI::error(
			"$name/ already holds $found screenshot(s).\n"
			. "         --overwrite    replace them\n"
			. "         --resume       capture only what is missing\n"
			. "         --run=<name>   write somewhere else"
		);
	}

	/** --force is the old spelling of --overwrite. */
	private function overwriting( $assoc ) {
		return isset( $assoc['overwrite'] ) || isset( $assoc['force'] );
	}

	/**
	 * Scan every manifest URL for overflow, blank renders, broken images and HTTP errors.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : pattern, page, template, comma-separated, or all.
	 * ---
	 * default: all
	 * ---
	 *
	 * [--run=<name>]
	 * : Run directory. Default: today, e.g. sept5.
	 *
	 * [--only=<ids>]
	 * : Comma-separated ids to scan.
	 *
	 * [--concurrency=<n>]
	 * : Parallel browser contexts. Default 4.
	 *
	 * [--viewports=<list>]
	 * : Subset of viewports.
	 *
	 * [--desktop]
	 * : Capture the 1440px viewport. Combines with --tablet and --mobile.
	 *
	 * [--tablet]
	 * : Capture the 782px viewport. Combines with --desktop and --mobile.
	 *
	 * [--mobile]
	 * : Capture the 480px viewport. Combines with --desktop and --tablet.
	 *
	 * @when after_wp_load
	 */
	public function scan( $args, $assoc ) {
		$config = $this->config();
		$run    = $this->run_dir( $assoc, $config );
		$this->node( 'scan.mjs', $this->node_args( $assoc, $run, $this->types( $assoc, $config ) ) );
	}

	/**
	 * Assemble BREAKPOINT_AUDIT.md from the manifest, the scans and notes.json.
	 *
	 * ## OPTIONS
	 *
	 * [--run=<name>]
	 * : Run directory. Default: today, e.g. sept5.
	 *
	 * @when after_wp_load
	 */
	public function report( $args, $assoc ) {
		$config = $this->config();
		$run    = $this->run_dir( $assoc, $config );
		$this->node(
			'build-report.mjs',
			array(
				'root'   => $run,
				'config' => $this->config_path(),
			)
		);
	}

	/**
	 * manifest, then capture, then scan, then report.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : pattern, page, template, comma-separated, or all.
	 * ---
	 * default: all
	 * ---
	 *
	 * [--run=<name>]
	 * : Run directory. Default: today, e.g. sept5.
	 *
	 * [--overwrite]
	 * : Replace screenshots that already exist in the run folder.
	 *
	 * [--resume]
	 * : Capture only what is missing, leaving existing screenshots alone.
	 *
	 * [--force]
	 * : Alias for --overwrite.
	 *
	 * [--limit=<n>]
	 * : Cap items per type.
	 *
	 * [--concurrency=<n>]
	 * : Parallel browser contexts. Default 4.
	 *
	 * [--viewports=<list>]
	 * : Subset of viewports.
	 *
	 * [--desktop]
	 * : Capture the 1440px viewport. Combines with --tablet and --mobile.
	 *
	 * [--tablet]
	 * : Capture the 782px viewport. Combines with --desktop and --mobile.
	 *
	 * [--mobile]
	 * : Capture the 480px viewport. Combines with --desktop and --tablet.
	 *
	 * [--only=<ids>]
	 * : Comma-separated ids.
	 *
	 * [--skip-scan]
	 * : Skip the automated issue scan.
	 *
	 * ## EXAMPLES
	 *
	 *     wp audit run --post-type=all --run=_round3
	 *
	 * @when after_wp_load
	 */
	public function run( $args, $assoc ) {
		$config      = $this->config();
		$assoc['run'] = basename( $this->run_dir( $assoc, $config ) );

		$this->capture( $args, $assoc );
		if ( ! isset( $assoc['skip-scan'] ) ) {
			$this->scan( $args, array_merge( $assoc, array( 'skip-manifest' => true ) ) );
		}
		$this->report( $args, $assoc );
	}
}

WP_CLI::add_command( 'audit', 'CT_Audit_Command' );
