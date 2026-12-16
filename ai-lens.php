<?php
/**
 * Plugin Name:       AI Lens
 * Plugin URI:        https://github.com/adim-att/ai-lens-wordpress
 * Description:       (Beta) See your site the way AI sees it. Scan pages, watch which AI bots visit, spot fake bots, track visitors sent by AI, and decide what AI may read.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Adim
 * Author URI:        https://github.com/adim-att
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       ai-lens
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

define( 'AI_LENS_VERSION', '1.2.0' );
define( 'AI_LENS_FILE', __FILE__ );
define( 'AI_LENS_DIR', plugin_dir_path( __FILE__ ) );
define( 'AI_LENS_URL', plugin_dir_url( __FILE__ ) );

require_once AI_LENS_DIR . 'includes/class-ai-lens.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-bots.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-settings.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-db.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-ip.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-robots-parser.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-scanner.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-protection.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-tracker.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-quick-fixes.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-label.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-ask.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-site-scan.php';
require_once AI_LENS_DIR . 'includes/class-ai-lens-report.php';

AI_Lens::init();

if ( is_admin() ) {
	require_once AI_LENS_DIR . 'includes/class-ai-lens-admin.php';
	require_once AI_LENS_DIR . 'includes/class-ai-lens-admin-pages.php';
	AI_Lens_Admin::init();
}

register_activation_hook( __FILE__, array( 'AI_Lens', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AI_Lens', 'deactivate' ) );
