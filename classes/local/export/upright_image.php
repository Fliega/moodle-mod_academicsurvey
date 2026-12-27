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

namespace mod_academicsurvey\local\export;

/**
 * Reads an image the way browsers show it.
 *
 * Phones store photos as the sensor saw them, with a note how to turn them. Points on an image refer to the turned one.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upright_image {
    /** @var int[][] How to make an image upright, by orientation: mode for imageflip() or 0, then the angle to the left. */
    private const TURNS = [
        2 => [IMG_FLIP_HORIZONTAL, 0],
        3 => [0, 180],
        4 => [IMG_FLIP_VERTICAL, 0],
        5 => [IMG_FLIP_VERTICAL, 270],
        6 => [0, 270],
        7 => [IMG_FLIP_HORIZONTAL, 270],
        8 => [0, 90],
    ];

    /**
     * Read an image.
     *
     * @param string $content Content of the file.
     * @param int $maxwidth Largest width of the upright image in pixels. Wider ones are made smaller.
     * @return \GdImage|null Null if it cannot be read.
     */
    public static function read(string $content, int $maxwidth): ?\GdImage {
        // Damaged files lead to a warning in addition to the return value.
        $image = @imagecreatefromstring($content);
        if (!$image) {
            return null;
        }
        $orientation = self::orientation($content);
        // Large photos are made smaller first, because turning needs the memory twice.
        $width = $orientation >= 5 ? imagesy($image) : imagesx($image);
        if ($width > $maxwidth) {
            $image = imagescale($image, max(1, (int) round(imagesx($image) * $maxwidth / $width)));
        }
        [$flip, $angle] = self::TURNS[$orientation] ?? [0, 0];
        if ($flip) {
            imageflip($image, $flip);
        }
        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    /**
     * Note in a JPEG file how to turn it.
     *
     * @param string $content Content of the file.
     * @return int From 1 to 8. 1 means upright, and is the answer without the exif extension of PHP.
     */
    private static function orientation(string $content): int {
        if (!function_exists('exif_read_data') || !str_starts_with($content, "\xFF\xD8")) {
            return 1;
        }
        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, $content);
        rewind($handle);
        // Damaged data lead to a warning; the image can be fine nevertheless.
        $data = @exif_read_data($handle);
        fclose($handle);
        $orientation = (int) ($data['Orientation'] ?? 1);
        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }
}
