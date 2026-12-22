<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_academicsurvey\local\report;

/**
 * Puts the answers of many people together.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary {
    /** People who gave 9 or 10. */
    public const PROMOTERS = 'promoters';

    /** People who gave 7 or 8. */
    public const PASSIVES = 'passives';

    /** People who gave 0 to 6. */
    public const DETRACTORS = 'detractors';

    /** @var int Most values that are shown one by one. */
    private const MAX_BARS = 12;

    /** @var int Number of ranges, if there are more values. */
    private const RANGES = 10;

    /**
     * Summary of an item.
     *
     * @param item $item The item.
     * @param array[] $answers Values by ID of the response, see {@see answers::of()}.
     * @return array Empty for texts and files.
     */
    public static function of(item $item, array $answers): array {
        return match ($item->kind) {
            item_kind::CHOICE => ['options' => self::options($item, $answers)],
            item_kind::SCORE => self::score(array_merge(...array_values($answers))),
            item_kind::NUMBER => self::numbers(array_merge(...array_values($answers))),
            item_kind::RANKING => ['options' => self::ranking($item, $answers)],
            item_kind::POINTS => ['points' => self::points($answers)],
            default => [],
        };
    }

    /**
     * Group of a person for the Net Promoter Score.
     *
     * @param float $score Score from 0 to 10.
     * @return string
     */
    public static function score_group(float $score): string {
        return match (true) {
            $score >= 9 => self::PROMOTERS,
            $score >= 7 => self::PASSIVES,
            default => self::DETRACTORS,
        };
    }

    /**
     * Names of the groups for the Net Promoter Score.
     *
     * @return string[] By key.
     */
    public static function score_groups(): array {
        $names = [];
        foreach ([self::PROMOTERS, self::PASSIVES, self::DETRACTORS] as $group) {
            $names[$group] = get_string("report:$group", 'mod_academicsurvey');
        }
        return $names;
    }

    /**
     * Net Promoter Score.
     *
     * @param float[] $scores Scores from 0 to 10.
     * @return float|null From -100 to 100. Null without scores.
     */
    public static function net_score(array $scores): ?float {
        if (!$scores) {
            return null;
        }
        $counts = array_count_values(array_map(self::score_group(...), $scores));
        return (($counts[self::PROMOTERS] ?? 0) - ($counts[self::DETRACTORS] ?? 0)) * 100 / count($scores);
    }

    /**
     * Average.
     *
     * @param float[] $numbers Numbers.
     * @return float|null Null without numbers.
     */
    public static function mean(array $numbers): ?float {
        return $numbers ? array_sum($numbers) / count($numbers) : null;
    }

    /**
     * Median.
     *
     * @param float[] $numbers Numbers.
     * @return float|null Null without numbers.
     */
    public static function median(array $numbers): ?float {
        if (!$numbers) {
            return null;
        }
        sort($numbers);
        $middle = intdiv(count($numbers), 2);
        return count($numbers) % 2 ? (float) $numbers[$middle] : ($numbers[$middle - 1] + $numbers[$middle]) / 2;
    }

    /**
     * How many people chose each option.
     *
     * @param item $item The item.
     * @param array[] $answers Keys of options by ID of the response.
     * @return array[]
     */
    private static function options(item $item, array $answers): array {
        $counts = array_count_values(array_merge(...array_map(array_values(...), array_values($answers))));
        $result = [];
        foreach ($item->options as $key => $label) {
            $result[] = ['key' => (string) $key, 'label' => $label, 'count' => $counts[$key] ?? 0];
        }
        return $result;
    }

    /**
     * Result of a 0 to 10 scale.
     *
     * @param float[] $scores Scores.
     * @return array
     */
    private static function score(array $scores): array {
        $counts = array_fill(0, 11, 0);
        $groups = array_fill_keys([self::PROMOTERS, self::PASSIVES, self::DETRACTORS], 0);
        foreach ($scores as $score) {
            $counts[(int) $score]++;
            $groups[self::score_group($score)]++;
        }
        return ['score' => self::net_score($scores), 'mean' => self::mean($scores), 'counts' => $counts] + $groups;
    }

    /**
     * Result of a number.
     *
     * @param float[] $numbers Numbers.
     * @return array
     */
    private static function numbers(array $numbers): array {
        return [
            'mean' => self::mean($numbers),
            'median' => self::median($numbers),
            'min' => $numbers ? min($numbers) : null,
            'max' => $numbers ? max($numbers) : null,
            'bars' => self::bars($numbers),
        ];
    }

    /**
     * How often each number was given, or how many are in each of some ranges.
     *
     * @param float[] $numbers Numbers.
     * @return array[] Each with from, to and count. A range does not include its end, except for the last one.
     */
    private static function bars(array $numbers): array {
        sort($numbers);
        $counts = array_count_values(array_map('strval', $numbers));
        if (count($counts) <= self::MAX_BARS) {
            $bars = [];
            foreach ($counts as $number => $count) {
                $bars[] = ['from' => (float) $number, 'to' => (float) $number, 'count' => $count];
            }
            return $bars;
        }
        $min = $numbers[0];
        $width = (end($numbers) - $min) / self::RANGES;
        $bars = [];
        for ($i = 0; $i < self::RANGES; $i++) {
            $bars[] = ['from' => $min + $i * $width, 'to' => $min + ($i + 1) * $width, 'count' => 0];
        }
        foreach ($numbers as $number) {
            $bars[min(self::RANGES - 1, (int) floor(($number - $min) / $width))]['count']++;
        }
        return $bars;
    }

    /**
     * Average place of each option, best first.
     *
     * @param item $item The item.
     * @param array[] $answers Places by key of the option, by ID of the response.
     * @return array[]
     */
    private static function ranking(item $item, array $answers): array {
        $result = [];
        foreach ($item->options as $key => $label) {
            $places = array_column($answers, $key);
            $result[] = [
                'key' => (string) $key,
                'label' => $label,
                'count' => count($places),
                'first' => count(array_keys($places, 1.0, true)),
                'mean' => self::mean($places),
            ];
        }
        usort($result, static fn(array $a, array $b): int => ($a['mean'] ?? INF) <=> ($b['mean'] ?? INF));
        return $result;
    }

    /**
     * All points, in an order that does not show who set them.
     *
     * @param array[] $answers Points by ID of the response.
     * @return float[][] Pairs of x and y, in percent.
     */
    private static function points(array $answers): array {
        $points = [];
        foreach ($answers as $answer) {
            foreach ($answer as $point) {
                $points[] = [$point['x'], $point['y']];
            }
        }
        sort($points);
        return $points;
    }
}
