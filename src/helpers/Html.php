<?php

declare(strict_types=1);

namespace PdfGate\Craft\helpers;

/**
 * Small helpers for the HTML and file names sent to PDFGate.
 */
final class Html
{
    private function __construct()
    {
    }

    /**
     * Adds a base tag so relative stylesheets and images load from the site.
     *
     * A page that already has a base tag, or has no head, is returned as it is.
     */
    public static function withBase(string $html, string $baseUrl): string
    {
        if ($baseUrl === '' || preg_match('/<base\s/i', $html) === 1) {
            return $html;
        }

        $base = '<base href="' . htmlspecialchars(rtrim($baseUrl, '/') . '/', ENT_QUOTES) . '">';
        $withBase = preg_replace('/<head([^>]*)>/i', '<head$1>' . $base, $html, 1);

        return $withBase ?? $html;
    }

    /**
     * A safe PDF file name, for example "about-us.pdf".
     */
    public static function pdfFilename(?string $name, string $fallback = 'entry'): string
    {
        $name = preg_replace('/[^\p{L}\p{N}._-]+/u', '-', (string) $name) ?? '';
        $name = trim($name, '-.');

        return ($name !== '' ? $name : $fallback) . '.pdf';
    }

    /**
     * Returns a file name that is not yet a key of the list, adding "-2", "-3" and so on.
     *
     * @param array<string,mixed> $taken
     */
    public static function uniqueFilename(array $taken, string $filename): string
    {
        if (!isset($taken[$filename])) {
            return $filename;
        }

        $dot = strrpos($filename, '.');
        $base = $dot === false ? $filename : substr($filename, 0, $dot);
        $extension = $dot === false ? '' : substr($filename, $dot);

        for ($i = 2; ; $i++) {
            $candidate = $base . '-' . $i . $extension;
            if (!isset($taken[$candidate])) {
                return $candidate;
            }
        }
    }
}
