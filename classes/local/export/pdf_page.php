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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/pdflib.php');

/**
 * Pages of a summary: headings, paragraphs, tables with bars and images. All texts are plain texts.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdf_page {
    /** @var float Width of the texts in front of the bars, in millimetres. */
    private const LABEL_WIDTH = 75;

    /** @var float Width of a full bar. */
    private const BAR_WIDTH = 60;

    /** @var float Height of a bar. */
    private const BAR_HEIGHT = 4;

    /** @var int[] Colour of the bars, as red, green and blue. */
    private const COLOUR = [15, 108, 191];

    /** @var int[] Colour of remarks. */
    private const MUTED = [90, 90, 90];

    /** @var int Margin of a page. */
    private const MARGIN = 15;

    /** @var int Space at the end of a page that a heading must not be alone in. */
    private const KEEP = 35;

    /** @var string Letters that the usual font for PDF files does not have. */
    private const OTHER_SCRIPTS = '/[\p{Arabic}\p{Thaana}\p{Gujarati}\p{Oriya}\p{Tamil}\p{Sinhala}\p{Thai}\p{Ethiopic}]/u';

    /** @var \pdf Document. */
    private readonly \pdf $pdf;

    /** @var string Usual font. */
    private readonly string $font;

    /**
     * Constructor.
     *
     * @param string $title Title of the document.
     */
    public function __construct(string $title) {
        $this->pdf = new \pdf();
        $this->pdf->SetTitle($title);
        $this->pdf->setPrintHeader(false);
        $this->pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $this->pdf->SetFooterMargin(self::MARGIN);
        $this->pdf->SetAutoPageBreak(true, self::MARGIN + 7);
        $this->font = (string) array_key_first($this->pdf->get_export_fontlist());
        $this->pdf->setFooterFont([$this->font, '', 8]);
        $this->pdf->setRTL(right_to_left());
        $this->pdf->AddPage();
    }

    /**
     * Write a heading.
     *
     * @param string $text Text.
     * @param int $size Size of the font.
     */
    public function heading(string $text, int $size = 12): void {
        if ($this->pdf->GetY() > $this->pdf->getPageHeight() - self::MARGIN - self::KEEP) {
            $this->pdf->AddPage();
        }
        $this->pdf->Ln(3);
        $this->write($text, $size, 'B');
    }

    /**
     * Write a paragraph.
     *
     * @param string $text Text.
     */
    public function paragraph(string $text): void {
        $this->write($text, 10);
    }

    /**
     * Write a remark.
     *
     * @param string $text Text.
     */
    public function remark(string $text): void {
        $this->pdf->SetTextColor(...self::MUTED);
        $this->write($text, 9);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Write a line with a bar.
     *
     * @param string $label Text.
     * @param float $share Length of the bar, from 0 to 1.
     * @param string $value Text after the bar.
     */
    public function bar(string $label, float $share, string $value): void {
        $label = self::printable($label);
        $this->pdf->SetFont($this->font($label), '', 9);
        $height = max(6, $this->pdf->getStringHeight(self::LABEL_WIDTH, $label));
        if ($this->pdf->GetY() + $height > $this->pdf->getPageHeight() - $this->pdf->getBreakMargin()) {
            $this->pdf->AddPage();
        }
        $top = $this->pdf->GetY();
        $this->pdf->MultiCell(self::LABEL_WIDTH, $height, $label, 0, '', false, 0);
        $width = self::BAR_WIDTH * min(1, max(0, $share));
        $this->pdf->SetFillColor(...self::COLOUR);
        // A cell without a width would reach to the end of the line.
        if ($width > 0) {
            $this->pdf->Cell($width, self::BAR_HEIGHT, '', 0, 0, '', true);
        }
        if ($width < self::BAR_WIDTH) {
            $this->pdf->Cell(self::BAR_WIDTH - $width, self::BAR_HEIGHT);
        }
        $this->pdf->SetFont($this->font, '', 9);
        $this->pdf->Cell(0, self::BAR_HEIGHT, " $value", 0, 1);
        $this->pdf->SetY($top + $height);
    }

    /**
     * Write a table with equal columns, except for the first one.
     *
     * @param string[] $header Names of the columns.
     * @param string[][] $rows Texts by row.
     */
    public function table(array $header, array $rows): void {
        $width = 65 / max(1, count($header) - 1);
        $line = static fn(array $cells, string $tag): string => '<tr nobr="true">' . implode('', array_map(
            static fn(int $i, string $text): string => sprintf(
                '<%s width="%s%%"%s>%s</%1$s>',
                $tag,
                $i ? sprintf('%.2F', $width) : 35,
                $i ? ' align="center"' : '',
                $tag === 'th' ? '<b>' . s($text) . '</b>' : s($text)
            ),
            array_keys($cells),
            $cells
        )) . '</tr>';
        $body = implode('', array_map(static fn(array $row): string => $line($row, 'td'), $rows));
        $html = self::printable(
            '<table border="0.1" cellpadding="3"><thead>' . $line($header, 'th') . "</thead><tbody>$body</tbody></table>"
        );
        $this->pdf->SetFont($this->font($html), '', 9);
        $this->pdf->writeHTML($html, true, false, false, false, '');
    }

    /**
     * Show an image.
     *
     * @param string $png Content.
     * @param float $ratio Height divided by width.
     */
    public function image(string $png, float $ratio): void {
        $width = min(120, 150 / $ratio);
        if ($this->pdf->GetY() + $width * $ratio > $this->pdf->getPageHeight() - $this->pdf->getBreakMargin()) {
            $this->pdf->AddPage();
        }
        $this->pdf->Image("@$png", null, null, $width, $width * $ratio, 'PNG', '', 'N');
        $this->pdf->Ln(2);
    }

    /**
     * Save the document.
     *
     * @param string $path Path of the new file.
     */
    public function save(string $path): void {
        file_put_contents($path, $this->pdf->Output('', 'S'));
    }

    /**
     * Write a text over the whole width.
     *
     * @param string $text Text.
     * @param int $size Size of the font.
     * @param string $style Style of the font.
     */
    private function write(string $text, int $size, string $style = ''): void {
        $text = self::printable($text);
        $this->pdf->SetFont($this->font($text), $style, $size);
        $this->pdf->MultiCell(0, 0, $text, 0, '', false, 1);
        $this->pdf->Ln(1);
    }

    /**
     * Font that has the letters of a text. A font chosen by the site is used for all texts.
     *
     * @param string $text Text.
     * @return string
     */
    private function font(string $text): string {
        global $CFG;
        return empty($CFG->pdfexportfont) && preg_match(self::OTHER_SCRIPTS, $text) ? 'freeserif' : $this->font;
    }

    /**
     * Show a box for emojis, and for Chinese, Japanese and Korean characters without a font of the site. The fonts of Moodle do
     * not have them, and next to Arabic letters the PDF library fails.
     *
     * @param string $text Text.
     * @return string
     */
    private static function printable(string $text): string {
        global $CFG;
        $missing = empty($CFG->pdfexportfont) ? '\x{3400}-\x{9FFF}\x{AC00}-\x{D7A3}\x{E000}-\x{F8FF}' : '';
        return preg_replace("/[{$missing}\\x{10000}-\\x{10FFFF}]/u", "\u{25A1}", $text) ?? $text;
    }
}
