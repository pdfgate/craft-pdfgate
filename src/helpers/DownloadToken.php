<?php

declare(strict_types=1);

namespace PdfGate\Craft\helpers;

/**
 * Signs public download links so only links created by the plugin work.
 */
final class DownloadToken
{
    /**
     * The query parameter that carries the signature.
     */
    public const PARAM = 'signature';

    private function __construct()
    {
    }

    public static function create(string $securityKey, int $entryId, int $siteId): string
    {
        return hash_hmac('sha256', 'pdfgate-entry|' . $entryId . '|' . $siteId, $securityKey);
    }

    public static function isValid(string $securityKey, int $entryId, int $siteId, ?string $token): bool
    {
        if ($securityKey === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals(self::create($securityKey, $entryId, $siteId), $token);
    }
}
