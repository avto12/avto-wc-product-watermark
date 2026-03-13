<?php
/**
 * Plugin Name: Avto WC Product Watermark
 * Description: Lightweight watermark plugin for WooCommerce product featured and gallery images.
 * Version: 1.0.0
 * Author: Avto
 * Text Domain: avto-wc-product-watermark
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Avto_WC_Product_Watermark')) {

    class Avto_WC_Product_Watermark {

        const OPTION_KEY = 'avto_wc_watermark_settings';
        const NONCE_APPLY = 'avto_wc_apply_watermark';
        const NONCE_RESTORE = 'avto_wc_restore_watermark';

        public function __construct() {
            add_action('admin_menu', [$this, 'admin_menu']);
            add_action('admin_init', [$this, 'register_settings']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);

            add_action('admin_post_avto_wc_apply_watermark', [$this, 'handle_apply_watermark']);
            add_action('admin_post_avto_wc_restore_watermark', [$this, 'handle_restore_watermark']);

            add_action('woocommerce_process_product_meta', [$this, 'watermark_product_images_after_save'], 999, 1);
            add_action('add_attachment', [$this, 'maybe_watermark_new_attachment']);
        }

        public function admin_menu() {
            add_submenu_page(
                'woocommerce',
                __('Product Watermark', 'avto-wc-product-watermark'),
                __('Product Watermark', 'avto-wc-product-watermark'),
                'manage_woocommerce',
                'avto-wc-product-watermark',
                [$this, 'settings_page']
            );
        }

        public function register_settings() {
            register_setting(
                'avto_wc_watermark_group',
                self::OPTION_KEY,
                [$this, 'sanitize_settings']
            );
        }

        public function enqueue_admin_assets($hook) {
            if ($hook !== 'woocommerce_page_avto-wc-product-watermark') {
                return;
            }

            wp_enqueue_media();

            wp_add_inline_script('jquery-core', "
                jQuery(function($){
                    let mediaFrame;

                    $(document).on('click', '#avto-watermark-image-upload', function(e){
                        e.preventDefault();

                        if (mediaFrame) {
                            mediaFrame.open();
                            return;
                        }

                        mediaFrame = wp.media({
                            title: 'Select watermark image',
                            button: { text: 'Use this image' },
                            multiple: false,
                            library: { type: 'image' }
                        });

                        mediaFrame.on('select', function(){
                            const attachment = mediaFrame.state().get('selection').first().toJSON();
                            $('#avto_wc_watermark_image_id').val(attachment.id);
                            $('#avto_wc_watermark_image_preview').html(
                                '<img src=\"' + attachment.url + '\" style=\"max-width:220px;height:auto;display:block;\">'
                            );
                        });

                        mediaFrame.open();
                    });

                    $(document).on('click', '#avto-watermark-image-remove', function(e){
                        e.preventDefault();
                        $('#avto_wc_watermark_image_id').val('');
                        $('#avto_wc_watermark_image_preview').html('');
                    });

                    function toggleSourceRows() {
                        const source = $('#avto_wc_source').val();

                        if (source === 'svg_code') {
                            $('.avto-source-image-row').hide();
                            $('.avto-source-svg-row').show();
                        } else {
                            $('.avto-source-image-row').show();
                            $('.avto-source-svg-row').hide();
                        }
                    }

                    toggleSourceRows();
                    $(document).on('change', '#avto_wc_source', toggleSourceRows);
                });
            ");
        }

        public function sanitize_settings($input) {
            $defaults = $this->get_default_settings();
            $output = [];

            $allowed_sources = ['image', 'svg_code'];
            $allowed_positions = [
                'top_left', 'top_center', 'top_right',
                'center_left', 'center', 'center_right',
                'bottom_left', 'bottom_center', 'bottom_right',
            ];

            $output['source'] = isset($input['source']) && in_array($input['source'], $allowed_sources, true)
                ? $input['source']
                : $defaults['source'];

            $output['position'] = isset($input['position']) && in_array($input['position'], $allowed_positions, true)
                ? $input['position']
                : $defaults['position'];

            $output['opacity'] = isset($input['opacity']) ? max(0, min(100, (int) $input['opacity'])) : $defaults['opacity'];
            $output['image_scale'] = isset($input['image_scale']) ? max(5, min(100, (int) $input['image_scale'])) : $defaults['image_scale'];
            $output['image_id'] = isset($input['image_id']) ? absint($input['image_id']) : 0;
            $output['svg_code'] = isset($input['svg_code']) ? $this->sanitize_svg_code($input['svg_code']) : '';

            return $output;
        }

        private function get_default_settings() {
            return [
                'source'      => 'image',
                'position'    => 'bottom_right',
                'opacity'     => 90,
                'image_scale' => 20,
                'image_id'    => 0,
                'svg_code'    => '',
            ];
        }

        private function get_settings() {
            return wp_parse_args(get_option(self::OPTION_KEY, []), $this->get_default_settings());
        }

        private function sanitize_svg_code($svg_code) {
            $svg_code = is_string($svg_code) ? trim($svg_code) : '';

            if ($svg_code === '') {
                return '';
            }

            $allowed_tags = [
                'svg' => [
                    'xmlns' => true,
                    'width' => true,
                    'height' => true,
                    'viewBox' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'preserveAspectRatio' => true,
                    'style' => true,
                    'class' => true,
                ],
                'g' => [
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'transform' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'path' => [
                    'd' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'transform' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'rect' => [
                    'x' => true,
                    'y' => true,
                    'width' => true,
                    'height' => true,
                    'rx' => true,
                    'ry' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'circle' => [
                    'cx' => true,
                    'cy' => true,
                    'r' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'ellipse' => [
                    'cx' => true,
                    'cy' => true,
                    'rx' => true,
                    'ry' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'line' => [
                    'x1' => true,
                    'y1' => true,
                    'x2' => true,
                    'y2' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'polyline' => [
                    'points' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
                'polygon' => [
                    'points' => true,
                    'fill' => true,
                    'stroke' => true,
                    'stroke-width' => true,
                    'opacity' => true,
                    'style' => true,
                    'class' => true,
                ],
            ];

            return wp_kses($svg_code, $allowed_tags);
        }

        public function settings_page() {
            if (!current_user_can('manage_woocommerce')) {
                return;
            }

            $settings = $this->get_settings();
            $preview_url = $settings['image_id'] ? wp_get_attachment_image_url($settings['image_id'], 'medium') : '';
            ?>
            <div class="wrap">
                <h1><?php esc_html_e('WooCommerce Product Watermark', 'avto-wc-product-watermark'); ?></h1>

                <?php if (isset($_GET['watermark_done'])) : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('Watermark applied successfully.', 'avto-wc-product-watermark'); ?></p>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['restore_done'])) : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('Original images restored successfully.', 'avto-wc-product-watermark'); ?></p>
                    </div>
                <?php endif; ?>

                <form method="post" action="options.php" style="max-width:900px;background:#fff;padding:24px;border:1px solid #ddd;margin-top:20px;">
                    <?php settings_fields('avto_wc_watermark_group'); ?>

                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">
                                <label for="avto_wc_source"><?php esc_html_e('Watermark Source', 'avto-wc-product-watermark'); ?></label>
                            </th>
                            <td>
                                <select id="avto_wc_source" name="<?php echo esc_attr(self::OPTION_KEY); ?>[source]">
                                    <option value="image" <?php selected($settings['source'], 'image'); ?>>Image / Logo</option>
                                    <option value="svg_code" <?php selected($settings['source'], 'svg_code'); ?>>SVG Code</option>
                                </select>
                            </td>
                        </tr>

                        <tr class="avto-source-image-row">
                            <th scope="row"><?php esc_html_e('Watermark Image', 'avto-wc-product-watermark'); ?></th>
                            <td>
                                <input
                                    type="hidden"
                                    id="avto_wc_watermark_image_id"
                                    name="<?php echo esc_attr(self::OPTION_KEY); ?>[image_id]"
                                    value="<?php echo esc_attr($settings['image_id']); ?>"
                                >

                                <button type="button" class="button" id="avto-watermark-image-upload">
                                    <?php esc_html_e('Select Image', 'avto-wc-product-watermark'); ?>
                                </button>

                                <button type="button" class="button" id="avto-watermark-image-remove">
                                    <?php esc_html_e('Remove', 'avto-wc-product-watermark'); ?>
                                </button>

                                <div id="avto_wc_watermark_image_preview" style="margin-top:15px;">
                                    <?php if ($preview_url) : ?>
                                        <img src="<?php echo esc_url($preview_url); ?>" style="max-width:220px;height:auto;display:block;">
                                    <?php endif; ?>
                                </div>

                                <p class="description" style="margin-top:10px;">
                                    <?php esc_html_e('Supported formats: JPG, JPEG, PNG, WEBP. PNG with transparent background works best.', 'avto-wc-product-watermark'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr class="avto-source-svg-row">
                            <th scope="row">
                                <label for="avto_wc_svg_code"><?php esc_html_e('SVG Code', 'avto-wc-product-watermark'); ?></label>
                            </th>
                            <td>
                                <textarea
                                    id="avto_wc_svg_code"
                                    name="<?php echo esc_attr(self::OPTION_KEY); ?>[svg_code]"
                                    rows="12"
                                    class="large-text code"
                                ><?php echo esc_textarea($settings['svg_code']); ?></textarea>

                                <p class="description">
                                    <?php esc_html_e('Paste full SVG markup here. Imagick is required to render SVG watermark.', 'avto-wc-product-watermark'); ?>
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="avto_wc_position"><?php esc_html_e('Position', 'avto-wc-product-watermark'); ?></label>
                            </th>
                            <td>
                                <select id="avto_wc_position" name="<?php echo esc_attr(self::OPTION_KEY); ?>[position]">
                                    <option value="top_left" <?php selected($settings['position'], 'top_left'); ?>>Top Left</option>
                                    <option value="top_center" <?php selected($settings['position'], 'top_center'); ?>>Top Center</option>
                                    <option value="top_right" <?php selected($settings['position'], 'top_right'); ?>>Top Right</option>
                                    <option value="center_left" <?php selected($settings['position'], 'center_left'); ?>>Center Left</option>
                                    <option value="center" <?php selected($settings['position'], 'center'); ?>>Center</option>
                                    <option value="center_right" <?php selected($settings['position'], 'center_right'); ?>>Center Right</option>
                                    <option value="bottom_left" <?php selected($settings['position'], 'bottom_left'); ?>>Bottom Left</option>
                                    <option value="bottom_center" <?php selected($settings['position'], 'bottom_center'); ?>>Bottom Center</option>
                                    <option value="bottom_right" <?php selected($settings['position'], 'bottom_right'); ?>>Bottom Right</option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="avto_wc_opacity"><?php esc_html_e('Opacity', 'avto-wc-product-watermark'); ?></label>
                            </th>
                            <td>
                                <input
                                    type="number"
                                    id="avto_wc_opacity"
                                    name="<?php echo esc_attr(self::OPTION_KEY); ?>[opacity]"
                                    value="<?php echo esc_attr($settings['opacity']); ?>"
                                    min="0"
                                    max="100"
                                />
                                <p class="description">0 - 100</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="avto_wc_image_scale"><?php esc_html_e('Watermark Size (%)', 'avto-wc-product-watermark'); ?></label>
                            </th>
                            <td>
                                <input
                                    type="number"
                                    id="avto_wc_image_scale"
                                    name="<?php echo esc_attr(self::OPTION_KEY); ?>[image_scale]"
                                    value="<?php echo esc_attr($settings['image_scale']); ?>"
                                    min="5"
                                    max="100"
                                />
                                <p class="description">Percent of the product image width.</p>
                            </td>
                        </tr>
                    </table>

                    <?php submit_button(__('Save Settings', 'avto-wc-product-watermark')); ?>
                </form>

                <div style="max-width:900px;background:#fff;padding:24px;border:1px solid #ddd;margin-top:20px;">
                    <h2><?php esc_html_e('Bulk Actions', 'avto-wc-product-watermark'); ?></h2>
                    <p><?php esc_html_e('Apply watermark to all existing WooCommerce product images.', 'avto-wc-product-watermark'); ?></p>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:10px;">
                        <input type="hidden" name="action" value="avto_wc_apply_watermark">
                        <?php wp_nonce_field(self::NONCE_APPLY); ?>
                        <?php submit_button(__('Apply Watermark to Existing Images', 'avto-wc-product-watermark'), 'primary', 'submit', false); ?>
                    </form>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                        <input type="hidden" name="action" value="avto_wc_restore_watermark">
                        <?php wp_nonce_field(self::NONCE_RESTORE); ?>
                        <?php submit_button(__('Restore Originals', 'avto-wc-product-watermark'), 'secondary', 'submit', false); ?>
                    </form>
                </div>
            </div>
            <?php
        }

        public function handle_apply_watermark() {
            if (!current_user_can('manage_woocommerce')) {
                wp_die(__('Unauthorized.', 'avto-wc-product-watermark'));
            }

            check_admin_referer(self::NONCE_APPLY);

            $product_ids = get_posts([
                'post_type'      => 'product',
                'post_status'    => ['publish', 'draft', 'pending', 'private'],
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ]);

            foreach ($product_ids as $product_id) {
                $this->process_product_images((int) $product_id);
            }

            wp_safe_redirect(add_query_arg('watermark_done', '1', admin_url('admin.php?page=avto-wc-product-watermark')));
            exit;
        }

        public function handle_restore_watermark() {
            if (!current_user_can('manage_woocommerce')) {
                wp_die(__('Unauthorized.', 'avto-wc-product-watermark'));
            }

            check_admin_referer(self::NONCE_RESTORE);

            $attachments = get_posts([
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => [
                    [
                        'key'     => '_avto_wc_original_file',
                        'compare' => 'EXISTS',
                    ],
                ],
            ]);

            foreach ($attachments as $attachment_id) {
                $this->restore_original_image((int) $attachment_id);
            }

            wp_safe_redirect(add_query_arg('restore_done', '1', admin_url('admin.php?page=avto-wc-product-watermark')));
            exit;
        }

        public function watermark_product_images_after_save($product_id) {
            if (!$product_id) {
                return;
            }

            $this->process_product_images((int) $product_id);
        }

        public function maybe_watermark_new_attachment($attachment_id) {
            $parent_id = wp_get_post_parent_id($attachment_id);

            if (!$parent_id || get_post_type($parent_id) !== 'product') {
                return;
            }

            $this->apply_watermark_to_attachment((int) $attachment_id);
        }

        private function process_product_images($product_id) {
            $attachment_ids = [];

            $featured_id = get_post_thumbnail_id($product_id);
            if ($featured_id) {
                $attachment_ids[] = (int) $featured_id;
            }

            if (function_exists('wc_get_product')) {
                $product = wc_get_product($product_id);

                if ($product) {
                    $gallery_ids = $product->get_gallery_image_ids();

                    if (!empty($gallery_ids)) {
                        $attachment_ids = array_merge($attachment_ids, array_map('intval', $gallery_ids));
                    }
                }
            }

            $attachment_ids = array_unique(array_filter($attachment_ids));

            foreach ($attachment_ids as $attachment_id) {
                $this->apply_watermark_to_attachment($attachment_id);
            }
        }

        private function apply_watermark_to_attachment($attachment_id) {
            $mime = get_post_mime_type($attachment_id);

            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return;
            }

            $file = get_attached_file($attachment_id);
            if (!$file || !file_exists($file)) {
                return;
            }

            $this->backup_original_if_needed($attachment_id, $file);
            $this->watermark_single_file($file);

            $metadata = wp_get_attachment_metadata($attachment_id);

            if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
                $base_dir = trailingslashit(dirname($file));

                foreach ($metadata['sizes'] as $size_data) {
                    if (empty($size_data['file'])) {
                        continue;
                    }

                    $size_file = $base_dir . $size_data['file'];

                    if (file_exists($size_file)) {
                        $this->watermark_single_file($size_file);
                    }
                }
            }
        }

        private function backup_original_if_needed($attachment_id, $original_file) {
            $backup_file = get_post_meta($attachment_id, '_avto_wc_original_file', true);

            if ($backup_file && file_exists($backup_file)) {
                return;
            }

            $pathinfo = pathinfo($original_file);
            $backup = $pathinfo['dirname'] . '/' . $pathinfo['filename'] . '-original.' . $pathinfo['extension'];

            if (!file_exists($backup)) {
                copy($original_file, $backup);
            }

            update_post_meta($attachment_id, '_avto_wc_original_file', $backup);
        }

        private function restore_original_image($attachment_id) {
            $current_file = get_attached_file($attachment_id);
            $backup_file  = get_post_meta($attachment_id, '_avto_wc_original_file', true);

            if (!$current_file || !$backup_file || !file_exists($backup_file)) {
                return;
            }

            copy($backup_file, $current_file);
            delete_post_meta($attachment_id, '_avto_wc_original_file');
        }

        private function watermark_single_file($file_path) {
            $settings = $this->get_settings();
            $image = $this->create_image_resource($file_path);

            if (!$image) {
                return;
            }

            $this->apply_graphic_watermark($image, $settings);
            $this->save_image_resource($image, $file_path);

            imagedestroy($image);
        }

        private function apply_graphic_watermark(&$base_image, $settings) {
            $watermark_image = null;
            $temp_png = '';

            if (($settings['source'] ?? 'image') === 'svg_code') {
                if (empty($settings['svg_code'])) {
                    return;
                }

                $temp_png = $this->create_temp_png_from_svg($settings['svg_code']);

                if (!$temp_png || !file_exists($temp_png)) {
                    return;
                }

                $watermark_image = $this->create_image_resource($temp_png);
            } else {
                $image_id = !empty($settings['image_id']) ? absint($settings['image_id']) : 0;

                if (!$image_id) {
                    return;
                }

                $watermark_path = get_attached_file($image_id);

                if (!$watermark_path || !file_exists($watermark_path)) {
                    return;
                }

                $watermark_image = $this->create_image_resource($watermark_path);
            }

            if (!$watermark_image) {
                if ($temp_png && file_exists($temp_png)) {
                    @unlink($temp_png);
                }
                return;
            }

            $base_w = imagesx($base_image);
            $base_h = imagesy($base_image);
            $wm_w   = imagesx($watermark_image);
            $wm_h   = imagesy($watermark_image);

            if ($wm_w <= 0 || $wm_h <= 0) {
                imagedestroy($watermark_image);
                if ($temp_png && file_exists($temp_png)) {
                    @unlink($temp_png);
                }
                return;
            }

            $target_w = max(20, (int) round($base_w * ((int) $settings['image_scale'] / 100)));
            $target_h = max(20, (int) round($target_w * ($wm_h / $wm_w)));

            $resized = imagecreatetruecolor($target_w, $target_h);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);

            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefilledrectangle($resized, 0, 0, $target_w, $target_h, $transparent);

            imagecopyresampled($resized, $watermark_image, 0, 0, 0, 0, $target_w, $target_h, $wm_w, $wm_h);

            [$dest_x, $dest_y] = $this->calculate_position(
                $settings['position'],
                $base_w,
                $base_h,
                $target_w,
                $target_h
            );

            imagealphablending($base_image, true);

            $opacity = max(0, min(100, (int) $settings['opacity']));
            $this->imagecopymerge_alpha($base_image, $resized, $dest_x, $dest_y, 0, 0, $target_w, $target_h, $opacity);

            imagedestroy($watermark_image);
            imagedestroy($resized);

            if ($temp_png && file_exists($temp_png)) {
                @unlink($temp_png);
            }
        }

        private function create_temp_png_from_svg($svg_code) {
            if (!class_exists('Imagick')) {
                return '';
            }

            try {
                $upload_dir = wp_upload_dir();
                $temp_dir = trailingslashit($upload_dir['basedir']) . 'avto-wc-watermark-temp/';

                if (!file_exists($temp_dir)) {
                    wp_mkdir_p($temp_dir);
                }

                $uid = wp_generate_password(12, false, false);
                $svg_file = $temp_dir . 'wm-' . $uid . '.svg';
                $png_file = $temp_dir . 'wm-' . $uid . '.png';

                file_put_contents($svg_file, $svg_code);

                $imagick = new Imagick();
                $imagick->setBackgroundColor(new ImagickPixel('transparent'));
                $imagick->readImage($svg_file);
                $imagick->setImageFormat('png32');
                $imagick->writeImage($png_file);
                $imagick->clear();
                $imagick->destroy();

                @unlink($svg_file);

                return file_exists($png_file) ? $png_file : '';
            } catch (Exception $e) {
                return '';
            }
        }

        private function imagecopymerge_alpha(&$dst_im, $src_im, $dst_x, $dst_y, $src_x, $src_y, $src_w, $src_h, $pct) {
            $pct = max(0, min(100, (int) $pct));

            for ($x = 0; $x < $src_w; $x++) {
                for ($y = 0; $y < $src_h; $y++) {
                    $rgba = imagecolorat($src_im, $src_x + $x, $src_y + $y);

                    $alpha = ($rgba & 0x7F000000) >> 24;
                    $red   = ($rgba >> 16) & 0xFF;
                    $green = ($rgba >> 8) & 0xFF;
                    $blue  = $rgba & 0xFF;

                    if ($alpha >= 127) {
                        continue;
                    }

                    $visible_alpha = (127 - $alpha) * ($pct / 100);
                    $final_alpha = 127 - $visible_alpha;
                    $final_alpha = max(0, min(127, (int) round($final_alpha)));

                    $color = imagecolorallocatealpha($dst_im, $red, $green, $blue, $final_alpha);
                    imagesetpixel($dst_im, $dst_x + $x, $dst_y + $y, $color);
                }
            }
        }

        private function calculate_position($position, $img_w, $img_h, $item_w, $item_h) {
            $padding = 20;

            switch ($position) {
                case 'top_left':
                    return [$padding, $padding];

                case 'top_center':
                    return [max($padding, (int) (($img_w - $item_w) / 2)), $padding];

                case 'top_right':
                    return [max($padding, $img_w - $item_w - $padding), $padding];

                case 'center_left':
                    return [$padding, (int) (($img_h - $item_h) / 2)];

                case 'center':
                    return [(int) (($img_w - $item_w) / 2), (int) (($img_h - $item_h) / 2)];

                case 'center_right':
                    return [max($padding, $img_w - $item_w - $padding), (int) (($img_h - $item_h) / 2)];

                case 'bottom_left':
                    return [$padding, max($padding, $img_h - $item_h - $padding)];

                case 'bottom_center':
                    return [
                        max($padding, (int) (($img_w - $item_w) / 2)),
                        max($padding, $img_h - $item_h - $padding)
                    ];

                case 'bottom_right':
                default:
                    return [
                        max($padding, $img_w - $item_w - $padding),
                        max($padding, $img_h - $item_h - $padding)
                    ];
            }
        }

        private function create_image_resource($file_path) {
            $mime = wp_check_filetype($file_path);
            $type = $mime['type'] ?? '';

            switch ($type) {
                case 'image/jpeg':
                    return imagecreatefromjpeg($file_path);

                case 'image/png':
                    $img = imagecreatefrompng($file_path);
                    imagealphablending($img, true);
                    imagesavealpha($img, true);
                    return $img;

                case 'image/webp':
                    if (function_exists('imagecreatefromwebp')) {
                        $img = imagecreatefromwebp($file_path);
                        imagealphablending($img, true);
                        imagesavealpha($img, true);
                        return $img;
                    }
                    return false;

                default:
                    return false;
            }
        }

        private function save_image_resource($image, $file_path) {
            $mime = wp_check_filetype($file_path);
            $type = $mime['type'] ?? '';

            switch ($type) {
                case 'image/jpeg':
                    imagejpeg($image, $file_path, 90);
                    break;

                case 'image/png':
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                    imagepng($image, $file_path);
                    break;

                case 'image/webp':
                    if (function_exists('imagewebp')) {
                        imagewebp($image, $file_path, 90);
                    }
                    break;
            }
        }
    }

    new Avto_WC_Product_Watermark();
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'avto_wc_watermark_settings_link');

function avto_wc_watermark_settings_link($links) {
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=avto-wc-product-watermark')) . '">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}