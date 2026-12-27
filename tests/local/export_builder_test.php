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

use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\CoversClass;
use mod_academicsurvey\local\export\content;
use mod_academicsurvey\local\export\format;
use mod_academicsurvey\local\export\pdf_page;
use mod_academicsurvey\local\export\pdf_summary;
use mod_academicsurvey\local\export\table;
use mod_academicsurvey\local\export\table_writer;
use mod_academicsurvey\local\export\values;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;

#[CoversClass(export_builder::class)]
#[CoversClass(format::class)]
#[CoversClass(pdf_page::class)]
#[CoversClass(pdf_summary::class)]
#[CoversClass(table_writer::class)]
/**
 * Tests for the files of an export.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\export_builder
 * @covers     \mod_academicsurvey\local\export\format
 * @covers     \mod_academicsurvey\local\export\pdf_page
 * @covers     \mod_academicsurvey\local\export\pdf_summary
 * @covers     \mod_academicsurvey\local\export\table_writer
 */
final class export_builder_test extends survey_testcase {
    /**
     * Read a workbook.
     *
     * @param string $path Path of the file.
     * @return array[][] Rows by name of the sheet.
     */
    private function read_xlsx(string $path): array {
        $reader = new Reader();
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        return $sheets;
    }

    /**
     * A workbook has all tables, a CSV file has one.
     */
    public function test_tables(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $this->submit_all($survey, [['q_nps' => 3, 'q_improve' => ['pacing'], 'q_why' => '=1+1']]);
        $builder = new export_builder($survey, new filter());
        $sheets = $this->read_xlsx($builder->create(format::XLSX, values::CODES));
        $this->assertSame(['Responses', 'Texts', 'Questions'], array_keys($sheets));
        $row = array_combine($sheets['Responses'][0], $sheets['Responses'][1]);
        $this->assertSame([3, "'=1+1"], [$row['q_nps'], $row['q_why']]);

        $content = file_get_contents($builder->create(format::CSV, values::LABELS, content::TEXTS));
        $this->assertStringStartsWith("\xef\xbb\xbfVariable,Question", $content);
        $this->assertStringContainsString("'=1+1", $content);
    }

    /**
     * Texts cannot become formulas, and numbers stay numbers.
     */
    public function test_writer(): void {
        $texts = ['@SUM(A1)', " -2+3", '+49 170', '-5', 'a "b\\" c', "two\nlines", 'Grüße', null, 7.5, -3];
        $safe = ["'@SUM(A1)", "' -2+3", "'+49 170", '-5', 'a "b\\" c', "two\nlines", 'Grüße', '', '7.5', '-3'];
        $table = new table('A/B: [x]', array_map(static fn(int $i): string => "c$i", array_keys($texts)), [$texts]);
        $path = make_request_directory() . '/file';
        table_writer::csv($table, $path);
        $file = fopen($path, 'rb');
        fgetcsv($file, null, ',', '"', '');
        $this->assertSame($safe, fgetcsv($file, null, ',', '"', ''));
        fclose($file);

        $long = new table('', ['c'], [[str_repeat('ü', 40000)]]);
        table_writer::xlsx([$table, $long], "$path.xlsx");
        $sheets = $this->read_xlsx("$path.xlsx");
        $this->assertSame(['A B   x', '2'], array_map('strval', array_keys($sheets)));
        $this->assertEquals([...array_slice($safe, 0, 8), 7.5, -3], $sheets['A B   x'][1]);
        $this->assertSame(32767, \core_text::strlen($sheets[2][1][0]));
    }

    /**
     * A summary with every kind of result.
     */
    public function test_summary(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3]);
        $happy = ['q_nps' => 9, 'q_content' => 8, 'q_grid' => ['room' => 'good', 'time' => 'bad']];
        $this->submit_all($survey, [$happy, $happy, $happy, ['q_nps' => 3, 'q_improve' => ['pacing']]]);
        $path = (new export_builder($survey, new filter()))->create(format::PDF);
        $this->assertStringStartsWith('%PDF-', file_get_contents($path));

        $survey = $this->create_survey_with_types(['kanonymity_min' => 1]);
        $answers = [
            'q_rank' => ['labs', 'talks'],
            'q_jobs' => [['place' => 'Library', 'hours' => '7.5', 'kind' => 'paid']],
            'q_spot' => [['x' => 25, 'y' => 50]],
        ];
        $this->submit_all($survey, [$answers]);
        $filter = new filter(quality: filter::GOOD, from: DAYSECS);
        $with = (new export_builder($survey, $filter))->create(format::PDF);
        $this->assertStringContainsString('/Subtype /Image', file_get_contents($with));
        $this->assertDebuggingNotCalled();
    }

    /**
     * The usual font has no Arabic letters, and next to them an emoji made the PDF library fail.
     */
    public function test_letters_in_summary(): void {
        global $CFG;
        $summary = function (string $label): string {
            $survey = $this->create_survey(['kanonymity_min' => 1], false);
            $this->generator->create_version($survey->id(), 'published', [
                'schemaVersion' => 1,
                'pages' => [['id' => 'page_1', 'questions' => [
                    ['key' => 'q', 'type' => 'single_choice', 'label' => $label, 'options' => [
                        ['key' => 'a', 'label' => $label],
                        ['key' => 'b', 'label' => 'Größe'],
                    ]],
                    ['key' => 'r', 'type' => 'ranked_choice', 'label' => 'Order', 'options' => [
                        ['key' => 'a', 'label' => $label],
                        ['key' => 'b', 'label' => 'Größe'],
                    ]],
                ]]],
            ]);
            $survey = survey::from_cmid((int) $survey->cm->id);
            $this->submit_all($survey, [['q' => 'a', 'r' => ['a', 'b']]]);
            return file_get_contents((new export_builder($survey, new filter()))->create(format::PDF));
        };
        $this->assertStringNotContainsString('FreeSerifBold', $summary('Größe, Ελληνικά'));
        $this->assertStringContainsString('FreeSerifBold', $summary("النتيجة \u{1F600} \u{7D30}\u{80DE}"));
        $CFG->pdfexportfont = 'kozminproregular';
        $this->assertStringNotContainsString('FreeSerifBold', $summary("\u{0E1C}\u{0E25} \u{7D30}\u{80DE}"));
        $this->assertDebuggingNotCalled();
    }

    /**
     * No summary of too few people.
     */
    public function test_few(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $this->submit_all($survey, [['q_nps' => 9]]);
        $this->expectExceptionMessage(get_string('error:fewresponses', 'mod_academicsurvey', 3));
        (new export_builder($survey, new filter()))->create(format::PDF);
    }

    /**
     * Names of files say what is in them.
     */
    public function test_filename(): void {
        $this->mock_clock_with_frozen(1767268800);
        $survey = $this->create_survey(['name' => 'Labs / Biology']);
        $builder = new export_builder($survey, new filter());
        $this->assertStringEndsWith(' - Labs  Biology - 2026-01-01.pdf', $builder->filename(format::PDF));
        $name = $builder->filename(format::CSV, content::TEXTS);
        $this->assertStringEndsWith(' - Labs  Biology - Texts - 2026-01-01.csv', $name);
    }
}
