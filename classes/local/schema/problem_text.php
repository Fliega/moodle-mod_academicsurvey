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

namespace mod_academicsurvey\local\schema;

/**
 * Explains a problem to the person who edits the questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class problem_text {
    /** @var string[] Names of texts by pattern of code and path, the first that fits counts. */
    private const TEXTS = [
        '/^toofew pages$/' => 'noquestions',
        '/^toofew .*\.options$/' => 'fewoptions',
        '/^toofew .*\.columns$/' => 'fewcolumns',
        '/^toofew /' => 'fewrows',
        '/^blank .*\.options\.\d+\.label$/' => 'blankoption',
        '/^blank .*\.rows\.\d+\.label$/' => 'blankrow',
        '/^blank .*\.columns\.\d+\.label$/' => 'blankcolumn',
        '/^blank .*questions\.\d+\.label$/' => 'blankquestion',
        '/^blank .*\.config\.image$/' => 'blankimage',
        '/^blank .*\.config\.imageAlt$/' => 'blankimagealt',
        '/^noimage /' => 'noimage',
        '/^invalid .*\.config\.types\.\d+$/' => 'filetype',
        '/^blank quotas\.\d+\.rule$/' => 'limitrule',
        '/^blank hiddenVariables/' => 'blanksource',
        '/^blank quotas/' => 'limitname',
        '/^blank actions/' => 'blankmessage',
        '/^blank /' => 'blank',
        '/^duplicate /' => 'duplicate',
        '/^reserved /' => 'reserved',
        '/^range .*\.config\.max$/' => 'scale',
        '/^range .*\.config\.step$/' => 'step',
        '/^range quotas/' => 'limitsize',
        '/^range /' => 'range',
        '/^(invalid|missing) .*\.key$/' => 'key',
        '/^invalid .*(visibleIf|formula|triggerIf|rule)$/' => 'rule',
        '/^invalid .*\.validation\.(min|max)$/' => 'limit',
        '/^pattern /' => 'pattern',
        '/^invalid actions\.\d+\.url$/' => 'url',
        '/^(invalid|missing) quotas\.\d+\.target$/' => 'limittarget',
        '/^order quotas/' => 'limitorder',
        '/^order .*(visibleIf|formula)$/' => 'orderrule',
        '/^order /' => 'ordertext',
        '/^reference quotas\.\d+\.page$/' => 'limitpage',
        '/^reference .*(visibleIf|formula|triggerIf|rule)$/' => 'referencerule',
        '/^reference /' => 'referencetext',
        '/^anonymity actions/' => 'anonymousmessage',
        '/^anonymity /' => 'anonymity',
        '/^norole /' => 'norole',
        '/^nowebhook /' => 'nowebhook',
        '/^toolarge /' => 'toolarge',
        '/^typechanged /' => 'typechanged',
        '/^locked quotas/' => 'limitlocked',
        '/^locked /' => 'locked',
        '/^lockedmissing /' => 'lockedmissing',
    ];

    /**
     * Text for a problem.
     *
     * @param problem $problem Problem.
     * @return string
     */
    public static function get(problem $problem): string {
        // Entries of lists are counted from 1.
        $number = preg_match('/\.(\d+)\.\w+$/', $problem->path, $match) ? (int) $match[1] + 1 : 0;
        foreach (self::TEXTS as $pattern => $name) {
            if (preg_match($pattern, "$problem->code $problem->path")) {
                return get_string("problem:$name", 'mod_academicsurvey', $number);
            }
        }
        return get_string('problem:other', 'mod_academicsurvey', $problem->path);
    }
}
