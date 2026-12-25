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
 * @version 2.1.0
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
            $hcpp->add_action( 'hcpp_append', [ $this, 'hcpp_append' ] );
        }

        /** Path of the current panel request. */
        private function request_path() {
            $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
            $path = parse_url( $uri, PHP_URL_PATH );
            return is_string( $path ) ? $path : '';
        }

        /**
         * Edit Web Domain: only add the xpath hook on that page, so other
         * pages are served without a DOM round trip (same pattern as webscale).
         */
        public function hcpp_append( $args = null ) {
            global $hcpp;
            if ( ! isset( $_GET['p'] ) && in_array( $this->request_path(), [ '/edit/web/', '/edit/web/index.php' ], true ) ) {
                $hcpp->add_action( 'hcpp_edit_web_xpath', [ $this, 'hcpp_edit_web_xpath' ] );
            }
            return $args;
        }

        public function hcpp_edit_web_xpath( $xpath ) {
            $this->transform_edit_web( $xpath );
            return $xpath;
        }

        /**
         * Make Hestia's SSL section read-only on Edit Web Domain and say who
         * owns the certificate:
         *   - v_ssl / v_ssl_forcessl / v_ssl_hsts disabled (showing their
         *     current state) with hidden mirrors for the checked ones, so
         *     saving the form does not turn SSL or the redirect off;
         *   - certificate / key / CA textareas readonly, the self-signed
         *     generator and Let's Encrypt rows removed;
         *   - the SSL details block hidden, replaced by the note
         *     "SSL is managed by localhost's dev-pw".
         */
        public function transform_edit_web( $xpath ) {
            $form = $xpath->query( "//form[@id='main-form']" )->item( 0 );
            $ssl  = $xpath->query( "//form[@id='main-form']//input[@name='v_ssl' and @type='checkbox']" )->item( 0 );
            if ( ! $form || ! $ssl ) return false;

            // Hestia's tohtml() encodes with HTML5 entities; decode x-data
            $data = json_decode( html_entity_decode( (string) $form->getAttribute( 'x-data' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );
            $enabled = is_array( $data ) ? ! empty( $data['sslEnabled'] ) : $ssl->hasAttribute( 'checked' );
            if ( is_array( $data ) ) {
                $data['letsEncryptEnabled'] = false;
                $data['showCertificates'] = true;
                $form->setAttribute( 'x-data', json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS ) );
            }

            $doc = $xpath->document;
            $lock = function( $input, $checked ) use ( $doc ) {
                $input->removeAttribute( 'x-model' );
                $input->setAttribute( 'disabled', 'disabled' );
                if ( $checked ) {
                    $input->setAttribute( 'checked', 'checked' );
                    $hidden = $doc->createElement( 'input' );
                    $hidden->setAttribute( 'type', 'hidden' );
                    $hidden->setAttribute( 'name', $input->getAttribute( 'name' ) );
                    $hidden->setAttribute( 'value', 'on' );
                    $hidden->setAttribute( 'class', 'devpw-ssl-mirror' );
                    $input->parentNode->insertBefore( $hidden, $input->nextSibling );
                } else {
                    $input->removeAttribute( 'checked' );
                }
            };
            $lock( $ssl, $enabled );
            foreach ( [ 'v_ssl_forcessl', 'v_ssl_hsts' ] as $name ) {
                $input = $xpath->query( "//form[@id='main-form']//input[@name='" . $name . "' and @type='checkbox']" )->item( 0 );
                if ( $input ) $lock( $input, $enabled && $input->hasAttribute( 'checked' ) );
            }
            foreach ( [ 'v_ssl_crt', 'v_ssl_key', 'v_ssl_ca' ] as $name ) {
                foreach ( $xpath->query( "//form[@id='main-form']//textarea[@name='" . $name . "']" ) as $ta ) {
                    $ta->setAttribute( 'readonly', 'readonly' );
                }
            }
            $remove = [
                "//form[@id='main-form']//input[@name='v_letsencrypt']/ancestor::div[contains(concat(' ', normalize-space(@class), ' '), ' form-check ')][1]",
                "//form[@id='main-form']//*[@id='v_ssl_key_algo_wrapper']",
                "//form[@id='main-form']//select[@name='v_ssl_key_algo']",
                "//form[@id='main-form']//*[@id='letsinfo']",
                "//form[@id='main-form']//*[@id='generate-csr']",
            ];
            foreach ( $remove as $q ) {
                foreach ( iterator_to_array( $xpath->query( $q ) ) as $node ) {
                    if ( $node->parentNode ) $node->parentNode->removeChild( $node );
                }
            }
            $details = $xpath->query( "ancestor::div[@x-show='sslEnabled'][1]", $ssl )->item( 0 )
                ?: $xpath->query( "//form[@id='main-form']//div[@x-show='sslEnabled']" )->item( 0 );
            if ( $details ) {
                $details->removeAttribute( 'x-show' );
                $details->removeAttribute( 'x-cloak' );
                $details->setAttribute( 'style', 'display: none;' );
            }
            $wrap = $ssl->parentNode;
            $note = 'SSL is managed by localhost\'s dev-pw.';
            $this->insert_before( $xpath, $wrap,
                '<div class="alert alert-info u-mb10" role="alert" id="devpw-ssl-note"><i class="fas fa-lock"></i><p>'
                . htmlspecialchars( $note, ENT_QUOTES, 'UTF-8' ) . '</p></div>' );
            return true;
        }

        private function fragment( $xpath, $html ) {
            $doc = $xpath->document;
            $tmp = new DOMDocument();
            libxml_use_internal_errors( true );
            $tmp->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
            libxml_clear_errors();
            $frag = $doc->createDocumentFragment();
            foreach ( $tmp->documentElement->childNodes as $child ) {
                $frag->appendChild( $doc->importNode( $child, true ) );
            }
            return $frag;
        }

        private function insert_before( $xpath, $node, $html ) {
            $node->parentNode->insertBefore( $this->fragment( $xpath, $html ), $node );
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
