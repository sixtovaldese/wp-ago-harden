<?php

namespace AgoLab\Harden\Modules;

defined( 'ABSPATH' ) || exit;

class HideVersion {

    public static function init(): void {
        // Remove generator meta tag.
        remove_action( 'wp_head', 'wp_generator' );

        // Remove version from RSS feeds.
        add_filter( 'the_generator', '__return_empty_string' );

        // Replace the version of scripts and styles with a value that says nothing.
        add_filter( 'style_loader_src', [ __CLASS__, 'mask_version' ], 9999 );
        add_filter( 'script_loader_src', [ __CLASS__, 'mask_version' ], 9999 );
    }

    /**
     * Hide what version an asset belongs to without breaking its cache.
     *
     * Deleting the parameter costs the site dearly: with the URL unchanged,
     * browsers and any CDN in front keep serving the old file after an update.
     * So the parameter stays and only its value changes. A file found on disk
     * gets a short hash of its modification time, which changes whenever the
     * file does. Anything else, such as an asset served from a CDN, gets a
     * keyed hash of its original value, so the URL still changes with every
     * release while the release itself stays hidden.
     */
    public static function mask_version( string $src ): string {
        $query = (string) wp_parse_url( $src, PHP_URL_QUERY );
        parse_str( $query, $args );

        if ( ! isset( $args['ver'] ) || '' === $args['ver'] || is_array( $args['ver'] ) ) {
            return $src;
        }

        $path  = self::local_path( $src );
        $stamp = '' !== $path
            ? md5( (string) filemtime( $path ) )
            : wp_hash( 'agoharden-ver|' . $args['ver'] );

        return add_query_arg( 'ver', substr( $stamp, 0, 8 ), $src );
    }

    /**
     * Where WordPress serves files from, longest URL first.
     *
     * Every base comes from the API that knows it, so subdirectory installs,
     * a moved content directory and custom plugin or uploads locations all map
     * to the right folder.
     *
     * @return array<string, string> URL prefix => directory.
     */
    private static function locations(): array {
        $uploads = wp_get_upload_dir();
        $map     = [
            plugins_url( '/' )                => WP_PLUGIN_DIR,
            content_url( '/' )                => WP_CONTENT_DIR,
            includes_url( '/' )               => ABSPATH . WPINC,
            site_url( '/wp-admin/' )          => ABSPATH . 'wp-admin',
            site_url( '/' )                   => ABSPATH,
        ];

        if ( defined( 'WPMU_PLUGIN_URL' ) && defined( 'WPMU_PLUGIN_DIR' ) ) {
            $map[ WPMU_PLUGIN_URL . '/' ] = WPMU_PLUGIN_DIR;
        }
        if ( empty( $uploads['error'] ) && ! empty( $uploads['baseurl'] ) ) {
            $map[ $uploads['baseurl'] . '/' ] = $uploads['basedir'];
        }

        $locations = [];
        foreach ( $map as $url => $dir ) {
            $locations[ trailingslashit( set_url_scheme( $url, 'https' ) ) ] = untrailingslashit( wp_normalize_path( $dir ) );
        }
        uksort( $locations, static fn ( $a, $b ) => strlen( $b ) <=> strlen( $a ) );

        return $locations;
    }

    /** Absolute path of an asset served by this install, or an empty string. */
    private static function local_path( string $src ): string {
        if ( 0 === strpos( $src, '//' ) ) {
            $src = 'https:' . $src;
        }
        $src = strtok( set_url_scheme( $src, 'https' ), '?#' );

        foreach ( self::locations() as $url => $dir ) {
            if ( 0 !== strpos( $src, $url ) ) {
                continue;
            }
            $relative = wp_normalize_path( rawurldecode( substr( $src, strlen( $url ) ) ) );
            if ( '' === $relative || preg_match( '#(^|/)\.\.(/|$)#', $relative ) ) {
                return '';
            }
            $path = wp_normalize_path( $dir . '/' . $relative );
            return is_file( $path ) ? $path : '';
        }

        return '';
    }
}
