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

namespace mod_academicsurvey\local;

use PHPUnit\Framework\Attributes\CoversClass;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(images::class)]
#[CoversClass(browser_definition::class)]
#[CoversClass(builder::class)]
/**
 * Tests for images of questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\images
 * @covers     \mod_academicsurvey\local\browser_definition
 * @covers     \mod_academicsurvey\local\builder
 */
final class images_test extends survey_testcase {
    /**
     * Write a file.
     *
     * @param string $content Content.
     * @return string Path.
     */
    private function write(string $content): string {
        $path = make_request_directory() . '/file';
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * A picture with one point.
     *
     * @param int $red Colour.
     * @return string Path.
     */
    private function picture(int $red): string {
        $image = imagecreatetruecolor(1, 1);
        imagesetpixel($image, 0, 0, imagecolorallocate($image, $red, 0, 0));
        ob_start();
        imagepng($image);
        return $this->write(ob_get_clean());
    }

    /**
     * The content decides about name and type, not what the browser says.
     */
    public function test_receive(): void {
        $images = new images($this->create_survey([], false));
        $path = $this->picture(9);
        $name = $images->receive($path);
        $this->assertSame(sha1_file($path) . '.png', $name);
        $this->assertSame($name, $images->receive($path));
        $this->assertTrue($images->exists($name));
        $this->assertFalse($images->exists('other.png'));
        $this->assertFalse($images->exists(''));
        $this->assertStringEndsWith("/mod_academicsurvey/image/0/$name", $images->url($name));
        $this->assertSame($images->url($name), $images->url() . $name);
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"/>', 'text', ''] as $content) {
            try {
                $images->receive($this->write($content));
                $this->fail('This is no image.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('error:image', $exception->errorcode);
            }
        }
    }

    /**
     * Publishing needs the image. Afterwards images that nobody needs disappear, unless they are new.
     */
    public function test_publish(): void {
        $clock = $this->mock_clock_with_frozen(time() + 10);
        $survey = $this->create_survey([], false);
        $images = new images($survey);
        [$old, $used] = [$images->receive($this->picture(1)), $images->receive($this->picture(2))];
        $json = static function (string $image, string $label): string {
            $config = ['image' => $image, 'imageAlt' => 'Map'];
            $question = ['key' => 'spot', 'type' => 'hotspot', 'label' => $label, 'config' => $config];
            return json_encode(['schemaVersion' => 1, 'pages' => [['id' => 'p', 'questions' => [$question]]]]);
        };
        $save = function (string $image, string $label = 'Where?') use ($survey, $json): array {
            $builder = new builder(survey::from_cmid((int) $survey->cm->id));
            return $builder->save($json($image, $label), $builder->load()['revision'], true, (int) $this->teacher->id);
        };
        $result = $save('gone.png');
        $this->assertFalse($result['published']);
        $this->assertSame(['noimage'], array_column($result['problems'], 'code'));
        $this->assertTrue($save($used)['published']);
        $this->assertTrue($images->exists($old));
        $clock->bump(DAYSECS + 100);
        $new = $images->receive($this->picture(3));
        $this->assertTrue($save($used, 'Where now?')['published']);
        $this->assertSame([false, true], [$images->exists($old), $images->exists($used)]);
        $this->assertTrue($images->exists($new));
    }

    /**
     * Browsers get the address of the image, and extensions instead of groups of types.
     */
    public function test_export(): void {
        $survey = $this->create_survey_with_types();
        $data = $this->published_questions($survey)->data;
        $data['pages'][1]['questions'][1]['config'] = ['types' => ['document', '.sav']];
        $export = browser_definition::export(new definition($data), $survey);
        [$spot, $files] = array_column($export['pages'][1]['questions'], 'config');
        $name = $data['pages'][1]['questions'][0]['config']['image'];
        $this->assertSame((new images($survey))->url($name), $spot['image']);
        $this->assertContains('.pdf', $files['types']);
        $this->assertContains('.sav', $files['types']);
        $this->assertGreaterThan(0, $files['maxBytes']);
        $data['pages'][1]['questions'][1]['config'] = [];
        $export = browser_definition::export(new definition($data), $survey);
        $this->assertSame([], $export['pages'][1]['questions'][1]['config']['types']);
    }
}
