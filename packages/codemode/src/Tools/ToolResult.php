<?php

declare(strict_types=1);

namespace CodeMode\Tools;

use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Json;
use CodeMode\Profile;
use InvalidArgumentException;
use JsonException;

/**
 * Turns a tool result into the value that a program sees (SPEC.md rule 14.21).
 *
 * Structured content wins. Else the text of all text items, joined with
 * "\n". When the first non-space character is { or [ and the text is valid
 * JSON, the text is decoded with Json::decodeValue(). All other text stays a
 * string, also "42", "true" and "null". Image, audio and resource content
 * is ToolCallFailed.
 */
final class ToolResult
{
    private function __construct() {}

    /**
     * The value of an MCP tool result: ['content' => [...], 'structuredContent' => ..., 'isError' => bool].
     * A result with isError true is ToolCallFailed with its text.
     *
     * @param  array<string, mixed>  $result
     *
     * @throws ToolCallFailed
     */
    public static function value(string $tool, array $result): mixed
    {
        $content = is_array($result['content'] ?? null) ? array_values($result['content']) : [];

        if (($result['isError'] ?? false) === true) {
            throw new ToolCallFailed(self::errorText($tool, $content, $result['structuredContent'] ?? null));
        }

        if (array_key_exists('structuredContent', $result) && $result['structuredContent'] !== null) {
            return $result['structuredContent'];
        }

        return self::fromContent($tool, $content);
    }

    /**
     * The value of a list of content items, with no structured content.
     *
     * @param  list<mixed>  $content  items such as ['type' => 'text', 'text' => '...']
     *
     * @throws ToolCallFailed for image, audio or resource content
     */
    public static function fromContent(string $tool, array $content): mixed
    {
        $texts = [];

        foreach ($content as $item) {
            $type = is_array($item) ? (string) ($item['type'] ?? '') : '';

            if ($type !== 'text') {
                throw new ToolCallFailed(self::refusal($tool, $type === '' ? 'unknown' : $type));
            }

            $texts[] = (string) ($item['text'] ?? '');
        }

        return self::fromText(implode("\n", $texts));
    }

    /**
     * The value of one text result.
     */
    public static function fromText(string $text): mixed
    {
        $start = ltrim($text, " \t\n\r");

        if ($start === '' || ($start[0] !== '{' && $start[0] !== '[')) {
            return $text;
        }

        try {
            json_decode($text, true, Json::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            // Valid JSON that nests deeper than PHP decodes (rule 5.5): the
            // value is deeper than 500 levels, so the program gets limit, as
            // for 501 levels. Never the text as a string.
            if ($e->getCode() === JSON_ERROR_DEPTH && self::isJsonAtAnyDepth($text)) {
                return Json::decodeValue(str_repeat('[', Profile::MAX_DEPTH + 1).str_repeat(']', Profile::MAX_DEPTH + 1));
            }

            return $text;
        }

        return Json::decodeValue($text);
    }

    /**
     * True when the text is JSON, at any depth. A scan with its own stack:
     * json_decode() stops at its depth and its parser stack (about 5000
     * levels), and a recursive check would use the C stack.
     */
    private static function isJsonAtAnyDepth(string $text): bool
    {
        if (preg_match('//u', $text) !== 1) {
            return false;
        }

        $token = '/\G[ \t\n\r]*+(?:([{}\[\]:,])|("(?:[^"\\\\\x00-\x1f]++|\\\\(?:["\\\\\/bfnrt]|u[0-9a-fA-F]{4}))*+")|(-?(?:0|[1-9][0-9]*+)(?:\.[0-9]++)?(?:[eE][+-]?[0-9]++)?|true|false|null))/';
        $stack = '';
        $expect = 'value';
        $offset = 0;

        while (preg_match($token, $text, $match, 0, $offset) === 1) {
            $offset += strlen($match[0]);
            $mark = $match[1] ?? '';
            $isString = ($match[2] ?? '') !== '';
            $top = $stack === '' ? '' : $stack[-1];

            switch ($expect) {
                case 'value':
                case 'valueOrEnd':
                    if ($mark === '{') {
                        $stack .= 'o';
                        $expect = 'keyOrEnd';
                    } elseif ($mark === '[') {
                        $stack .= 'a';
                        $expect = 'valueOrEnd';
                    } elseif ($mark === ']' && $expect === 'valueOrEnd') {
                        $stack = substr($stack, 0, -1);
                        $expect = 'after';
                    } elseif ($mark === '') {
                        $expect = 'after';
                    } else {
                        return false;
                    }

                    break;

                case 'keyOrEnd':
                case 'key':
                    if ($isString) {
                        $expect = 'colon';
                    } elseif ($mark === '}' && $expect === 'keyOrEnd') {
                        $stack = substr($stack, 0, -1);
                        $expect = 'after';
                    } else {
                        return false;
                    }

                    break;

                case 'colon':
                    if ($mark !== ':') {
                        return false;
                    }

                    $expect = 'value';

                    break;

                case 'after':
                    if ($mark === ',' && $top !== '') {
                        $expect = $top === 'o' ? 'key' : 'value';
                    } elseif (($mark === ']' && $top === 'a') || ($mark === '}' && $top === 'o')) {
                        $stack = substr($stack, 0, -1);
                    } else {
                        return false;
                    }

                    break;
            }

            if ($expect === 'after' && $stack === '') {
                return trim(substr($text, $offset), " \t\n\r") === '';
            }
        }

        return false;
    }

    /**
     * The ToolCallFailed text for content that a program cannot read.
     */
    public static function refusal(string $tool, string $kind): string
    {
        return "Tool {$tool} returned {$kind} content, which a program cannot read.";
    }

    /**
     * @param  list<mixed>  $content
     */
    private static function errorText(string $tool, array $content, mixed $structured): string
    {
        $texts = [];

        foreach ($content as $item) {
            if (is_array($item) && ($item['type'] ?? null) === 'text') {
                $texts[] = (string) ($item['text'] ?? '');
            }
        }

        $text = implode("\n", $texts);

        if ($text === '' && $structured !== null) {
            try {
                $text = Json::encode($structured);
            } catch (InvalidArgumentException) {
                $text = '';
            }
        }

        return $text === '' ? "Tool {$tool} failed." : $text;
    }
}
