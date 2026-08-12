<?php

namespace Ramondev\HtmlTableBuilder;

/**
 * Class AttributeBag
 *
 * Stores an HTML attribute string per key (e.g. a row index, or "row.column"),
 * with an optional default that applies when no specific key is set.
 * Used for <tr> and <td> attributes in HtmlTableBuilder.
 */
class AttributeBag
{
    /** @var array<string, string> Rendered attribute strings, keyed by identifier. */
    private array $attributes = [];

    /**
     * Set the fallback attributes used when no key-specific attributes exist.
     */
    public function setDefault(array $attrs): void
    {
        $this->attributes['__default'] = $this->toAttrString($attrs);
    }

    /**
     * Set attributes for a specific key (e.g. row index, or "row.column").
     */
    public function setFor(string $key, array $attrs): void
    {
        $this->attributes[$key] = $this->toAttrString($attrs);
    }

    /**
     * Get the attribute string for a key, falling back to the default if unset.
     */
    public function get(?string $key = null): string
    {
        if ($key !== null && isset($this->attributes[$key])) {
            return $this->attributes[$key];
        }

        return $this->attributes['__default'] ?? '';
    }

    private function toAttrString(array $attrs): string
    {
        if (empty($attrs)) {
            return '';
        }

        return ' ' . collect($attrs)
            ->map(fn ($value, $name) => sprintf('%s="%s"', $name, e($value)))
            ->implode(' ');
    }
}