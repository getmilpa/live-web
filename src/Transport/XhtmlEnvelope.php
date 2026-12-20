<?php

/**
 * This file is part of Milpa Live Web — the HTTP/HTML transport layer (security, transport, rendering) of the Milpa PHP framework live component system.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/live-web
 */

declare(strict_types=1);

namespace Milpa\Live\Transport;

use DOMDocument;
use DOMElement;

/**
 * Parse the same XML document before and after signature verification.
 *
 * @internal
 */
final class XhtmlEnvelope
{
    /** The signed layer accepts either envelope. The inner codec specifies the expected tag. */
    public static function parse(string $encoded, ?string $tag = null): DOMElement
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $root = $document->loadXML('<?xml version="1.0" encoding="UTF-8"?>' . trim($encoded))
                ? $document->documentElement : null;
            if ($root === null) {
                throw new \RuntimeException($tag === null
                    ? 'Invalid signed Milpa XHTML envelope.'
                    : "Invalid XHTML transfer envelope: {$tag}");
            }
            if ($tag !== null && $root->tagName !== $tag) {
                throw new \RuntimeException("Expected <{$tag}> transfer envelope.");
            }

            return $root;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
