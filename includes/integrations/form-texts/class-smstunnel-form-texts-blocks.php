<?php
/**
 * SMSTunnel form texts: forms that are a block in a page (Spectra, Otter Blocks).
 *
 * Such a form has no post of its own: it lives in the content of a page, a post or a synced pattern, and its block
 * carries an ID of its own, which the plugin sends with each submission. That ID is the form's key here. The forms
 * are found by looking for the block in the content of the site's posts; a form in a theme template or a widget is
 * not listed.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the forms of one block type in the content of the site.
 */
final class SMSTunnel_Form_Texts_Blocks {

    /**
     * Most posts looked at for one block type.
     */
    const MAX_POSTS = 500;

    /**
     * Forms found in this request, by block type.
     *
     * @var array<string, array<string, object>>
     */
    private static $found = array();

    /**
     * The forms of one block type: key => object with ID (the key), post_title (for the list), post_id and block.
     *
     * @param string $block_name Block name, e.g. "uagb/forms".
     * @param string $id_attr    Attribute of the block that holds its ID.
     * @param bool   $trashed    Whether forms in a page in the trash count.
     * @return array<string, object>
     */
    public static function forms($block_name, $id_attr, $trashed = false) {
        $cache = $block_name . '|' . ($trashed ? 1 : 0);

        if (isset(self::$found[$cache])) {
            return self::$found[$cache];
        }

        $statuses = array('publish', 'draft', 'pending', 'private', 'future');
        if ($trashed) {
            $statuses[] = 'trash';
        }

        $types   = array_values(array_diff(get_post_types(array('public' => true)), array('attachment')));
        $types[] = 'wp_block';

        $query = new WP_Query(array(
            'post_type'              => $types,
            'post_status'            => $statuses,
            's'                      => '<!-- wp:' . $block_name . ' ',
            'sentence'               => true,
            'search_columns'         => array('post_content'),
            'posts_per_page'         => self::MAX_POSTS,
            'orderby'                => 'title',
            'order'                  => 'ASC',
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ));

        $forms = array();

        foreach ($query->posts as $post) {
            $blocks = array();
            self::collect(parse_blocks((string) $post->post_content), $block_name, $blocks);

            $title = SMSTunnel_Form_Texts::plain((string) $post->post_title);
            $title = '' !== $title ? $title : '#' . $post->ID;

            foreach ($blocks as $index => $block) {
                $key = isset($block['attrs'][$id_attr]) && is_string($block['attrs'][$id_attr]) ? $block['attrs'][$id_attr] : '';

                // A block without its ID (never saved by its own editor) can't be told apart; the first copy counts.
                if (1 !== preg_match('/^[A-Za-z0-9_-]{1,80}$/', $key) || isset($forms[$key])) {
                    continue;
                }

                $forms[$key] = (object) array(
                    'ID'         => $key,
                    /* translators: 1: title of the page, 2: number of the form in that page */
                    'post_title' => count($blocks) > 1 ? sprintf(__('%1$s, form %2$d', 'smstunnel'), $title, $index + 1) : $title,
                    'post_id'    => (int) $post->ID,
                    'block'      => $block,
                );
            }
        }

        self::$found[$cache] = $forms;

        return $forms;
    }

    /**
     * The blocks of one type, also inside other blocks, in the order of the page.
     *
     * @param array[]  $blocks     Parsed blocks.
     * @param string   $block_name Block name.
     * @param array[]  $found      Found blocks, added to.
     */
    private static function collect($blocks, $block_name, &$found) {
        foreach ((array) $blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            if (isset($block['blockName']) && $block_name === $block['blockName']) {
                $found[] = $block;
                continue;
            }
            if (!empty($block['innerBlocks'])) {
                self::collect($block['innerBlocks'], $block_name, $found);
            }
        }
    }

    /**
     * The blocks inside a block, at any depth, in order (not looking into the blocks named in $skip).
     *
     * @param array    $block Parsed block.
     * @param string[] $skip  Block names whose inner blocks are not fields of this form.
     * @return array[]
     */
    public static function inner($block, $skip = array()) {
        $out = array();

        foreach (isset($block['innerBlocks']) ? (array) $block['innerBlocks'] : array() as $inner) {
            if (!is_array($inner) || empty($inner['blockName'])) {
                continue;
            }
            $out[] = $inner;
            if (!in_array($inner['blockName'], $skip, true)) {
                $out = array_merge($out, self::inner($inner, $skip));
            }
        }

        return $out;
    }

    /**
     * A key made of a label, for a plugin that tells the answers apart only by their labels: lowercase words with
     * dashes, as in {field:full-name}. A label in letters that don't make such a key gets a short code of its own.
     *
     * @param string $label Label.
     * @return string
     */
    public static function label_key($label) {
        $label = SMSTunnel_Form_Texts::plain((string) $label);
        $key   = sanitize_title_with_dashes(remove_accents($label), '', 'save');

        if ('' === $key || 1 !== preg_match('/^[a-z0-9_-]{1,60}$/', $key)) {
            $key = 'field-' . substr(md5($label), 0, 8);
        }

        return $key;
    }

    /**
     * Keys for labels in the order of the form; a label used twice gets -2, -3.
     *
     * @param string[] $labels Labels, in order.
     * @return string[] Keys, in the same order.
     */
    public static function label_keys($labels) {
        $keys = array();
        $seen = array();

        foreach ($labels as $index => $label) {
            $key = self::label_key($label);
            $seen[$key] = isset($seen[$key]) ? $seen[$key] + 1 : 1;

            $keys[$index] = $seen[$key] > 1 ? $key . '-' . $seen[$key] : $key;
        }

        return $keys;
    }
}
