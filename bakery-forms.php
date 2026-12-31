<?php
/**
 * Plugin Name: Bakery Forms
 * Plugin URI: https://onlinemarketingbakery.nl/
 * Description: Drag-and-drop form builder with REST API and lead processing — by Online Marketing Bakery.
 * Version: 2.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: Online Marketing Bakery
 * Author URI: https://onlinemarketingbakery.nl/
 * Text Domain: bakery-forms
 * Domain Path: /languages
 * License: Proprietary
 * License URI: https://onlinemarketingbakery.nl/
 * GitHub Plugin URI: onlinemarketingbakery/bakery-forms
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The predecessor (OMB Forms / Custom Form Builder) declares the same classes. While it is still
 * active, load nothing: activating Bakery Forms switches it off and takes over on the next request.
 */
register_activation_hook(__FILE__, static function (): void {
    if (is_plugin_active('omb-form-builder/custom-form-builder.php')) {
        deactivate_plugins('omb-form-builder/custom-form-builder.php');
    }
});

if (class_exists('CFB_Frontend', false) || class_exists('Custom_Form_Builder', false)) {
    return;
}

define('BAKERY_FORMS_VERSION', '2.2.0');
define('BAKERY_FORMS_FILE', __FILE__);
define('BAKERY_FORMS_PATH', plugin_dir_path(__FILE__));
define('BAKERY_FORMS_URL', plugin_dir_url(__FILE__));
define('BAKERY_FORMS_BASENAME', plugin_basename(__FILE__));

/** @deprecated 2.0.0 */
define('CFB_VERSION', BAKERY_FORMS_VERSION);
define('CFB_PLUGIN_DIR', BAKERY_FORMS_PATH);
define('CFB_PLUGIN_URL', BAKERY_FORMS_URL);
define('CFB_PLUGIN_BASENAME', BAKERY_FORMS_BASENAME);

$autoload = BAKERY_FORMS_PATH . 'vendor/autoload.php';
if (is_readable($autoload)) {
    require_once $autoload;
}

require_once BAKERY_FORMS_PATH . 'src/Forms/Plugin.php';

use Bakery\Forms\Plugin;

$bakeryForms = Plugin::instance();
$bakeryForms->boot();

register_activation_hook(__FILE__, static function () use ($bakeryForms): void {
    $bakeryForms->activate();
});

if (!function_exists('bakery_forms')) {
    function bakery_forms(): Plugin
    {
        return Plugin::instance();
    }
}

if (!function_exists('cfb')) {
    /** @deprecated 2.0.0 */
    function cfb(): Plugin
    {
        return bakery_forms();
    }
}
