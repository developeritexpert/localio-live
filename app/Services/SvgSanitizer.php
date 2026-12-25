<?php

namespace App\Services;

final class SvgSanitizer
{
    private const FORBIDDEN_TAGS = [
        'script', 'foreignobject', 'iframe', 'frame', 'frameset',
        'object', 'embed', 'applet', 'link', 'meta', 'base', 'form',
    ];

    /**
     * Sanitize raw SVG markup. Returns safe SVG string or null if malformed/unsafe.
     */
    public static function sanitize(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > 512 * 1024) {
            return null;
        }

        // Reject XML DOCTYPE / ENTITY declarations to prevent XXE / billion laughs attacks.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $trimmed)) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
            return null;
        }

        self::cleanNode($dom->documentElement);

        $clean = $dom->saveXML($dom->documentElement);
        return is_string($clean) && str_contains(strtolower($clean), '<svg') ? $clean : null;
    }

    private static function cleanNode(\DOMNode $node): void
    {
        if ($node instanceof \DOMElement) {
            // Remove dangerous attributes (inline JS handlers, javascript:/data: URIs, external hrefs).
            $toRemove = [];
            if ($node->hasAttributes()) {
                foreach ($node->attributes as $attr) {
                    $name = strtolower($attr->nodeName);
                    $val = trim($attr->nodeValue ?? '');

                    if (str_starts_with($name, 'on')) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }
                    if (in_array($name, ['href', 'xlink:href', 'src'], true)) {
                        // Allow only safe internal fragment references (e.g. #grad1).
                        if ($val !== '' && !str_starts_with($val, '#')) {
                            $toRemove[] = $attr->nodeName;
                            continue;
                        }
                    }
                    if ($name === 'style' && preg_match('/(expression|javascript:|url\s*\(\s*["\']?\s*(?!#))/i', $val)) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }
                    if (preg_match('/^\s*(javascript|vbscript|data):/i', $val)) {
                        $toRemove[] = $attr->nodeName;
                    }
                }
            }
            foreach ($toRemove as $attrName) {
                $node->removeAttribute($attrName);
            }
        }

        $childrenToRemove = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array(strtolower($child->localName), self::FORBIDDEN_TAGS, true)) {
                $childrenToRemove[] = $child;
                continue;
            }
            if ($child instanceof \DOMProcessingInstruction || $child instanceof \DOMComment) {
                $childrenToRemove[] = $child;
                continue;
            }
            if ($child->hasChildNodes() || $child instanceof \DOMElement) {
                self::cleanNode($child);
            }
        }

        foreach ($childrenToRemove as $bad) {
            $node->removeChild($bad);
        }
    }
}
