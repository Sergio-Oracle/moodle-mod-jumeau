<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_jumeau;

use mod_jumeau\rag\ragflow_client;
use mod_jumeau\rag\ragflow_exception;

/**
 * Plugin settings: the Jumeaux platform (twins, conversations) and the RAGFlow engine (course documents).
 * Both keys are stored encrypted. Nothing is tied to one institution: each site types its own addresses.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string Default extensions sent to RAGFlow. */
    public const DEFAULT_EXTENSIONS = 'pdf,docx,doc,pptx,ppt,txt,md,html,htm';

    /** @var string Videos, audio recordings, images and H5P activities turned into text by the platform first. */
    public const DEFAULT_MEDIA_EXTENSIONS = 'mp4,m4v,mov,webm,mkv,mp3,wav,m4a,aac,ogg,oga,opus,flac,png,jpg,jpeg,gif,webp,h5p';

    /** @var string[] Subtitle files, read as timestamped text. */
    public const SUBTITLE_EXTENSIONS = ['vtt', 'srt'];

    /**
     * @var string[] Media RAGFlow can index itself (picture parser: images with OCR and a vision model, videos with a
     * vision model; audio parser: a speech-to-text model). Other formats are not accepted by RAGFlow.
     */
    public const RAGFLOW_MEDIA = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'webp', 'wav', 'mp3', 'aac', 'flac',
        'ogg', 'mp4', 'mov', 'mkv', 'avi', 'mpeg', 'mpg', 'wmv'];

    /** @var string[] Kind of each media extension. */
    public const MEDIA_KINDS = [
        'mp4' => 'video', 'm4v' => 'video', 'mov' => 'video', 'webm' => 'video', 'mkv' => 'video', 'avi' => 'video',
        'ogv' => 'video', 'mpeg' => 'video', 'mpg' => 'video',
        'mp3' => 'audio', 'wav' => 'audio', 'm4a' => 'audio', 'aac' => 'audio', 'ogg' => 'audio', 'oga' => 'audio',
        'opus' => 'audio', 'flac' => 'audio', 'wma' => 'audio',
        'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'gif' => 'image', 'webp' => 'image', 'bmp' => 'image',
        'tif' => 'image', 'tiff' => 'image',
        'h5p' => 'h5p',
    ];

    /**
     * Read a setting.
     *
     * @param string $name Setting name.
     * @param mixed $default Value when unset.
     * @return mixed
     */
    public static function get(string $name, $default = null) {
        $value = get_config('mod_jumeau', $name);
        return ($value === false || $value === null || $value === '') ? $default : $value;
    }

    /**
     * Decrypted secret setting, or '' when none.
     *
     * @param string $name Setting name (jumeauxkey or ragflowkey).
     * @return string
     */
    public static function secret(string $name): string {
        $stored = (string) get_config('mod_jumeau', $name);
        if ($stored === '') {
            return '';
        }
        try {
            return \core\encryption::decrypt($stored);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Store a secret setting encrypted, with its last four characters as a hint.
     *
     * @param string $name Setting name.
     * @param string $value Clear value.
     */
    public static function set_secret(string $name, string $value): void {
        set_config($name, $value === '' ? '' : \core\encryption::encrypt($value), 'mod_jumeau');
        set_config($name . 'hint', $value === '' ? '' : substr($value, -4), 'mod_jumeau');
    }

    /**
     * Is the Jumeaux platform configured?
     *
     * @return bool
     */
    public static function has_platform(): bool {
        return self::get('jumeauxurl') !== null && self::secret('jumeauxkey') !== '';
    }

    /**
     * Is a RAGFlow engine configured (course documents)?
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return self::get('ragflowurl') !== null && self::secret('ragflowkey') !== '';
    }

    /**
     * Client of the Jumeaux platform.
     *
     * @return jumeaux_client
     * @throws jumeaux_exception When nothing is configured.
     */
    public static function platform(): jumeaux_client {
        if (!self::has_platform()) {
            throw new jumeaux_exception(get_string('error_noplatform', 'mod_jumeau'));
        }
        return new jumeaux_client((string) self::get('jumeauxurl'), self::secret('jumeauxkey'));
    }

    /**
     * Client of the RAGFlow engine.
     *
     * @return ragflow_client
     * @throws ragflow_exception When nothing is configured.
     */
    public static function client(): ragflow_client {
        if (!self::is_configured()) {
            throw new ragflow_exception(get_string('error_notconfigured', 'mod_jumeau'));
        }
        return new ragflow_client((string) self::get('ragflowurl'), self::secret('ragflowkey'));
    }

    /**
     * Readable message for a failed HTTP call. Moodle's HTTP security layer only says "URL blocked":
     * say which host and port to allow instead.
     *
     * @param \Throwable $e Exception raised by the HTTP client.
     * @param string $url Address that was called.
     * @return string
     */
    public static function http_error_message(\Throwable $e, string $url): string {
        if ($e->getMessage() === get_string('curlsecurityurlblocked', 'admin')) {
            $parts = parse_url($url) ?: [];
            $port = $parts['port'] ?? (($parts['scheme'] ?? 'https') === 'http' ? 80 : 443);
            return get_string('error_blocked', 'mod_jumeau', ($parts['host'] ?? '?') . ':' . $port);
        }
        return $e->getMessage();
    }

    /**
     * Extensions accepted for indexing.
     *
     * @return string[]
     */
    public static function extensions(): array {
        $raw = (string) self::get('extensions', self::DEFAULT_EXTENSIONS);
        return array_values(array_filter(array_map(fn($e) => strtolower(trim($e, " .\t")), explode(',', $raw))));
    }

    /**
     * Media extensions to turn into text (lower case, without dot), limited to the kinds the platform handles.
     *
     * @return string[]
     */
    public static function media_extensions(): array {
        $raw = (string) self::get('mediaextensions', self::DEFAULT_MEDIA_EXTENSIONS);
        $list = array_map(fn($e) => strtolower(trim($e, " .\t")), explode(',', $raw));
        return array_values(array_filter($list, fn($e) => isset(self::MEDIA_KINDS[$e])));
    }

    /**
     * Whether the original media file is also sent to RAGFlow, to be indexed by its own models.
     *
     * @param string $extension Extension without dot.
     * @return bool
     */
    public static function send_raw_media(string $extension): bool {
        return (bool) self::get('rawmedia', 1) && in_array(strtolower($extension), self::RAGFLOW_MEDIA, true);
    }

    /**
     * Kind of a media file: video, audio, image or h5p (null for a document).
     *
     * @param string $extension Extension without dot.
     * @return string|null
     */
    public static function media_kind(string $extension): ?string {
        return self::MEDIA_KINDS[strtolower($extension)] ?? null;
    }
}
