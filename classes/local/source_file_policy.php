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

namespace local_coursegen\local;

/**
 * Which source files may be sent to the AI service: a course syllabus or the file of an activity.
 *
 * The filepicker only constrains the browser, so every endpoint that forwards a file applies
 * this policy on the server before a byte leaves the site. The AI service reads both kinds of
 * file the same way, as a document for the model.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_file_policy {
    /** @var string Rejection: the extension or the content is not an accepted document. */
    public const REJECT_TYPE = 'type';

    /** @var string Rejection: the file is larger than MAX_BYTES. */
    public const REJECT_SIZE = 'size';

    /** @var int Largest file accepted by the server. */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** @var string[] Extensions accepted by the server, lower case, no dot. */
    public const ACCEPTED_EXTENSIONS = ['pdf', 'docx', 'txt'];

    /**
     * @var array[] Content types legitimately sniffed from the bytes of each accepted extension.
     *
     * An empty list means the extension cannot be recognised by content
     * without false positives, and is checked by the text rule in
     * rejection_reason() instead.
     */
    protected const CONTENT_SIGNATURES = [
        'pdf' => ['application/pdf'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            // Older libmagic cannot tell the OOXML container apart from a plain zip.
            'application/zip',
        ],
        // Intentionally empty: plain text has no signature. Real documents sniff
        // as text/plain, text/html, document/unknown (source-like text) or
        // application/octet-stream (almost empty files), so requiring a
        // recognised type would reject legitimate uploads.
        'txt' => [],
    ];

    /** @var int Bytes of content inspected when looking for binary markers in a text file. */
    protected const TEXT_PROBE_BYTES = 8192;

    /**
     * Why a file must be refused, if it must.
     *
     * @param \stored_file $file File to check, a draft or a stored copy.
     * @return string|null REJECT_TYPE or REJECT_SIZE, or null when the file is accepted.
     */
    public static function rejection_reason(\stored_file $file): ?string {
        $extension = self::file_extension($file->get_filename());
        if (!in_array($extension, self::ACCEPTED_EXTENSIONS, true)) {
            return self::REJECT_TYPE;
        }

        if ((int)$file->get_filesize() > self::MAX_BYTES) {
            return self::REJECT_SIZE;
        }

        // The mimetype of a stored file is not evidence about the content: it
        // holds what file_storage::mimetype() recorded, and that is derived
        // from the file name for every known extension. Inspect the bytes.
        $path = get_file_storage()->get_file_system()->get_local_path_from_storedfile($file, true);
        $sniffed = \file_storage::mimetype_from_file($path);
        $signatures = self::CONTENT_SIGNATURES[$extension];

        if ($signatures !== []) {
            return in_array($sniffed, $signatures, true) ? null : self::REJECT_TYPE;
        }

        // Plain text has no signature, so it cannot be confirmed positively.
        // Reject only what text demonstrably is not. First, content that
        // libmagic positively identifies as one of the binary formats accepted
        // under another extension, which is the extension/content mismatch.
        if (in_array($sniffed, array_merge(...array_values(self::CONTENT_SIGNATURES)), true)) {
            return self::REJECT_TYPE;
        }

        // Second, a NUL byte, which text never carries and binaries do. Only a
        // bounded prefix is read so a file at the size limit is not loaded
        // into memory.
        $probe = @file_get_contents($path, false, null, 0, self::TEXT_PROBE_BYTES);
        if ($probe === false || strpos($probe, "\0") !== false) {
            return self::REJECT_TYPE;
        }

        return null;
    }

    /**
     * Lower-case extension of a file name, without the leading dot.
     *
     * @param string $filename File name.
     * @return string Extension, or an empty string when there is none.
     */
    public static function file_extension(string $filename): string {
        return strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
    }

    /**
     * Accepted extensions in the dotted form the filepicker API expects.
     *
     * @return string[]
     */
    public static function accepted_filepicker_types(): array {
        return array_map(static function (string $extension): string {
            return '.' . $extension;
        }, self::ACCEPTED_EXTENSIONS);
    }
}
