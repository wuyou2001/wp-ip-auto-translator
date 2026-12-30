<?php

declare(strict_types=1);

/**
 * 前端渲染、模板重写调度与脚本资产注入
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WP_Translator_Frontend
{
    public function __construct(
        private readonly WP_Translator_Geo $geo,
        private readonly WP_Translator_Settings $settings,
    ) {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        add_action('wp_footer', [$this, 'auto_render_switcher']);
        add_shortcode('wp_translator_switcher', [$this, 'shortcode_switcher']);

        // 挂载至原生导航菜单
        add_filter('wp_nav_menu_items', [$this, 'filter_nav_menu_items'], 10, 2);
    }

    /**
     * 加载前端 CSS 与 JS
     */
    public function enqueue_frontend_assets(): void
    {
        $options = $this->settings->get_options();
        $plugin_url = plugin_dir_url(__DIR__);
        $version = wp_ip_auto_translator_get_version();

        // 1. 注册与引入切换器核心 CSS
        wp_enqueue_style(
            'wp-ip-translator-switcher',
            $plugin_url . 'assets/css/switcher.css',
            [],
            $version
        );

        // 动态注入自定义样式变量 (CSS Variables) 与强优先级对勾隔离规则
        $offset_x = isset($options['offset_x']) ? absint($options['offset_x']) : 25;
        $offset_y = isset($options['offset_y']) ? absint($options['offset_y']) : 25;
        $theme_color = sanitize_hex_color((string) $options['theme_color']) ?: '#2563eb';
        $bg_color = sanitize_hex_color((string) $options['bg_color']) ?: '#ffffff';
        $text_color = sanitize_hex_color((string) $options['text_color']) ?: '#1e293b';
        $border_radius = absint($options['border_radius']);

        $custom_css = sprintf(
            ':root {
                --wpit-theme-color: %s;
                --wpit-bg-color: %s;
                --wpit-text-color: %s;
                --wpit-radius: %dpx;
                --wpit-offset-x: %dpx;
                --wpit-offset-y: %dpx;
            }
            /* 强制对勾隔离：非激活项绝不显示对勾 */
            .wpit-item-check, .wpit-drop-item-check { display: none !important; }
            .wpit-lang-item.active .wpit-item-check, .wpit-drop-item.active .wpit-drop-item-check { display: inline-block !important; }
            %s',
            $theme_color,
            $bg_color,
            $text_color,
            $border_radius,
            $offset_x,
            $offset_y,
            wp_strip_all_tags((string) ($options['custom_css'] ?? ''))
        );

        wp_add_inline_style('wp-ip-translator-switcher', $custom_css);

        // 2. 引入切换器行为 JS
        wp_enqueue_script(
            'wp-ip-translator-switcher',
            $plugin_url . 'assets/js/switcher.js',
            [],
            $version,
            true
        );

        // 3. 引入 Google 翻译客户端加载脚本
        wp_enqueue_script(
            'wp-ip-translator-google',
            $plugin_url . 'assets/js/google-translate-loader.js',
            ['wp-ip-translator-switcher'],
            $version,
            true
        );

        // 预判当前语言与 IP
        $current_lang = $this->get_current_active_language();
        $active_languages = $this->get_active_languages();
        $visitor_country = !empty($options['enable_auto_ip']) ? $this->geo->detect_visitor_country() : '';

        wp_localize_script('wp-ip-translator-switcher', 'wpTranslatorData', [
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('wp_translator_nonce'),
            'sourceLang'     => (string) $options['source_language'],
            'currentLang'    => $current_lang,
            'enableAutoIp'   => !empty($options['enable_auto_ip']),
            'rememberDays'   => absint($options['remember_days']),
            'availableLangs' => (array) $options['target_languages'],
            'languagesPool'  => $active_languages,
            'panelTitles'    => WP_Translator_Settings::get_panel_titles(),
            'barLabels'      => WP_Translator_Settings::get_bar_labels(),
            'showFlag'       => !empty($options['show_flag']),
            'visitorCountry' => $visitor_country,
        ]);
    }

    /**
     * 判定当前生效的语言
     */
    public function get_current_active_language(): string
    {
        $options = $this->settings->get_options();
        $source_lang = (string) $options['source_language'];
        $target_languages = (array) $options['target_languages'];

        // 1. 如果用户手动切换过 (检查 Cookie)
        if (!empty($_COOKIE['wp_translator_manual_lang']) && is_string($_COOKIE['wp_translator_manual_lang'])) {
            $cookie_lang = sanitize_text_field((string) wp_unslash($_COOKIE['wp_translator_manual_lang']));
            if (in_array($cookie_lang, $target_languages, true)) {
                return $cookie_lang;
            }
        }

        // 2. 如果开启 IP 自动匹配，检测访客 IP 对应语言
        if (!empty($options['enable_auto_ip'])) {
            $country = $this->geo->detect_visitor_country();
            if ($country !== '') {
                $matched_lang = $this->geo->get_language_by_country($country, $target_languages, $source_lang);
                if ($matched_lang !== '') {
                    return $matched_lang;
                }
            }
        }

        return $source_lang;
    }

    /**
     * 获取经过过滤的激活语言列表
     *
     * @return array<string, array{name: string, native: string, flag: string}>
     */
    public function get_active_languages(): array
    {
        $options = $this->settings->get_options();
        $pool = WP_Translator_Settings::$languages_pool;
        $targets = (array) $options['target_languages'];

        $languages = [];
        foreach ($targets as $code) {
            if (is_string($code) && isset($pool[$code])) {
                $languages[$code] = $pool[$code];
            }
        }

        // 允许自建主题通过 Filter 动态过滤或重排序
        $filtered = apply_filters('wp_ip_translator_languages', $languages);

        return is_array($filtered) ? $filtered : $languages;
    }

    /**
     * 定位模板文件（优先检索自建主题目录）
     */
    public function locate_template(string $template_name): string
    {
        $safe_name = sanitize_key($template_name);
        if (!in_array($safe_name, ['floating', 'dropdown', 'bar'], true)) {
            $safe_name = 'floating';
        }

        $filename = 'switcher-' . $safe_name . '.php';

        // 1. 查找子主题/父主题的 wp-ip-translator/ 目录
        $theme_file = locate_template([
            'wp-ip-translator/' . $filename,
            $filename,
        ]);

        if (is_string($theme_file) && $theme_file !== '') {
            return $theme_file;
        }

        // 2. 回退到插件自带的 templates/ 目录
        $plugin_file = dirname(__DIR__) . '/templates/' . $filename;
        if (file_exists($plugin_file)) {
            return $plugin_file;
        }

        return dirname(__DIR__) . '/templates/switcher-floating.php';
    }

    /**
     * 核心渲染函数
     *
     * @param array<string, mixed> $args
     */
    public function render_switcher(array $args = []): string
    {
        $options = $this->settings->get_options();
        $template = !empty($args['template']) ? sanitize_key((string) $args['template']) : (string) $options['switcher_template'];
        $position = !empty($args['position']) ? sanitize_key((string) $args['position']) : (string) $options['floating_position'];
        $custom_class = !empty($args['class']) ? sanitize_text_field((string) $args['class']) : '';

        $languages = $this->get_active_languages();
        $current_lang = $this->get_current_active_language();
        $show_flag = !empty($options['show_flag']);
        $all_pool = WP_Translator_Settings::$languages_pool;
        $panel_title = WP_Translator_Settings::get_panel_title($current_lang);
        $bar_label = WP_Translator_Settings::get_bar_label($current_lang);

        $template_file = $this->locate_template($template);

        ob_start();
        include $template_file;
        $output = ob_get_clean();

        return is_string($output) ? $output : '';
    }

    /**
     * 自动挂载到 wp_footer（若是 auto 模式且为全站浮动/Bar）
     */
    public function auto_render_switcher(): void
    {
        $options = $this->settings->get_options();
        if (($options['placement_mode'] ?? 'auto') === 'auto') {
            echo $this->render_switcher([
                'template' => (string) $options['switcher_template'],
                'position' => (string) $options['floating_position'],
            ]);
        }

        // 隐式注入 Google 翻译隐藏承载容器
        echo '<div id="google_translate_element" style="display:none !important; visibility:hidden !important; position:absolute; left:-9999px;"></div>';
    }

    /**
     * 短代码输出支持 [wp_translator_switcher]
     */
    public function shortcode_switcher(mixed $atts = []): string
    {
        $normalized_atts = is_array($atts) ? $atts : [];
        $args = shortcode_atts([
            'template' => '',
            'position' => '',
            'class'    => '',
        ], $normalized_atts, 'wp_translator_switcher');

        return $this->render_switcher($args);
    }

    /**
     * 追加到 WordPress 原生导航菜单
     */
    public function filter_nav_menu_items(string $items, mixed $args): string
    {
        static $appended_to_first = false;

        $options = $this->settings->get_options();
        if (empty($options['append_to_menu'])) {
            return $items;
        }

        $target_menu_id = absint($options['menu_id'] ?? 0);
        if ($target_menu_id > 0) {
            $current_menu_id = 0;
            if (is_object($args) && isset($args->menu)) {
                $menu_obj = wp_get_nav_menu_object($args->menu);
                if ($menu_obj instanceof WP_Term) {
                    $current_menu_id = (int) $menu_obj->term_id;
                } elseif (is_numeric($args->menu)) {
                    $current_menu_id = (int) $args->menu;
                }
            }

            if ($current_menu_id !== $target_menu_id) {
                return $items;
            }
        } else {
            if ($appended_to_first) {
                return $items;
            }
            $appended_to_first = true;
        }

        $dropdown_html = $this->render_switcher([
            'template' => 'dropdown',
            'class'    => 'wpit-menu-item-switcher',
        ]);

        return $items . '<li class="menu-item menu-item-wpit-translator">' . $dropdown_html . '</li>';
    }
}
