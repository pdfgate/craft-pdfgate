<?php

declare(strict_types=1);

namespace PdfGate\Craft\variables;

use Craft;
use craft\elements\Entry;
use craft\helpers\UrlHelper;
use PdfGate\Craft\helpers\DownloadToken;
use PdfGate\Craft\Plugin;

/**
 * Template access to the plugin, as craft.pdfgate.
 */
class PdfGateVariable
{
    /**
     * A link that downloads the entry as a PDF, or null when it cannot be served.
     *
     * Null means no usable API key is set, the download route is turned off, or
     * the entry is not live, so a template can leave the link out.
     *
     *     {% set pdfUrl = craft.pdfgate.downloadUrl(entry) %}
     *     {% if pdfUrl %}<a href="{{ pdfUrl }}">Download as PDF</a>{% endif %}
     */
    public function downloadUrl(mixed $entry): ?string
    {
        $plugin = Plugin::getInstance();

        if (
            !$entry instanceof Entry
            || !$entry->id
            || !$plugin->getSettings()->downloadRoute
            || !$plugin->api->isConfigured()
            || !$plugin->entryPdf->canServePublicly($entry)
        ) {
            return null;
        }

        $securityKey = (string) Craft::$app->getConfig()->getGeneral()->securityKey;

        return UrlHelper::siteUrl(
            'pdfgate/entries/' . $entry->id,
            [DownloadToken::PARAM => DownloadToken::create($securityKey, (int) $entry->id, (int) $entry->siteId)],
            null,
            $entry->siteId
        );
    }

    /**
     * Whether a usable API key is set.
     */
    public function isConfigured(): bool
    {
        return Plugin::getInstance()->api->isConfigured();
    }
}
