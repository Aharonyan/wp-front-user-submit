<?php

/**
 * Post content as EditorJS data, keeping what EditorJS cannot edit
 *
 * Posts created outside the plugin (wp-admin, imports, other plugins) have no
 * EditorJS data. Simple paragraphs, headings and lists become EditorJS blocks.
 * Everything else (images, galleries, columns, embeds, shortcodes, blocks of
 * other plugins, HTML) becomes a "WordPress block" card: the author can move
 * or delete it, and its original markup is saved back unchanged.
 *
 * @package BFE;
 */

namespace BFE\Field;

defined('ABSPATH') || exit;

class EditorJsBlocks
{
    /**
     * EditorJS block type of a kept WordPress block (src/js/inc/editorjs-wp-block.js)
     */
    const TYPE = 'wpBlock';

    /**
     * Heading levels of the EditorJS Header tool (src/js/inc/editor-js-logic.js)
     */
    const HEADING_LEVELS = [2, 3, 4];

    /**
     * Alignments of the AlignmentTool tune
     */
    const ALIGNMENTS = ['left', 'center', 'right'];

    /**
     * Inline tags the EditorJS text tools keep (Bold, Italic, Link, Marker, Inline code).
     * Other tags would be stripped by the editor, so text with them is kept as a card.
     */
    const INLINE_TAGS = ['a', 'b', 'strong', 'i', 'em', 'br', 'code'];

    /**
     * Words of block text shown on a card
     */
    const PREVIEW_WORDS = 25;

    /**
     * Post content as EditorJS data
     *
     * @param string $content raw post content.
     * @param array  $field   EditorJS field settings (which tools are on).
     * @return array
     */
    public static function to_editor_data($content, array $field = [])
    {
        $content = (string) $content;

        if (has_blocks($content)) {
            $blocks = self::convert_parsed_blocks(parse_blocks($content), $field);
        } else {
            // the same paragraphs WordPress shows for a classic post
            $blocks = self::convert_html(shortcode_unautop(wpautop($content)), $field);
        }

        return [
            'time' => (int) round(microtime(true) * 1000),
            'blocks' => $blocks,
        ];
    }

    /**
     * Sign the cards the form shows for a post
     *
     * A card may only be saved back when the server showed it for this post and
     * the post content has not changed since: authors can move or delete cards,
     * never write their own markup into one.
     *
     * @param array  $data    EditorJS data.
     * @param int    $post_id
     * @param string $content raw post content the form was opened with.
     * @return array
     */
    public static function sign_cards(array $data, $post_id, $content)
    {
        if (empty($data['blocks']) || !is_array($data['blocks'])) {
            return $data;
        }

        $blocks = [];

        foreach ($data['blocks'] as $block) {
            $html = self::kept_block_html($block);

            if ($html !== '') {
                $block['data']['sig'] = self::card_signature($post_id, $html, $content);
            }

            $blocks[] = $block;
        }

        return array_merge($data, ['blocks' => $blocks]);
    }

    /**
     * Check the cards sent back by the form
     *
     * @param mixed  $blocks  EditorJS blocks from the browser.
     * @param int    $post_id
     * @param string $content raw post content before this save.
     * @return array|null blocks without signatures, null when a card was not shown for this content
     */
    public static function verify_cards($blocks, $post_id, $content)
    {
        $result = [];

        foreach ((array) $blocks as $block) {
            $html = self::kept_block_html($block);

            if ($html === '') {
                $result[] = $block;
                continue;
            }

            $signature = $block['data']['sig'] ?? '';

            if (!$post_id || !is_string($signature) || !hash_equals(self::card_signature($post_id, $html, $content), $signature)) {
                return null;
            }

            unset($block['data']['sig']);
            $result[] = $block;
        }

        return $result;
    }

    /**
     * @param int    $post_id
     * @param string $html    card markup.
     * @param string $content raw post content.
     * @return string
     */
    private static function card_signature($post_id, $html, $content)
    {
        return wp_hash(implode('|', ['fus_editorjs_card', (int) $post_id, md5((string) $html), md5((string) $content)]));
    }

    /**
     * Does WordPress' HTML filter for users without unfiltered_html remove tags from the markup
     *
     * Such a user saving the post would silently lose them (an iframe, a style tag).
     *
     * @param string $html
     * @return bool
     */
    public static function loses_tags_in_kses($html)
    {
        $count = function ($markup) {
            preg_match_all('/<([a-z][a-z0-9-]*)\b/i', (string) $markup, $found);
            return array_count_values(array_map('strtolower', $found[1]));
        };

        $before = $count($html);
        $after = $count(wp_kses_post($html));

        foreach ($before as $tag => $number) {
            if (($after[$tag] ?? 0) < $number) {
                return true;
            }
        }

        return false;
    }

    /**
     * Markup of a kept block, '' for other blocks
     *
     * @param mixed $block
     * @return string
     */
    public static function kept_block_html($block)
    {
        if (!is_array($block) || ($block['type'] ?? '') !== self::TYPE) {
            return '';
        }

        $html = $block['data']['html'] ?? '';

        return is_string($html) ? $html : '';
    }

    /**
     * @param array $parsed blocks from parse_blocks().
     * @param array $field
     * @return array
     */
    private static function convert_parsed_blocks(array $parsed, array $field)
    {
        $blocks = [];

        foreach ($parsed as $block) {
            if (empty($block['blockName'])) {
                // HTML between blocks: a Classic block or HTML written by older versions
                $blocks = array_merge($blocks, self::convert_html((string) ($block['innerHTML'] ?? ''), $field));
                continue;
            }

            $converted = self::convert_block($block, $field);
            $blocks[] = $converted !== null ? $converted : self::kept_block(serialize_block($block), self::block_title($block['blockName']));
        }

        return $blocks;
    }

    /**
     * EditorJS block for a Gutenberg block that EditorJS can edit without losing anything
     *
     * @param array $block parsed block.
     * @param array $field
     * @return array|null null when the block must be kept as it is
     */
    private static function convert_block(array $block, array $field)
    {
        if (!empty($block['innerBlocks']) && $block['blockName'] !== 'core/list') {
            return null;
        }

        $attrs = is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
        $html = (string) ($block['innerHTML'] ?? '');

        switch ($block['blockName']) {
            case 'core/paragraph':
                return self::paragraph_block($attrs, $html, $field);

            case 'core/heading':
                return self::tool_enabled($field, 'editor_header_plugin') ? self::heading_block($attrs, $html, $field) : null;

            case 'core/list':
                return self::tool_enabled($field, 'editor_list_plugin') ? self::list_block($block, $attrs, $field) : null;
        }

        return null;
    }

    /**
     * @param array  $attrs
     * @param string $html
     * @param array  $field
     * @return array|null
     */
    private static function paragraph_block(array $attrs, $html, array $field)
    {
        if (array_diff(array_keys($attrs), ['align'])) {
            return null;
        }

        if (!preg_match('#^\s*<p(?:\s+class="([^"]*)")?\s*>(.*)</p>\s*$#s', $html, $match)) {
            return null;
        }

        $alignment = self::alignment_from_classes($match[1], []);
        $text = self::editable_text($match[2], $field);

        if ($alignment === null || $text === null || (isset($attrs['align']) && $attrs['align'] !== $alignment)) {
            return null;
        }

        return self::text_block('paragraph', ['text' => $text], $alignment);
    }

    /**
     * @param array  $attrs
     * @param string $html
     * @param array  $field
     * @return array|null
     */
    private static function heading_block(array $attrs, $html, array $field)
    {
        if (array_diff(array_keys($attrs), ['level', 'textAlign'])) {
            return null;
        }

        if (!preg_match('#^\s*<h([1-6])(?:\s+class="([^"]*)")?\s*>(.*)</h\1>\s*$#s', $html, $match)) {
            return null;
        }

        $level = (int) $match[1];
        $alignment = self::alignment_from_classes($match[2], ['wp-block-heading']);
        $text = self::editable_text($match[3], $field);

        if (!in_array($level, self::HEADING_LEVELS, true) || $alignment === null || $text === null) {
            return null;
        }

        if ((isset($attrs['level']) && (int) $attrs['level'] !== $level) || (isset($attrs['textAlign']) && $attrs['textAlign'] !== $alignment)) {
            return null;
        }

        return self::text_block('header', ['text' => $text, 'level' => $level], $alignment);
    }

    /**
     * List of WordPress 6.1+ (list-item blocks) or an older list with plain items
     *
     * @param array $block
     * @param array $attrs
     * @param array $field
     * @return array|null
     */
    private static function list_block(array $block, array $attrs, array $field)
    {
        if (array_diff(array_keys($attrs), ['ordered'])) {
            return null;
        }

        $ordered = !empty($attrs['ordered']);
        $tag = $ordered ? 'ol' : 'ul';
        $items = empty($block['innerBlocks'])
            ? self::legacy_list_items((string) $block['innerHTML'], $tag, $field)
            : self::list_item_blocks($block, $tag, $field);

        if ($items === null) {
            return null;
        }

        return self::text_block('list', ['style' => $ordered ? 'ordered' : 'unordered', 'items' => $items]);
    }

    /**
     * @param array  $block core/list with core/list-item inner blocks.
     * @param string $tag   ul or ol.
     * @param array  $field
     * @return array|null
     */
    private static function list_item_blocks(array $block, $tag, array $field)
    {
        $outer = implode('', array_filter((array) $block['innerContent'], 'is_string'));

        if (!preg_match('#^\s*<' . $tag . '(?:\s+class="wp-block-list")?\s*>\s*</' . $tag . '>\s*$#', $outer)) {
            return null;
        }

        $items = [];

        foreach ($block['innerBlocks'] as $item) {
            if (($item['blockName'] ?? '') !== 'core/list-item' || !empty($item['attrs']) || !empty($item['innerBlocks'])) {
                return null;
            }

            if (!preg_match('#^\s*<li>(.*)</li>\s*$#s', (string) $item['innerHTML'], $match)) {
                return null;
            }

            $text = self::editable_text($match[1], $field);

            if ($text === null) {
                return null;
            }

            $items[] = $text;
        }

        return $items;
    }

    /**
     * Items of <ul><li>…</li></ul> written before list-item blocks (and by EditorJS)
     *
     * @param string $html
     * @param string $tag ul or ol.
     * @param array  $field
     * @return array|null
     */
    private static function legacy_list_items($html, $tag, array $field)
    {
        if (!preg_match('#^\s*<' . $tag . '(?:\s+class="wp-block-list")?\s*>(.*)</' . $tag . '>\s*$#s', $html, $match)) {
            return null;
        }

        if (!preg_match_all('#<li>(.*?)</li>#s', $match[1], $found)) {
            return null;
        }

        // nothing else between the items (no nested lists, no attributes)
        if (trim(str_replace($found[0], '', $match[1])) !== '') {
            return null;
        }

        $items = [];

        foreach ($found[1] as $item) {
            $text = self::editable_text($item, $field);

            if ($text === null) {
                return null;
            }

            $items[] = $text;
        }

        return $items;
    }

    /**
     * EditorJS blocks for plain HTML (classic posts, Classic blocks)
     *
     * Top level paragraphs, headings and lists become EditorJS blocks; every
     * other element (images, tables, iframes, shortcodes, comments) is kept.
     *
     * @param string $html
     * @param array  $field
     * @return array
     */
    private static function convert_html($html, array $field)
    {
        if (trim($html) === '') {
            return [];
        }

        $root = self::html_root($html);

        if (!$root) {
            return [self::kept_block(trim($html), __('HTML', 'front-editor'))];
        }

        $nodes = [];

        // a stray </div> closes the wrapper early: the nodes after it are part of the HTML too
        foreach ([$root->firstChild, $root->nextSibling] as $first) {
            for ($node = $first; $node; $node = $node->nextSibling) {
                $nodes[] = $node;
            }
        }

        $blocks = [];

        foreach (self::group_shortcode_nodes($nodes, $html) as $group) {
            $block = count($group) === 1
                ? self::convert_node($group[0], $field)
                : self::kept_block(trim(self::nodes_html($group)), __('Shortcode', 'front-editor'));

            if ($block !== null) {
                $blocks[] = $block;
            }
        }

        // never lose text: if the parsed parts do not hold all of it, keep the HTML as one card
        if (self::plain_text($html) !== self::plain_text(self::blocks_markup($blocks))) {
            return [self::kept_block(trim($html), __('HTML', 'front-editor'))];
        }

        return $blocks;
    }

    /**
     * Nodes in groups: an enclosing shortcode whose parts are separate nodes
     * ([caption]<img>Caption[/caption]) is one group, so it is one card
     * and its parts cannot be moved apart
     *
     * @param \DOMNode[] $nodes
     * @param string     $html
     * @return array<int, \DOMNode[]>
     */
    private static function group_shortcode_nodes(array $nodes, $html)
    {
        $singles = function (array $list) {
            return array_map(function ($node) {
                return [$node];
            }, $list);
        };

        if (strpos($html, '[/') === false || !preg_match_all('#\[/([\w-]+)\]#', $html, $found)) {
            return $singles($nodes);
        }

        $names = implode('|', array_map(function ($name) {
            return preg_quote($name, '#');
        }, array_unique($found[1])));
        // [name …] that is not self-closing [name … /]
        $opening = '#\[(?:' . $names . ')(?=[\s\]/])(?![^\]]*/\])#';
        $closing = '#\[/(?:' . $names . ')\]#';

        $groups = [];
        $group = [];
        $depth = 0;

        foreach ($nodes as $node) {
            $group[] = $node;
            $markup = (string) $node->ownerDocument->saveHTML($node);
            $depth += preg_match_all($opening, $markup) - preg_match_all($closing, $markup);

            if ($depth <= 0) {
                $groups[] = $group;
                $group = [];
                $depth = 0;
            }
        }

        // a shortcode that is not closed: no group
        return array_merge($groups, $singles($group));
    }

    /**
     * @param \DOMNode[] $nodes
     * @return string
     */
    private static function nodes_html(array $nodes)
    {
        return implode('', array_map(function ($node) {
            return (string) $node->ownerDocument->saveHTML($node);
        }, $nodes));
    }

    /**
     * Text of HTML without tags, entities and white space, to compare two versions
     *
     * @param string $html
     * @return string
     */
    private static function plain_text($html)
    {
        $text = html_entity_decode(wp_strip_all_tags((string) $html), ENT_QUOTES, 'UTF-8');

        return (string) preg_replace('/\s+/u', '', $text);
    }

    /**
     * Markup and text of EditorJS blocks made by this class
     *
     * @param array $blocks
     * @return string
     */
    private static function blocks_markup(array $blocks)
    {
        $parts = [];

        foreach ($blocks as $block) {
            $data = $block['data'];

            if ($block['type'] === self::TYPE) {
                $parts[] = $data['html'];
            } elseif ($block['type'] === 'list') {
                $parts[] = implode(' ', $data['items']);
            } else {
                $parts[] = $data['text'];
            }
        }

        return implode(' ', $parts);
    }

    /**
     * @param \DOMNode $node
     * @param array    $field
     * @return array|null null for empty text
     */
    private static function convert_node(\DOMNode $node, array $field)
    {
        $outer = (string) $node->ownerDocument->saveHTML($node);

        if ($node instanceof \DOMText) {
            if (trim($node->textContent) === '') {
                return null;
            }

            $text = self::editable_text(esc_html(trim($node->textContent)), $field);

            // trimmed, so the markup is the same after it is saved and read again
            return $text !== null ? self::text_block('paragraph', ['text' => $text]) : self::kept_block(trim($outer), __('HTML', 'front-editor'));
        }

        if (!$node instanceof \DOMElement) {
            return self::kept_block($outer, __('HTML', 'front-editor'));
        }

        $tag = strtolower($node->tagName);
        $block = null;

        if ($tag === 'p') {
            $block = self::paragraph_block([], $outer, $field);
        } elseif (preg_match('/^h[1-6]$/', $tag) && self::tool_enabled($field, 'editor_header_plugin')) {
            $block = self::heading_block([], $outer, $field);
        } elseif (($tag === 'ul' || $tag === 'ol') && self::tool_enabled($field, 'editor_list_plugin')) {
            $items = self::legacy_list_items($outer, $tag, $field);
            $block = $items !== null ? self::text_block('list', ['style' => $tag === 'ol' ? 'ordered' : 'unordered', 'items' => $items]) : null;
        }

        return $block !== null ? $block : self::kept_block($outer, self::html_title($tag));
    }

    /**
     * Element holding the parsed HTML fragment
     *
     * @param string $html
     * @return \DOMElement|null
     */
    private static function html_root($html)
    {
        if (!class_exists('DOMDocument')) {
            return null;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="utf-8" ?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return null;
        }

        foreach ($document->childNodes as $child) {
            if ($child instanceof \DOMElement && strtolower($child->tagName) === 'div') {
                return $child;
            }
        }

        return null;
    }

    /**
     * Text the EditorJS text tools keep as it is, or null
     *
     * @param string $html
     * @param array  $field EditorJS field settings.
     * @return string|null
     */
    private static function editable_text($html, array $field)
    {
        $html = (string) $html;

        // EditorJS saves [ as "[ " so shortcodes do not run: text with brackets
        // (a shortcode, also one not registered right now, or "Array[0]") is kept
        if (strpos($html, '[') !== false || strpos($html, ']') !== false) {
            return null;
        }

        if (strpos($html, '<') !== false && !self::has_only_inline_tags($html, $field)) {
            return null;
        }

        // EditorJS keeps <b> and <i>, not <strong> and <em>; they look the same
        return preg_replace(['#<(/?)strong>#', '#<(/?)em>#'], ['<$1b>', '<$1i>'], $html);
    }

    /**
     * Does the HTML use only inline tags EditorJS keeps, with the attributes it keeps
     *
     * The EditorJS link tool keeps only href, target="_blank" and rel="nofollow";
     * other values (rel="noopener", rel="sponsored") would be removed on save.
     *
     * @param string $html
     * @param array  $field EditorJS field settings.
     * @return bool
     */
    private static function has_only_inline_tags($html, array $field)
    {
        if (strpos($html, '<!--') !== false) {
            return false;
        }

        $root = self::html_root($html);

        // a stray closing tag left nodes outside the wrapper
        if (!$root || $root->nextSibling) {
            return false;
        }

        $tags = self::INLINE_TAGS;

        if (!self::tool_enabled($field, 'editor_inlineCode_plugin')) {
            $tags = array_diff($tags, ['code']);
        }

        foreach ($root->getElementsByTagName('*') as $element) {
            $tag = strtolower($element->tagName);

            if (!in_array($tag, $tags, true)) {
                return false;
            }

            foreach ($element->attributes as $attribute) {
                if (!self::is_kept_attribute($tag, $attribute->name, $attribute->value)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param string $tag
     * @param string $name
     * @param string $value
     * @return bool
     */
    private static function is_kept_attribute($tag, $name, $value)
    {
        if ($tag !== 'a') {
            return false;
        }

        return $name === 'href'
            || ($name === 'target' && $value === '_blank')
            || ($name === 'rel' && $value === 'nofollow');
    }

    /**
     * Does the text contain a registered shortcode
     *
     * @param string $text
     * @return bool
     */
    private static function has_shortcode($text)
    {
        global $shortcode_tags;

        if (strpos($text, '[') === false || empty($shortcode_tags)) {
            return false;
        }

        return (bool) preg_match('/' . get_shortcode_regex() . '/', $text);
    }

    /**
     * Alignment from a class attribute
     *
     * @param string $classes
     * @param array  $allowed other classes that may be there.
     * @return string|null '' without alignment, null when there are unknown classes
     */
    private static function alignment_from_classes($classes, array $allowed)
    {
        $alignment = '';

        foreach (preg_split('/\s+/', trim((string) $classes), -1, PREG_SPLIT_NO_EMPTY) as $class) {
            if (in_array($class, $allowed, true)) {
                continue;
            }

            if (preg_match('/^has-text-align-(left|center|right)$/', $class, $match)) {
                $alignment = $match[1];
                continue;
            }

            return null;
        }

        return $alignment;
    }

    /**
     * Is an EditorJS tool on for the field (on when the setting is missing)
     *
     * @param array  $field
     * @param string $setting
     * @return bool
     */
    private static function tool_enabled(array $field, $setting)
    {
        if (!array_key_exists($setting, $field)) {
            return true;
        }

        $value = $field[$setting];

        return $value === true || $value === 1 || in_array($value, ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * @param string $type
     * @param array  $data
     * @param string $alignment
     * @return array
     */
    private static function text_block($type, array $data, $alignment = '')
    {
        $block = ['type' => $type, 'data' => $data];

        if (in_array($alignment, self::ALIGNMENTS, true)) {
            $block['tunes'] = ['AlignmentTool' => ['alignment' => $alignment]];
        }

        return $block;
    }

    /**
     * Card for markup EditorJS cannot edit
     *
     * @param string $html  markup saved back unchanged.
     * @param string $title shown on the card.
     * @return array
     */
    private static function kept_block($html, $title)
    {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes($html))));

        if ($text === '' && self::has_shortcode($html)) {
            $text = trim(wp_strip_all_tags($html));
        }

        $data = [
            'html' => $html,
            'title' => $title,
            'text' => wp_trim_words($text, self::PREVIEW_WORDS),
            'url' => '',
        ];

        if (preg_match('/<img\b[^>]*\bsrc="([^"]+)"/i', $html, $match)) {
            $data['url'] = esc_url_raw(html_entity_decode($match[1]), ['http', 'https']);
        }

        return ['type' => self::TYPE, 'data' => $data];
    }

    /**
     * Name of a block type for the card
     *
     * @param string $block_name
     * @return string
     */
    private static function block_title($block_name)
    {
        $type = \WP_Block_Type_Registry::get_instance()->get_registered($block_name);

        if ($type && !empty($type->title)) {
            return (string) $type->title;
        }

        return (string) $block_name;
    }

    /**
     * Name of an HTML element for the card
     *
     * @param string $tag
     * @return string
     */
    private static function html_title($tag)
    {
        $titles = [
            'img' => __('Image', 'front-editor'),
            'figure' => __('Image', 'front-editor'),
            'table' => __('Table', 'front-editor'),
            'blockquote' => __('Quote', 'front-editor'),
            'iframe' => __('Embed', 'front-editor'),
            'pre' => __('Code', 'front-editor'),
        ];

        return $titles[$tag] ?? __('HTML', 'front-editor');
    }
}
