<?php

declare(strict_types=1);

/**
 * Plugin Name: WordPress 智能 IP 多语言自动翻译器
 * Plugin URI: https://github.com/wuyou2001/wp-ip-auto-translator
 * Description: 智能 IP 访客国家识别与全站自动/手动多语言翻译器。支持 Cloudflare CDN 与全球 GeoIP 探测、Google 免费网页翻译引擎、多套开箱即用现代模版、自定义外观样式，并深度支持自建主题与 WooCommerce。
 * Version: 1.0.6
 * Author: Wwnine
 * Author URI: https://github.com/wuyou2001
 * Text Domain: wp-ip-auto-translator
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 单点真实源：动态读取主插件文件头部的 Version 声明。
 */
function wp_ip_auto_translator_get_version(): string
{
    static $version = null;

    if ($version === null) {
        $file_data = function_exists('get_file_data')
            ? get_file_data(__FILE__, ['Version' => 'Version'])
            : [];
        $version = !empty($file_data['Version']) ? trim((string) $file_data['Version']) : '1.0.0';
    }

    return $version;
}

// 自动静默更新器集成
if (is_admin()) {
    require_once __DIR__ . '/includes/class-github-updater.php';
    new WP_GitHub_Plugin_Updater(__FILE__, '', 'wuyou2001/wp-ip-auto-translator');
}

// 加载核心组件类
require_once __DIR__ . '/includes/class-translator-geo.php';
require_once __DIR__ . '/includes/class-translator-settings.php';
require_once __DIR__ . '/includes/class-translator-frontend.php';

/**
 * 插件主调度单例
 */
final class WP_IP_Auto_Translator
{
    private static ?self $instance = null;

    public readonly WP_Translator_Geo $geo;
    public readonly WP_Translator_Settings $settings;
    public readonly WP_Translator_Frontend $frontend;

    public static function get_instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        $this->geo = new WP_Translator_Geo();
        $this->settings = new WP_Translator_Settings();
        $this->frontend = new WP_Translator_Frontend($this->geo, $this->settings);
    }
}

/**
 * 获取主插件单例实例。
 */
function wp_ip_auto_translator(): WP_IP_Auto_Translator
{
    return WP_IP_Auto_Translator::get_instance();
}
add_action('plugins_loaded', 'wp_ip_auto_translator');

/**
 * 自建主题开发友好函数：输出语言切换器 HTML
 *
 * @param mixed $args 覆盖参数 (如 template => 'dropdown' | 'floating' | 'bar')
 * @param bool  $echo 是否直接输出
 */
function wp_ip_translator_switcher(mixed $args = [], bool $echo = true): string
{
    $translator = WP_IP_Auto_Translator::get_instance();
    $normalized_args = is_array($args) ? $args : [];
    $html = $translator->frontend->render_switcher($normalized_args);

    if ($echo) {
        echo $html;
        return '';
    }

    return $html;
}

/**
 * 注册自建主题动作锚点: do_action('wp_ip_translator_switcher', $args);
 */
add_action('wp_ip_translator_switcher', 'wp_ip_translator_switcher', 10, 1);
