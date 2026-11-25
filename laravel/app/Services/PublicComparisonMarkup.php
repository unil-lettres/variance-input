<?php

namespace App\Services;

/** Narrow reader presentation policy, not a general-purpose editorial sanitizer. */
class PublicComparisonMarkup
{
    private const TAGS = ['a', 'span', 'br', 'em', 'i', 'b', 'strong', 'sup', 'sub', 'li', 'pb', 'img'];
    private const CLASSES = ['sync', 'sync-single', 'sync-twice', 'span_c', 'span_s', 'span_i', 'span_r', 'span_d', 'page-marker', 'page-number'];
    private const ATTRIBUTES = [
        'a' => ['href', 'corresp', 'data-tags'],
        'span' => ['href', 'corresp', 'data-tags', 'data-image-name'],
        'pb' => ['facs', 'pagination', 'n'],
        'img' => ['src', 'alt'],
    ];
    private const ID = '[A-Za-z0-9_][A-Za-z0-9_.:-]*';

    public function present(string $bytes): string
    {
        if (strlen($bytes) > 4 * 1024 * 1024) {
            throw new PublicComparisonContentException('content_too_large');
        }
        if (! mb_check_encoding($bytes, 'UTF-8') || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $bytes)) {
            throw new PublicComparisonContentException('invalid_encoding');
        }
        // Validate the entire narrow language, not substrings to strip. Keeping
        // accepted bytes preserves HTML5 formatting repair in the browser;
        // DOMDocument's HTML4 normalization changes real published emphasis.
        $offset = 0;
        $tokens = 0;
        $depth = 0;
        $ids = [];
        $balance = [];
        while (($start = strpos($bytes, '<', $offset)) !== false) {
            if (++$tokens > 100000 || ! preg_match('/\G<(\/?)([A-Za-z][A-Za-z0-9]*)(?=[ \t\r\n\/>])/', $bytes, $match, 0, $start)) {
                throw new PublicComparisonContentException('unsupported_markup');
            }
            $closing = $match[1] === '/';
            $tag = strtolower($match[2]);
            if (! in_array($tag, self::TAGS, true)) {
                throw new PublicComparisonContentException('unsupported_markup');
            }
            $offset = $start + strlen($match[0]);
            if ($closing) {
                if (in_array($tag, ['br', 'img'], true) || ! preg_match('/\G[ \t\r\n]*>/', $bytes, $match, 0, $offset)) {
                    throw new PublicComparisonContentException('invalid_markup');
                }
                $offset += strlen($match[0]);
                if (($balance[$tag] ?? 0) < 1) {
                    throw new PublicComparisonContentException('invalid_markup');
                }
                $balance[$tag]--;
                $depth--;
                continue;
            }
            $seen = [];
            // Only explicitly quoted attributes separated by HTML whitespace.
            // Every byte of a tag must be consumed; no browser error-recovery
            // syntax, comments, namespace switches, raw-text tags or declarations.
            while (! preg_match('/\G[ \t\r\n]*(\/?)>/', $bytes, $end, 0, $offset)) {
                if (! preg_match('~\G[ \t\r\n]+([A-Za-z][A-Za-z0-9_-]*)[ \t\r\n]*=[ \t\r\n]*(?:"([^"]*)"|\'([^\']*)\')~', $bytes, $attribute, PREG_UNMATCHED_AS_NULL, $offset)) {
                    throw new PublicComparisonContentException('invalid_markup');
                }
                $name = strtolower($attribute[1]);
                $value = html_entity_decode($attribute[2] ?? $attribute[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // Legacy output repeats class on anchors. Both values must be
                // qualified; retain native first-attribute browser semantics.
                if ((isset($seen[$name]) && $name !== 'class') || ! $this->allowedAttribute($tag, $name, $value)) {
                    throw new PublicComparisonContentException('unsupported_attribute');
                }
                if ($name === 'id') {
                    if (isset($ids[$value])) {
                        throw new PublicComparisonContentException('duplicate_marker');
                    }
                    $ids[$value] = true;
                }
                $seen[$name] = true;
                $offset += strlen($attribute[0]);
            }
            if ($tag === 'img' && ! isset($seen['src'])) {
                throw new PublicComparisonContentException('unsupported_attribute');
            }
            if (($end[1] === '/' && ! in_array($tag, ['br', 'img', 'pb'], true)) || ($tag === 'pb' && $end[1] !== '/')) {
                throw new PublicComparisonContentException('invalid_markup');
            }
            if ($end[1] !== '/' && ! in_array($tag, ['br', 'img'], true) && ++$depth > 64) {
                throw new PublicComparisonContentException('markup_too_deep');
            }
            if ($end[1] !== '/' && ! in_array($tag, ['br', 'img'], true)) {
                $balance[$tag] = ($balance[$tag] ?? 0) + 1;
            }
            $offset += strlen($end[0]);
        }
        if (array_filter($balance)) {
            throw new PublicComparisonContentException('invalid_markup');
        }
        // Character references in text are consumed as text by the browser,
        // never reparsed as tags. Nothing here decodes them into raw markup.
        return $bytes;
    }

    private function allowedAttribute(string $tag, string $name, string $value): bool
    {
        if (strlen($value) > 512 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return false;
        }
        if ($name === 'id') {
            return (bool) preg_match('/\A'.self::ID.'\z/', $value);
        }
        if ($name === 'class') {
            return $value !== '' && array_diff(explode(' ', $value), self::CLASSES) === [];
        }
        if (! in_array($name, self::ATTRIBUTES[$tag] ?? [], true)) {
            return false;
        }
        return match ($name) {
            'href' => (bool) preg_match('/\A#'.self::ID.'(?:,#'.self::ID.')*\z/', $value),
            'corresp' => (bool) preg_match('/\A'.self::ID.'\z/', $value),
            'data-tags' => (bool) preg_match('/\A(?:[op](?:, ?[op])*)?\z/', $value),
            'src' => in_array($value, ['/img/settings/page_left.svg', '/img/settings/page_right.svg'], true),
            // Inert page metadata, not a URL to fetch. Future media access revalidates it.
            'facs' => ! str_contains($value, '..') && (bool) preg_match('/\A[A-Za-z0-9_.-]+\.(?:jpg|jpeg|png|tif|tiff)\z/i', $value),
            default => true,
        };
    }
}
