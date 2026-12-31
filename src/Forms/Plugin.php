<?php

declare(strict_types=1);

namespace Bakery\Forms;

class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        $this->loadIncludes();
        $this->registerAliases();
        $this->registerUpdates();

        add_action('plugins_loaded', [$this, 'init'], 5);
        add_action('init', [$this, 'loadTextdomain']);
    }

    private function registerUpdates(): void
    {
        if (class_exists(\Bakery\Core\Updates\GitHubReleaseUpdater::class)) {
            \Bakery\Core\Updates\GitHubReleaseUpdater::register(
                BAKERY_FORMS_FILE,
                'bakery-forms',
                'https://github.com/onlinemarketingbakery/bakery-forms/'
            );
        }
    }

    private function loadIncludes(): void
    {
        $base = BAKERY_FORMS_PATH . 'includes/';
        $files = [
            'class-cfb-form-post-type.php',
            'class-cfb-field-types.php',
            'class-cfb-admin-builder.php',
            'class-cfb-calculations.php',
            'class-cfb-frontend.php',
            'class-cfb-quiz.php',
            'class-cfb-quiz-admin.php',
            'class-cfb-source.php',
            'class-cfb-entries.php',
            'class-cfb-email-template.php',
            'class-cfb-rest.php',
        ];

        foreach ($files as $file) {
            require_once $base . $file;
        }
    }

    private function registerAliases(): void
    {
        $map = [
            'CFB_Form_Post_Type' => 'Bakery\\Forms\\FormPostType',
            'CFB_Field_Types' => 'Bakery\\Forms\\FieldTypes',
            'CFB_Admin_Builder' => 'Bakery\\Forms\\AdminBuilder',
            'CFB_Calculations' => 'Bakery\\Forms\\Calculations',
            'CFB_Frontend' => 'Bakery\\Forms\\Frontend',
            'CFB_Entries' => 'Bakery\\Forms\\Entries',
            'CFB_REST' => 'Bakery\\Forms\\RestApi',
            'Custom_Form_Builder' => 'Bakery\\Forms\\PluginLegacy',
        ];

        foreach ($map as $legacy => $modern) {
            if (class_exists($legacy) && !class_exists($modern)) {
                class_alias($legacy, $modern);
            }
        }
    }

    public function init(): void
    {
        \CFB_Form_Post_Type::instance();
        \CFB_Admin_Builder::instance();
        \CFB_Calculations::instance();
        \CFB_Frontend::instance();
        \CFB_Source::instance();
        \CFB_Entries::instance();
        \CFB_REST::instance();
        \CFB_Quiz::instance();
        \CFB_Quiz_Admin::instance();
    }

    public function loadTextdomain(): void
    {
        load_plugin_textdomain('bakery-forms', false, dirname(BAKERY_FORMS_BASENAME) . '/languages');
    }

    public function activate(): void
    {
        $this->loadIncludes();
        \CFB_Form_Post_Type::instance()->register_post_type();
        \CFB_Entries::instance()->register_post_type();
        flush_rewrite_rules();
    }
}

/** @internal Legacy entry point alias */
class PluginLegacy extends Plugin
{
}
