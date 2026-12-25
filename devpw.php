<?php
/**
 * DEV-PW - local CA + *.dev.pw wildcard for HestiaCP (Devstia Personal Web).
 *
 * The certificate work lives in /usr/local/bin/devpw-cert (installed by ./install):
 *   devpw-cert setup    create the CA (if absent) and a fresh leaf, install it
 *                       into the panel's nginx config and restart Hestia
 *   devpw-cert renew    re-issue the leaf when it expires within 30 days
 *   devpw-cert status   print CA and leaf expiry
 *
 * A weekly systemd timer (hcpp-devpw-renew) runs `devpw-cert renew`, and the
 * Devstia app calls it over ssh on launch, so the leaf never goes stale.
 *
 * This class keeps the one plugin hook worth carrying over from the original
 * hcpp-dev-pw: when a new website is created, point its SSL at the wildcard
 * certificate and force HTTPS, so *.dev.pw sites come up trusted without
 * asking the user to paste a key.
 *
 * @version 2.0.0
 * @license GPL-3.0
 * @link https://github.com/Devstia/hcpp-dev-pw
 */

if ( ! class_exists( 'DevPw' ) ) {
    class DevPw {
        const ETC = '/etc/hcpp-devpw';

        public function __construct() {
            global $hcpp;
            $hcpp->dev_pw = $this;
            $hcpp->add_action( 'hcpp_new_domain_ready', [ $this, 'hcpp_new_domain_ready' ] );
        }

        /** Seconds until the leaf expires, or null when it is missing. */
        public static function leafSecondsLeft() {
            $crt = self::ETC . '/devpw.crt';
            if ( ! is_readable( $crt ) ) return null;
            $out = [];
            $rc = 0;
            exec( 'openssl x509 -in ' . escapeshellarg( $crt ) . ' -noout -enddate 2>/dev/null', $out, $rc );
            if ( $rc !== 0 || empty( $out[0] ) || strpos( $out[0], 'notAfter=' ) !== 0 ) return null;
            $ts = strtotime( substr( $out[0], strlen( 'notAfter=' ) ) );
            if ( $ts === false ) return null;
            return max( 0, $ts - time() );
        }

        /**
         * New website created: install the shared *.dev.pw certificate on it
         * and force HTTPS. Hestia expects <domain>.crt, <domain>.key and
         * <domain>.pem (key + fullchain) in the domain's ssl directory.
         */
        public function hcpp_new_domain_ready( $args ) {
            global $hcpp;
            if ( empty( $args[0] ) || empty( $args[1] ) ) return $args;
            $user   = $args[0];
            $domain = $args[1];
            $full   = self::ETC . '/fullchain.crt';
            $key    = self::ETC . '/devpw.key';
            if ( ! file_exists( $full ) || ! file_exists( $key ) ) return $args;

            $dir = '/home/' . $user . '/conf/web/' . $domain . '/ssl';
            if ( ! is_dir( $dir ) ) @mkdir( $dir, 0755, true );
            @copy( $full, $dir . '/' . $domain . '.crt' );
            @copy( $key,  $dir . '/' . $domain . '.key' );
            @file_put_contents( $dir . '/' . $domain . '.pem',
                file_get_contents( $key ) . file_get_contents( $full ) );
            @chmod( $dir . '/' . $domain . '.crt', 0644 );
            @chmod( $dir . '/' . $domain . '.pem', 0644 );

            @shell_exec( '/usr/local/hestia/bin/v-add-web-domain-ssl '
                . escapeshellarg( $user ) . ' ' . escapeshellarg( $domain ) . ' '
                . escapeshellarg( $dir ) );
            @shell_exec( '/usr/local/hestia/bin/v-add-web-domain-ssl-force '
                . escapeshellarg( $user ) . ' ' . escapeshellarg( $domain ) );
            if ( isset( $hcpp ) ) $hcpp->log( "dev-pw: wildcard SSL applied to $domain ($user)" );
            return $args;
        }
    }
}
