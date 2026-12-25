<?php
/**
 * Plugin Name: DEV-PW
 * Plugin URI: https://github.com/Devstia/hcpp-dev-pw
 * Description: Local root CA and *.dev.pw wildcard certificate for the Devstia Personal Web virtual machine; trusted panel and website HTTPS.
 * Version: 2.1.0
 * Author: Stephen J. Carnam
 */

global $hcpp;
require_once( dirname(__FILE__) . '/devpw.php' );

$hcpp->register_install_script( dirname(__FILE__) . '/install' );
$hcpp->register_uninstall_script( dirname(__FILE__) . '/uninstall' );
$hcpp->register_plugin( DevPw::class );
