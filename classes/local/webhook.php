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

use core\http_client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * Sends something to another server, if the administrator allows it.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class webhook {
    /** @var int Seconds to wait for an answer. */
    private const TIMEOUT = 10;

    /**
     * Whether the site sends anything to other servers.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return get_config('mod_academicsurvey', 'webhooks') && self::hosts();
    }

    /**
     * Whether the site sends something to an address.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_allowed(string $url): bool {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (!self::is_enabled() || ($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user'])) {
            return false;
        }
        foreach (self::hosts() as $allowed) {
            // With *.example.com, all names below example.com are allowed.
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Send something as JSON. The list of blocked hosts of the site applies too, and redirects are not followed, because they
     * could lead to a host that is not allowed.
     *
     * @param string $url Address.
     * @param array $content Content.
     * @throws \moodle_exception If the other server did not accept it.
     */
    public static function send(string $url, array $content): void {
        $host = (string) parse_url($url, PHP_URL_HOST);
        try {
            $status = \core\di::get(http_client::class)->request('POST', $url, [
                RequestOptions::JSON => $content,
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::CONNECT_TIMEOUT => self::TIMEOUT,
            ])->getStatusCode();
        } catch (GuzzleException $exception) {
            // The message of the exception has the whole address, which can contain a password for the other server.
            throw new \moodle_exception('error:webhook', 'mod_academicsurvey', '', $host, get_class($exception));
        }
        if ($status < 200 || $status > 299) {
            throw new \moodle_exception('error:webhook', 'mod_academicsurvey', '', $host, "Status $status");
        }
    }

    /**
     * Hosts from the settings.
     *
     * @return string[]
     */
    private static function hosts(): array {
        $hosts = strtolower((string) get_config('mod_academicsurvey', 'webhookhosts'));
        return preg_split('/[\s,]+/', $hosts, -1, PREG_SPLIT_NO_EMPTY);
    }
}
