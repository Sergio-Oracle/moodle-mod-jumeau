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
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_materials {
    /**
     * Documents of a course, indexed by their stable key.
     *
     * Each entry: itemkey, filename (name sent to RAGFlow), extension, title (activity), section, module,
     * contenthash, filesize, file (stored_file or null), html (string or null), media (video, audio, image or null).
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
        $modinfo = get_fast_modinfo($course);
        $fs = get_file_storage();

        $consider = function (array $item) use (
            &$eligible,
            &$skipped,
            $extensions,
            $maxbytes,
            $mediaextensions,
            $maxmediabytes
) {
            $item['media'] = null;
            if (in_array($item['extension'], $mediaextensions, true) && $item['file']) {
                if ($item['filesize'] > $maxmediabytes) {
                    $skipped[] = ['filename' => $item['filename'], 'reason' => 'size'];
                } else {
                    $item['media'] = \mod_jumeau\config::media_kind($item['extension']);
                    $eligible[$item['itemkey']] = $item;
                }
            } else if (!in_array($item['extension'], $extensions, true)) {
                $skipped[] = ['filename' => $item['filename'], 'reason' => 'type'];
            } else if ($item['filesize'] > $maxbytes) {
                $skipped[] = ['filename' => $item['filename'], 'reason' => 'size'];
            } else {
                $eligible[$item['itemkey']] = $item;
            }
        };

        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->deletioninprogress || !in_array($cm->modname, ['resource', 'folder', 'book', 'page'], true)) {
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

            if ($cm->modname === 'resource' || $cm->modname === 'folder') {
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
                foreach ($chapters as $chapter) {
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
