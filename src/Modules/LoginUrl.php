<?php

namespace AgoLab\Harden\Modules;

defined( 'ABSPATH' ) || exit;

class LoginUrl {

    private static string $slug = '';

    public static function init( string $slug = '' ): void {
        if ( empty( $slug ) ) {
            return;
        }

        self::$slug = $slug;

        add_filter( 'login_url', [ __CLASS__, 'filter_login_url' ], 10, 3 );
        // Served as the very last wp_loaded callback: by then every plugin has
        // run its init and wp_loaded callbacks, exactly as when wp-login.php is
        // requested directly, so their authentication and security hooks apply.
        add_action( 'wp_loaded', [ __CLASS__, 'handle_custom_login' ], PHP_INT_MAX );
        add_filter( 'site_url', [ __CLASS__, 'filter_site_url' ], 10, 4 );
        add_filter( 'network_site_url', [ __CLASS__, 'filter_network_site_url' ], 10, 3 );
        add_filter( 'wp_redirect', [ __CLASS__, 'filter_redirect' ], 10, 2 );
    }

    public static function filter_login_url( string $login_url, string $redirect, bool $force_reauth ): string {
        $login_url = site_url( self::$slug, 'login' );
        if ( ! empty( $redirect ) ) {
            $login_url = add_query_arg( 'redirect_to', urlencode( $redirect ), $login_url );
        }
        if ( $force_reauth ) {
            $login_url = add_query_arg( 'reauth', '1', $login_url );
        }
        return $login_url;
    }

    public static function filter_site_url( string $url, string $path, ?string $scheme, ?int $blog_id ): string {
        return self::replace_login_path( $url );
    }

    public static function filter_network_site_url( string $url, string $path, ?string $scheme ): string {
        return self::replace_login_path( $url );
    }

    public static function filter_redirect( string $location, int $status ): string {
        return self::replace_login_path( $location );
    }

    private static function replace_login_path( string $url ): string {
        if ( strpos( $url, 'wp-login.php' ) !== false ) {
            $url = str_replace( 'wp-login.php', self::$slug, $url );
        }
        return $url;
    }

    public static function handle_custom_login(): void {
        $request_uri = isset( $_SERVER['REQUEST_URI'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
            : '';
        $parsed      = wp_parse_url( $request_uri );
        $path        = $parsed['path'] ?? '';
        $path        = rtrim( $path, '/' );

        // Serve login page on custom slug.
        if ( $path === '/' . self::$slug || $path === site_url( self::$slug, 'relative' ) ) {
            // Let WordPress handle login. wp-login.php expects to run at file
            // scope, and its functions read these as globals: declared here,
            // the values it sets land where those functions look for them.
            global $error, $interim_login, $action, $user_login, $user, $redirect_to;
            require_once ABSPATH . 'wp-login.php';
            exit;
        }

        // Block direct wp-login.php access (except POST for login processing).
        if ( strpos( $path, 'wp-login.php' ) !== false ) {
            // Every login link and form already points at the custom slug; only a
            // signed-in user may still reach wp-login.php (logout, reauth).
            if ( is_user_logged_in() ) {
                return;
            }
            // Block access.
            wp_safe_redirect( home_url( '/404' ), 302 );
            exit;
        }
    }
}
