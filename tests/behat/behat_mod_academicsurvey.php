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

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalNotNeeded
// No MOODLE_INTERNAL check here, because Behat loads this file before Moodle.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the pages of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_academicsurvey extends behat_base {
    /**
     * Choose a file in an ordinary file field, which Moodle's own steps cannot fill in.
     *
     * The page gets the content from a script, because the driver of Moodle 4.5 cannot send files to Selenium 4.
     *
     * @When I choose the file :path in the survey field :label
     * @param string $path Path of the file, from the folder of Moodle.
     * @param string $label Label of the field.
     */
    public function i_choose_the_file_in_the_survey_field(string $path, string $label): void {
        global $CFG;
        $name = json_encode(basename($path));
        $content = json_encode(base64_encode(file_get_contents("$CFG->dirroot/$path")));
        $script = <<<JS
            const field = {{ELEMENT}};
            const bytes = Uint8Array.from(atob($content), character => character.charCodeAt(0));
            const data = new DataTransfer();
            data.items.add(new File([bytes], $name));
            field.files = data.files;
            field.dispatchEvent(new Event('change', {bubbles: true}));
        JS;
        $this->execute_js_on_node($this->find_field($label), $script);
        $this->wait_for_pending_js();
    }

    /**
     * Scroll to the top, so that the bar of the page does not cover anything.
     *
     * Accessibility checks report buttons that are partly below the bar as too small.
     *
     * @When I scroll to the top of the survey page
     */
    public function i_scroll_to_the_top_of_the_survey_page(): void {
        $script = <<<JS
            for (let element = {{ELEMENT}}; element; element = element.parentElement) {
                element.scrollTop = 0;
            }
        JS;
        $this->execute_js_on_node($this->find('css', '[data-academicsurvey-region="app"]'), $script);
    }

    /**
     * Download the export that is chosen on the page of results, and look for a text in it.
     *
     * Moodle 5.0 can only download from links in its own steps, not from the button of a form.
     *
     * @Then the export of the survey should contain :text
     * @param string $text The text.
     */
    public function the_export_of_the_survey_should_contain(string $text): void {
        if (!str_contains($this->download_export(), $text)) {
            throw new ExpectationException("The export does not contain '$text'.", $this->getSession());
        }
    }

    /**
     * Download the export that is chosen on the page of results, and make sure that a text is not in it.
     *
     * @Then the export of the survey should not contain :text
     * @param string $text The text.
     */
    public function the_export_of_the_survey_should_not_contain(string $text): void {
        if (str_contains($this->download_export(), $text)) {
            throw new ExpectationException("The export contains '$text'.", $this->getSession());
        }
    }

    /**
     * Download the export that is chosen on the page of results.
     *
     * @return string
     */
    private function download_export(): string {
        $form = $this->find_button('Download')->find('xpath', '/ancestor::form[1]');
        $params = [];
        foreach ($form->findAll('css', 'input[type="hidden"]') as $input) {
            $params[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $headers = ['Cookie' => 'MoodleSession=' . $this->getSession()->getCookie('MoodleSession')];
        $content = download_file_content($form->getAttribute('action'), $headers, $params);
        if (!is_string($content)) {
            throw new ExpectationException('The export could not be downloaded.', $this->getSession());
        }
        return $content;
    }
}
