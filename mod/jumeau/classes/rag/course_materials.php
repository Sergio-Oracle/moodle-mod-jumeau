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

namespace mod_jumeau\rag;

/**
 * Finds the documents of a course that can be sent to RAGFlow: files of File and Folder activities,
 * Book chapters and Page contents (the latter two are sent as HTML). Videos, audio recordings and images are
 * eligible too: the Jumeaux platform turns them into text first (timestamped speech, slides and pictures described).
 *
 * Also found: the files inserted in the text of Pages and Book chapters, H5P activities (their package), subtitle
 * files (.vtt, .srt, read as text), and links (URL activities, links and embedded players in Pages and Books):
 * a link to a media file is downloaded then treated like a media of the course; a link to a video hosting site
 * (YouTube, Vimeo, Dailymotion) is indexed by its title and author, as those sites do not give their content to
 * servers.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_materials {
    /**
     * Documents of a course, indexed by their stable key.
     *
     * Each entry: itemkey, filename (name sent to RAGFlow), extension, title (activity), section, module,
     * contenthash, filesize, file (stored_file or null), html (string or null), media (video, audio, image, h5p or
     * null), url (string or null) and link (video for a hosting site, media for a media file, or null).
     *
     * @param \stdClass $course Course record.
     * @return array[] Eligible documents (see {@see self::skipped()} for those left out).
     */
    public static function list(\stdClass $course): array {
        return self::scan($course)['eligible'];
    }

    /**
     * Documents left out and why (unsupported type, too large).
     *
     * @param \stdClass $course Course record.
     * @return array[] Entries with filename and reason.
     */
    public static function skipped(\stdClass $course): array {
        return self::scan($course)['skipped'];
    }

    /**
     * Scan the course.
     *
     * @param \stdClass $course Course record.
     * @return array ['eligible' => [], 'skipped' => []]
     */
    public static function scan(\stdClass $course): array {
        global $DB;
        $eligible = [];
        $skipped = [];
        $includehidden = (bool) \mod_jumeau\config::get('includehidden', 0);
        $includerestricted = (bool) \mod_jumeau\config::get('includerestricted', 0);
        $extensions = \mod_jumeau\config::extensions();
        $maxbytes = (int) \mod_jumeau\config::get('maxfilemb', 100) * 1024 * 1024;
        $mediaextensions = \mod_jumeau\config::media_extensions();
        $maxmediabytes = (int) \mod_jumeau\config::get('maxmediamb', 500) * 1024 * 1024;
        $minimagebytes = (int) \mod_jumeau\config::get('minimagekb', 20) * 1024;
        $indexlinks = (bool) \mod_jumeau\config::get('indexlinks', 1);
        $modinfo = get_fast_modinfo($course);
        $fs = get_file_storage();

        $consider = function (array $item) use (
            &$eligible,
            &$skipped,
            $extensions,
            $maxbytes,
            $mediaextensions,
            $maxmediabytes,
            $minimagebytes
) {
            $item += ['url' => null, 'link' => null];
            $item['media'] = null;
            if (isset($eligible[$item['itemkey']])) {
                return; // Same link or file met twice (two pages): sent once.
            }
            if ($item['link'] === 'video') {
                $eligible[$item['itemkey']] = $item; // Hosted video: indexed by its title and author.
            } else if (in_array($item['extension'], \mod_jumeau\config::SUBTITLE_EXTENSIONS, true) && $item['file']) {
                if ($item['filesize'] > $maxbytes) {
                    $skipped[] = ['filename' => $item['filename'], 'reason' => 'size'];
                } else {
                    // Subtitles: read as timestamped text, sent as a .txt document.
                    $item['html'] = self::subtitles_text($item['file']->get_content());
                    $item['filename'] = self::clean_name(pathinfo($item['filename'], PATHINFO_FILENAME) . ' ('
                        . get_string('mediakind_subtitles', 'mod_jumeau') . ').txt');
                    $item['file'] = null;
                    $eligible[$item['itemkey']] = $item;
                }
            } else if (in_array($item['extension'], $mediaextensions, true) && ($item['file'] || $item['url'])) {
                $kind = \mod_jumeau\config::media_kind($item['extension']);
                if ($item['filesize'] > $maxmediabytes) {
                    $skipped[] = ['filename' => $item['filename'], 'reason' => 'size'];
                } else if ($kind === 'image' && !empty($item['inserted']) && $item['filesize'] < $minimagebytes) {
                    $skipped[] = ['filename' => $item['filename'], 'reason' => 'small']; // Icon, bullet, decoration.
                } else {
                    $item['media'] = $kind;
                    $eligible[$item['itemkey']] = $item;
                }
            } else if ($item['url']) {
                return; // A link to a web page or a document is not followed.
            } else if (!in_array($item['extension'], $extensions, true)) {
                $skipped[] = ['filename' => $item['filename'], 'reason' => 'type'];
            } else if ($item['filesize'] > $maxbytes) {
                $skipped[] = ['filename' => $item['filename'], 'reason' => 'size'];
            } else {
                $eligible[$item['itemkey']] = $item;
            }
        };

        foreach ($modinfo->get_cms() as $cm) {
            if (
                $cm->deletioninprogress || !in_array(
                    $cm->modname,
                    ['resource', 'folder', 'book', 'page', 'url', 'h5pactivity'],
                    true
                )
            ) {
                continue;
            }
            $section = $cm->get_section_info();
            if (!$includehidden && (!$cm->visible || !$section->visible)) {
                continue; // Hidden from students: drafts, unpublished answer keys.
            }
            if (!$includerestricted && (!empty($cm->availability) || !empty($section->availability))) {
                continue; // Access restrictions (group, date, grade...) cannot be applied to what the AI quotes.
            }
            $context = \context_module::instance($cm->id);
            $sectionname = get_section_name($course, $section);
            $base = ['title' => $cm->name, 'section' => $sectionname, 'module' => (string) $cm->get_module_type_name()];
            // Files inserted in the text of a Page or of visible Book chapters (images, videos, documents).
            $inserted = function (string $component, string $area, ?array $itemids) use ($fs, $context, $base, $consider) {
                $files = $fs->get_area_files($context->id, $component, $area, false, 'itemid, filepath, filename', false);
                foreach ($files as $file) {
                    if ($itemids !== null && !in_array((int) $file->get_itemid(), $itemids, true)) {
                        continue;
                    }
                    $consider($base + self::file_item($file) + ['inserted' => true]);
                }
            };
            $links = function (string $html) use ($base, $consider, $indexlinks) {
                if (!$indexlinks) {
                    return;
                }
                foreach (self::links_in($html) as $url) {
                    if ($item = self::link_item($url, $base['title'])) {
                        $consider($base + $item);
                    }
                }
            };

            if ($cm->modname === 'url') {
                $url = $DB->get_field('url', 'externalurl', ['id' => $cm->instance]);
                if ($indexlinks && $url && ($item = self::link_item((string) $url, $cm->name, true))) {
                    $consider($base + $item);
                }
            } else if ($cm->modname === 'h5pactivity') {
                // The package holds the texts, questions and media of the activity: read by the platform.
                foreach ($fs->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id', false) as $file) {
                    $item = self::file_item($file);
                    $item['filename'] = self::clean_name($cm->name . '.h5p');
                    $consider($base + $item);
                    break;
                }
            } else if ($cm->modname === 'resource' || $cm->modname === 'folder') {
                $order = $cm->modname === 'resource' ? 'sortorder DESC, id ASC' : 'filepath, filename';
                $files = $fs->get_area_files($context->id, 'mod_' . $cm->modname, 'content', 0, $order, false);
                if ($cm->modname === 'resource') {
                    $files = array_slice($files, 0, 1); // Only the main file.
                }
                foreach ($files as $file) {
                    $consider($base + [
                        'itemkey' => $file->get_pathnamehash(),
                        'filename' => self::clean_name($file->get_filename()),
                        'extension' => strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)),
                        'contenthash' => $file->get_contenthash(),
                        'filesize' => (int) $file->get_filesize(),
                        'file' => $file,
                        'html' => null,
                    ]);
                }
            } else if ($cm->modname === 'book') {
                $chapters = $DB->get_records('book_chapters', ['bookid' => $cm->instance, 'hidden' => 0], 'pagenum');
                $inserted('mod_book', 'chapter', array_map('intval', array_keys($chapters)));
                foreach ($chapters as $chapter) {
                    $links($chapter->content);
                    $html = self::html_page($chapter->title, $chapter->content, (int) $chapter->contentformat, $context);
                    $consider($base + [
                        'itemkey' => 'book:' . $chapter->id,
                        'filename' => self::clean_name($cm->name . ' - ' . $chapter->title . '.html'),
                        'extension' => 'html',
                        'contenthash' => sha1($html),
                        'filesize' => strlen($html),
                        'file' => null,
                        'html' => $html,
                    ]);
                }
            } else {
                $page = $DB->get_record('page', ['id' => $cm->instance], 'id, name, content, contentformat');
                $inserted('mod_page', 'content', null);
                if ($page) {
                    $links($page->content);
                }
                if ($page && trim(strip_tags($page->content)) !== '') {
                    $html = self::html_page($page->name, $page->content, (int) $page->contentformat, $context);
                    $consider($base + [
                        'itemkey' => 'page:' . $cm->id,
                        'filename' => self::clean_name($page->name . '.html'),
                        'extension' => 'html',
                        'contenthash' => sha1($html),
                        'filesize' => strlen($html),
                        'file' => null,
                        'html' => $html,
                    ]);
                }
            }
        }
        return ['eligible' => $eligible, 'skipped' => $skipped];
    }

    /**
     * Entry of a stored file.
     *
     * @param \stored_file $file File.
     * @return array
     */
    private static function file_item(\stored_file $file): array {
        return [
            'itemkey' => $file->get_pathnamehash(),
            'filename' => self::clean_name($file->get_filename()),
            'extension' => strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)),
            'contenthash' => $file->get_contenthash(),
            'filesize' => (int) $file->get_filesize(),
            'file' => $file,
            'html' => null,
        ];
    }

    /**
     * Addresses linked or embedded in a text (links, players, video and audio sources).
     *
     * @param string $html Text of a Page or Book chapter.
     * @return string[] Absolute http(s) addresses, in order, without duplicates.
     */
    public static function links_in(string $html): array {
        preg_match_all('~\\b(?:href|src|data-src)\\s*=\\s*["\']([^"\'<>\\s]+)["\']~i', $html, $m);
        $urls = [];
        foreach ($m[1] as $url) {
            $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('~^https?://~i', $url) && !str_contains($url, '/pluginfile.php/') && !in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    /**
     * Hosting site of a video page (YouTube, Vimeo, Dailymotion), or null.
     *
     * @param string $url Address.
     * @return string|null youtube, vimeo or dailymotion.
     */
    public static function video_host(string $url): ?string {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('~^(www\\.|m\\.)~', '', $host);
        if (in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
            return 'youtube';
        }
        if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
            return 'vimeo';
        }
        if ($host === 'dailymotion.com' || $host === 'dai.ly' || $host === 'geo.dailymotion.com') {
            return 'dailymotion';
        }
        return null;
    }

    /**
     * Entry of a link worth indexing: a video page of a hosting site, or a media file. Null otherwise.
     *
     * @param string $url Address.
     * @param string $title Activity that holds the link.
     * @param bool $own The link is the activity itself (URL activity): its name is the document name.
     * @return array|null
     */
    public static function link_item(string $url, string $title, bool $own = false): ?array {
        $url = trim($url);
        if (!preg_match('~^https?://~i', $url) || \core_text::strlen($url) > 2000) {
            return null;
        }
        $item = ['itemkey' => 'url:' . sha1($url), 'contenthash' => sha1($url), 'filesize' => 0, 'file' => null,
            'html' => null, 'url' => $url];
        if ($host = self::video_host($url)) {
            $label = get_string('mediakind_onlinevideo', 'mod_jumeau');
            $name = $own ? $title : $title . ' - ' . $host . ' ' . substr(sha1($url), 0, 6);
            return $item + ['link' => 'video', 'extension' => 'txt', 'filename' => self::clean_name("$name ($label).txt")];
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!\mod_jumeau\config::media_kind($extension)) {
            return null;
        }
        $name = urldecode(basename($path)) ?: $title . '.' . $extension;
        return $item + ['link' => 'media', 'extension' => $extension, 'filename' => self::clean_name($name)];
    }

    /**
     * Subtitles (WebVTT or SubRip) as timestamped text: "[mm:ss] words".
     *
     * @param string $content File content.
     * @return string
     */
    public static function subtitles_text(string $content): string {
        $content = preg_replace('~^\\xEF\\xBB\\xBF~', '', str_replace(["\r\n", "\r"], "\n", $content));
        $lines = [];
        $previous = '';
        foreach (preg_split('~\\n\\s*\\n~', $content) as $block) {
            $rows = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
            $time = null;
            $words = [];
            foreach ($rows as $row) {
                if (preg_match('~^(?:(\\d+):)?(\\d{1,2}):(\\d{2})[.,]\\d+\\s*-->~', $row, $t)) {
                    $seconds = (int) $t[1] * 3600 + (int) $t[2] * 60 + (int) $t[3];
                    $time = $seconds >= 3600 ? sprintf(
                        '%d:%02d:%02d',
                        intdiv($seconds, 3600),
                        intdiv($seconds % 3600, 60),
                        $seconds % 60
                    ) : sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
                } else if ($time !== null) {
                    $words[] = trim(html_entity_decode(strip_tags($row), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
            $text = trim(preg_replace('~\\s+~', ' ', implode(' ', $words)));
            if ($time !== null && $text !== '' && $text !== $previous) {
                $lines[] = "[$time] $text";
                $previous = $text;
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Wrap activity content as a standalone HTML document.
     *
     * @param string $title Title.
     * @param string $content Stored content.
     * @param int $format Moodle text format.
     * @param \context $context Context for text formatting.
     * @return string
     */
    private static function html_page(string $title, string $content, int $format, \context $context): string {
        if ($format !== FORMAT_HTML) {
            $content = format_text($content, $format, ['context' => $context, 'noclean' => true, 'filter' => false]);
        }
        $safe = s($title);
        return "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>$safe</title></head>"
            . "<body><h1>$safe</h1>$content</body></html>";
    }

    /**
     * File name safe for RAGFlow and readable in cited sources.
     *
     * @param string $name Raw name.
     * @return string
     */
    public static function clean_name(string $name): string {
        $name = trim(preg_replace('~[\\\\/:*?"<>|\r\n]+~', ' ', $name));
        return \core_text::substr($name, -200);
    }
}
