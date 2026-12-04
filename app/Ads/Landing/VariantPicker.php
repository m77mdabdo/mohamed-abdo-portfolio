<?php

namespace App\Ads\Landing;

/**
 * Chooses the A/B variant a visitor sees: the variant remembered for this visitor if it is still running,
 * otherwise a weighted random pick (weights are relative shares, e.g. 50/50 or 70/30).
 */
final class VariantPicker
{
    /**
     * @param  array<int, int>  $weights  landing page id => weight (>= 0)
     * @param  callable(int, int): int|null  $random  random_int-compatible, injectable for tests
     */
    public static function pick(array $weights, ?int $remembered = null, ?callable $random = null): ?int
    {
        if ($weights === []) {
            return null;
        }
        if ($remembered !== null && ($weights[$remembered] ?? 0) > 0) {
            return $remembered;
        }
        $total = array_sum(array_map(fn ($w) => max(0, (int) $w), $weights));
        if ($total <= 0) {
            return array_key_first($weights);
        }
        $roll = ($random ?? 'random_int')(1, $total);
        foreach ($weights as $id => $weight) {
            $roll -= max(0, (int) $weight);
            if ($roll <= 0) {
                return $id;
            }
        }

        return array_key_last($weights);
    }
}
