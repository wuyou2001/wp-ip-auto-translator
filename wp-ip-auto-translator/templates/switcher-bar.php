<?php

declare(strict_types=1);

/**
 * 模版 3: 悬浮横条栏 (Bar)
 * 页面底部或顶部的全宽/悬浮胶囊横条，极其适合移动端和自建主题底部导航
 * 可在自建主题目录 wp-content/themes/{theme}/wp-ip-translator/switcher-bar.php 中覆盖重写
 */

if (!defined('ABSPATH')) {
    exit;
}

$wrapper_class = 'wpit-bar-wrapper wpit-pos-' . esc_attr($position) . ' notranslate';
if (!empty($custom_class)) {
    $wrapper_class .= ' ' . esc_attr($custom_class);
}

$resolved_bar_label = isset($bar_label) && is_string($bar_label) && $bar_label !== ''
    ? $bar_label
    : 'Language:';
?>

<div class="<?php echo esc_attr($wrapper_class); ?>" id="wpit-bar-switcher" data-wpit-container translate="no">
    <div class="wpit-bar-container">
        <div class="wpit-bar-label notranslate" translate="no">
            <span class="wpit-bar-icon">🌐</span>
            <span class="wpit-bar-text notranslate" translate="no"><?php echo esc_html($resolved_bar_label); ?></span>
        </div>
        <div class="wpit-bar-scroll">
            <div class="wpit-bar-items">
                <?php foreach ($languages as $code => $info) : ?>
                    <?php $is_active = ($code === $current_lang); ?>
                    <a href="javascript:void(0);" class="wpit-bar-item wpit-lang-choice notranslate <?php echo $is_active ? 'active' : ''; ?>" data-lang="<?php echo esc_attr($code); ?>" title="<?php echo esc_attr($info['name']); ?>" translate="no">
                        <?php if ($show_flag) : ?>
                            <span class="wpit-bar-flag"><?php echo esc_html($info['flag']); ?></span>
                        <?php endif; ?>
                        <span class="wpit-bar-name notranslate" translate="no"><?php echo esc_html($info['native']); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
