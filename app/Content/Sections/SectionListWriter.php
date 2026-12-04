<?php

namespace App\Content\Sections;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes an ordered list of sections for one owner (a site page or a landing page) into its sections table:
 * section data is cleaned against its type's schema, unknown types are rejected, the list order becomes
 * sort_order 1..n, anchors are made URL-safe and unique, and sections missing from the list are deleted.
 */
final class SectionListWriter
{
    public function __construct(private readonly SectionRegistry $registry) {}

    /**
     * @param  class-string<Model>  $model  PageSection or LandingSection
     * @param  string  $foreignKey  page_id or landing_page_id
     * @param  array<int, array{uid?: ?string, type?: string, preset?: ?string, anchor?: ?string, visible?: bool, data?: array}>  $sections
     */
    public function write(string $model, string $foreignKey, int $ownerId, array $sections): void
    {
        $keep = [];
        $anchors = [];
        $seen = [];
        foreach (array_values($sections) as $i => $input) {
            $type = $this->registry->get((string) ($input['type'] ?? ''));
            if (! $type) {
                throw ValidationException::withMessages(['sections' => __('Unknown section type: :type', ['type' => (string) ($input['type'] ?? '')])]);
            }

            $anchor = Str::slug((string) ($input['anchor'] ?? '')) ?: null;
            if ($anchor !== null) {
                $base = $anchor;
                $n = 2;
                while (in_array($anchor, $anchors, true)) {
                    $anchor = $base.'-'.$n++;
                }
                $anchors[] = $anchor;
            }

            // "Duplicate section" copies the uid too: the second item with a uid becomes a new section.
            $uid = (string) ($input['uid'] ?? '');
            $section = $uid !== '' && ! isset($seen[$uid])
                ? $model::query()->where($foreignKey, $ownerId)->where('uid', $uid)->first() ?? new $model
                : new $model;
            $seen[$uid] = true;
            $section->fill([
                $foreignKey => $ownerId,
                'type' => $type->key(),
                'preset' => array_key_exists((string) ($input['preset'] ?? ''), $type->presets()) ? $input['preset'] : null,
                'anchor' => $anchor,
                'is_visible' => (bool) ($input['visible'] ?? true),
                'sort_order' => $i + 1,
                'schema_version' => 1,
                'data' => $type->clean((array) ($input['data'] ?? [])),
            ])->save();
            $keep[] = $section->getKey();
        }
        $model::query()->where($foreignKey, $ownerId)->whereNotIn('id', $keep)->delete();
    }
}
