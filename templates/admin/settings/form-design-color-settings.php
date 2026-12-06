<?php
$settings = [];
if (isset($form_settings['design'])) {
    $settings = $form_settings['design'];
}

$buttons = [];

if (isset($settings['buttons'])) {
    $buttons = $settings['buttons'];
}

$button_background = isset($buttons['background']) ? $buttons['background'] : '#6161ff';
$button_color = isset($buttons['color']) ? $buttons['color'] : '#ffffff';
$button_border = isset($buttons['border']) ? $buttons['border'] : '#6161ff';
$button_radius = isset($buttons['border-radius']) ? $buttons['border-radius'] : 5;

?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/mdbassit/Coloris@latest/dist/coloris.min.css"/>
<script src="https://cdn.jsdelivr.net/gh/mdbassit/Coloris@latest/dist/coloris.min.js"></script>

<tbody id="show-design-colors">
    <th><?= __('Color Settings', 'front-editor') ?></th>
    <tr class="setting">
        <th><?= __('Buttons background color', 'front-editor') ?></th>
        <td>
            <input  data-coloris type="text" name="settings[design][buttons][background]" value="<?= esc_attr($button_background) ?>" />
        </td>
    </tr>
    <tr class="setting">
        <th><?= __('Buttons text color', 'front-editor') ?></th>
        <td>
            <input  data-coloris type="text" name="settings[design][buttons][color]" value="<?= esc_attr($button_color) ?>" />
        </td>
    </tr>
    <tr class="setting">
        <th><?= __('Buttons border color', 'front-editor') ?></th>
        <td>
            <input  data-coloris type="text" name="settings[design][buttons][border]" value="<?= esc_attr($button_border) ?>" />
        </td>
    </tr>
    <tr class="setting">
        <th><?= __('Buttons border radius', 'front-editor') ?></th>
        <td>
            <input type="number" name="settings[design][buttons][border-radius]" value="<?= esc_attr($button_radius) ?>" />
            <p class="description"><?= esc_html__('5 keeps the rounding of the form design.', 'front-editor') ?></p>
        </td>
    </tr>
</tbody>