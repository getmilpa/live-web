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

namespace Milpa\Live\Head;

/**
 * Commutative, order-independent `<head>` metadata composer enforcing `Page > Content > Extension > House`
 * precedence and explicit conflict reporting on same-scope ties.
 */
final class HeadComposer
{
    /**
     * Composes any number of {@see HeadContribution} objects into one deterministic {@see HeadDocument}.
     *
     * Every permutation of `$contributions` produces byte-identical rendered HTML and an identical
     * conflict list. Higher scopes always override lower scopes without conflict; differing values
     * at the same winning scope record a {@see HeadConflict} and break ties canonically by source name.
     */
    public static function compose(HeadContribution ...$contributions): HeadDocument
    {
        $conflicts = [];

        $title = self::resolveScalar('title', $contributions, static fn (HeadContribution $c): ?string => $c->title, $conflicts);
        $description = self::resolveScalar('description', $contributions, static fn (HeadContribution $c): ?string => $c->description, $conflicts);
        $canonical = self::resolveScalar('canonical', $contributions, static fn (HeadContribution $c): ?string => $c->canonical, $conflicts);
        $robots = self::resolveScalar('robots', $contributions, static fn (HeadContribution $c): ?string => $c->robots, $conflicts);

        $metaKeys = [];
        foreach ($contributions as $contribution) {
            foreach (array_keys($contribution->meta) as $key) {
                $metaKeys[$key] = true;
            }
        }
        $sortedMetaKeys = array_keys($metaKeys);
        sort($sortedMetaKeys, \SORT_STRING);

        $meta = [];
        foreach ($sortedMetaKeys as $key) {
            $resolved = self::resolveScalar(
                'meta:' . $key,
                $contributions,
                static fn (HeadContribution $c): ?string => $c->meta[$key] ?? null,
                $conflicts,
            );
            if ($resolved !== null) {
                $meta[$key] = $resolved;
            }
        }

        $linksByKey = [];
        foreach ($contributions as $contribution) {
            foreach ($contribution->links as $link) {
                $key = implode("\0", [
                    $link['rel'],
                    $link['href'],
                    $link['hreflang'] ?? '',
                    $link['type'] ?? '',
                ]);
                $linksByKey[$key] = $link;
            }
        }
        ksort($linksByKey, \SORT_STRING);

        $jsonByKey = [];
        foreach ($contributions as $contribution) {
            foreach ($contribution->jsonLd as $payload) {
                $canonicalPayload = self::sortRecursive($payload);
                $encoded = json_encode($canonicalPayload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
                $jsonByKey[$encoded] = $canonicalPayload;
            }
        }
        ksort($jsonByKey, \SORT_STRING);

        usort(
            $conflicts,
            static fn (HeadConflict $a, HeadConflict $b): int => $a->slot <=> $b->slot,
        );

        return new HeadDocument(
            title: $title,
            description: $description,
            canonical: $canonical,
            robots: $robots,
            meta: $meta,
            links: array_values($linksByKey),
            jsonLd: array_values($jsonByKey),
            conflicts: $conflicts,
        );
    }

    /**
     * Like {@see self::compose()}, but throws a `\DomainException` when any same-scope tie occurs.
     *
     * @throws \DomainException when one or more same-scope conflicts exist
     */
    public static function composeStrict(HeadContribution ...$contributions): HeadDocument
    {
        $document = self::compose(...$contributions);
        if ($document->hasConflicts()) {
            $summary = array_map(
                static fn (HeadConflict $c): string => \sprintf(
                    '%s at %s (%s)',
                    $c->slot,
                    $c->scope->name,
                    implode(', ', $c->sources),
                ),
                $document->conflicts,
            );

            throw new \DomainException('Head metadata conflict: ' . implode('; ', $summary));
        }

        return $document;
    }

    /**
     * @param list<HeadContribution>                $contributions
     * @param callable(HeadContribution): (?string) $extract
     * @param list<HeadConflict>                    $conflicts
     */
    private static function resolveScalar(
        string $slot,
        array $contributions,
        callable $extract,
        array &$conflicts,
    ): ?string {
        $bestScope = null;
        /** @var list<array{source: string, value: string}> $winners */
        $winners = [];

        foreach ($contributions as $contribution) {
            $value = $extract($contribution);
            if ($value === null) {
                continue;
            }

            if ($bestScope === null || $contribution->scope->value > $bestScope->value) {
                $bestScope = $contribution->scope;
                $winners = [['source' => $contribution->source, 'value' => $value]];
                continue;
            }

            if ($contribution->scope === $bestScope) {
                $winners[] = ['source' => $contribution->source, 'value' => $value];
            }
        }

        if ($bestScope === null || $winners === []) {
            return null;
        }

        usort(
            $winners,
            static fn (array $a, array $b): int => [$a['source'], $a['value']] <=> [$b['source'], $b['value']],
        );

        $uniqueValues = array_values(array_unique(array_column($winners, 'value')));
        sort($uniqueValues, \SORT_STRING);

        if (\count($uniqueValues) > 1) {
            $sources = array_values(array_unique(array_column($winners, 'source')));
            sort($sources, \SORT_STRING);
            $conflicts[] = new HeadConflict($slot, $bestScope, $sources, $uniqueValues);
        }

        return $winners[0]['value'];
    }

    /**
     * Recursively sorts associative array keys so JSON-LD canonicalization is independent of key order.
     *
     * @param array<string, mixed> $value
     *
     * @return array<string, mixed>
     */
    private static function sortRecursive(array $value): array
    {
        ksort($value, \SORT_STRING);
        foreach ($value as $k => $v) {
            if (\is_array($v) && !array_is_list($v)) {
                /** @var array<string, mixed> $v */
                $value[$k] = self::sortRecursive($v);
            }
        }

        return $value;
    }
}
