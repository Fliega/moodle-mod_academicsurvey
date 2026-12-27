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

#[\PHPUnit\Framework\Attributes\CoversClass(upright_image::class)]
/**
 * Tests for reading images as browsers show them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\export\upright_image
 */
final class upright_image_test extends \basic_testcase {
    /**
     * A white image of 200 to 120 pixels with a black square around 40, 20.
     *
     * @param string $type Type: jpeg or png.
     * @param int $orientation Orientation, 0 for a file without this note.
     * @return string Content of the file.
     */
    private function image(string $type, int $orientation = 0): string {
        $image = imagecreatetruecolor(200, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 30, 10, 50, 30, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        ("image$type")($image);
        $content = ob_get_clean();
        if (!$orientation) {
            return $content;
        }
        $exif = "Exif\0\0II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('V', 0);
        return substr($content, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($content, 2);
    }

    /**
     * Size of an image and the middle of its dark part.
     *
     * @param \GdImage $image Image.
     * @return int[] Width, height, x and y.
     */
    private function describe(\GdImage $image): array {
        [$left, $top, $count] = [0, 0, 0];
        for ($x = 0; $x < imagesx($image); $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                if (imagecolorsforindex($image, imagecolorat($image, $x, $y))['red'] < 100) {
                    $left += $x;
                    $top += $y;
                    $count++;
                }
            }
        }
        return [imagesx($image), imagesy($image), (int) round($left / $count), (int) round($top / $count)];
    }

    /**
     * The orientations with the size of the upright image and the place of the square in it.
     *
     * @return array[]
     */
    public static function orientation_provider(): array {
        return [
            'no note' => [0, [200, 120, 40, 20]],
            'upright' => [1, [200, 120, 40, 20]],
            'mirrored' => [2, [200, 120, 160, 20]],
            'upside down' => [3, [200, 120, 160, 100]],
            'mirrored and upside down' => [4, [200, 120, 40, 100]],
            'mirrored and turned to the left' => [5, [120, 200, 20, 40]],
            'turned to the left' => [6, [120, 200, 100, 40]],
            'mirrored and turned to the right' => [7, [120, 200, 100, 160]],
            'turned to the right' => [8, [120, 200, 20, 160]],
            'unknown note' => [9, [200, 120, 40, 20]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('orientation_provider')]
    /**
     * Photos are turned as browsers do it.
     *
     * @dataProvider orientation_provider
     * @param int $orientation Orientation in the file.
     * @param int[] $expected Width, height, x and y.
     */
    public function test_orientation(int $orientation, array $expected): void {
        if ($orientation > 1 && !function_exists('exif_read_data')) {
            $this->markTestSkipped('Needs the exif extension.');
        }
        $found = $this->describe(upright_image::read($this->image('jpeg', $orientation), 1200));
        foreach ($expected as $i => $value) {
            $this->assertEqualsWithDelta($value, $found[$i], $i < 2 ? 0 : 1);
        }
    }

    /**
     * The limit is for the width that is shown.
     */
    public function test_large_images(): void {
        $this->assertSame([100, 60], array_slice($this->describe(upright_image::read($this->image('png'), 100)), 0, 2));
        if (function_exists('exif_read_data')) {
            $image = upright_image::read($this->image('jpeg', 6), 60);
            $this->assertSame([60, 100], array_slice($this->describe($image), 0, 2));
        }
    }

    /**
     * Other files stay as they are, and damaged ones are left out.
     */
    public function test_other_files(): void {
        $this->assertSame([200, 120, 40, 20], $this->describe(upright_image::read($this->image('png'), 1200)));
        $this->assertNull(upright_image::read('no image', 1200));
    }
}
