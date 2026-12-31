<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_hiveforum\local;

/**
 * Safe conversion of messages to HTML.
 *
 * One message must never break a page for everybody. Some texts exhaust the memory of the Markdown
 * converter, which cannot be caught: they are detected before the conversion, when saving and displaying.
 *
 * @package    mod_hiveforum
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content {
    /** @var int Maximum number of quotes, lists or tags nested in each other. */
    public const MAX_DEPTH = 50;

    /** @var string[] Elements without closing tag. */
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /**
     * Is this a text format Moodle can display?
     *
     * @param int $format
     * @return bool
     */
    private static function is_known_format(int $format): bool {
        return in_array($format, array_map('intval', [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN]), true);
    }

    /**
     * Are there too many quotes, lists or tags inside each other?
     *
     * @param string $message
     * @param int $format
     * @return bool
     */
    public static function is_too_nested(string $message, int $format): bool {
        if ($format === (int) FORMAT_PLAIN) {
            return false;
        }
        if ($format === (int) FORMAT_MARKDOWN) {
            $message = str_replace(["\r\n", "\r"], "\n", $message);
            // Fenced code blocks are not interpreted by the converter.
            $message = preg_replace('/^(`{3,}|~{3,})[ \t]*[\w.+-]*[ \t]*\n(?:(?!\1[ \t]*$).*+\n)*+\1[ \t]*$/m', '', $message)
                ?? $message;
            preg_match_all('/^(?:[ \t]*+(?:>|(?:[-+*]|\d{1,9}[.)])(?=[ \t])))++/m', $message, $prefixes);
            // Lists are also nested by indenting their items further on each line.
            $indents = [];
            foreach ($prefixes[0] as $prefix) {
                if (!str_ends_with($prefix, '>')) {
                    $indent = strlen(rtrim($prefix, '0123456789.)-+*'));
                    while ($indents && end($indents) >= $indent) {
                        array_pop($indents);
                    }
                    $indents[] = $indent;
                }
                if (preg_match_all('/>|[-+*.)]/', $prefix) + max(0, count($indents) - 1) > self::MAX_DEPTH) {
                    return true;
                }
            }
        }

        preg_match_all('~<(/?)([a-z][a-z0-9-]*+)(?=[\s/<>]|$)([^<>]*)~i', $message, $tags, PREG_SET_ORDER);
        $open = [];
        $depth = 0;
        foreach ($tags as [, $closing, $name, $attributes]) {
            $name = strtolower($name);
            if ($closing !== '') {
                if (!empty($open[$name])) {
                    $open[$name]--;
                    $depth--;
                }
            } else if (!in_array($name, self::VOID_ELEMENTS, true) && !str_ends_with($attributes, '/')) {
                $open[$name] = ($open[$name] ?? 0) + 1;
                if (++$depth > self::MAX_DEPTH) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * format_text() for a stored message.
     *
     * @param string $message
     * @param int $format
     * @param array $options options of format_text()
     * @return string|null HTML, null when the message cannot be displayed
     */
    public static function to_html(string $message, int $format, array $options): ?string {
        if (!self::is_known_format($format) || self::is_too_nested($message, $format)) {
            return null;
        }
        try {
            return format_text($message, $format, $options);
        } catch (\Throwable $e) {
            debugging('mod_hiveforum: unreadable message: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Why a message cannot be saved.
     *
     * @param string $message
     * @param int $format
     * @param \context $context
     * @return string language string identifier, empty when the message can be saved
     */
    public static function get_error(string $message, int $format, \context $context): string {
        if (!self::is_known_format($format)) {
            return 'errormessageformat';
        }
        if (self::is_too_nested($message, $format)) {
            return 'errormessagenesting';
        }
        // Tried before saving: a failure only affects the author.
        return self::to_html($message, $format, ['context' => $context, 'filter' => false]) === null
            ? 'errormessageunreadable' : '';
    }

    /**
     * Throw when a message cannot be saved.
     *
     * @param string $message
     * @param int $format
     * @param \context $context
     */
    public static function require_displayable(string $message, int $format, \context $context): void {
        $error = self::get_error($message, $format, $context);
        if ($error !== '') {
            throw new \moodle_exception($error, 'hiveforum', '', self::MAX_DEPTH);
        }
    }
}
