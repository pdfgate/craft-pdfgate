<?php

declare(strict_types=1);

namespace PdfGate\Craft\services;

use Craft;
use craft\elements\Entry;
use craft\web\View;
use PdfGate\Craft\helpers\Html;
use PdfGate\Craft\models\Settings;
use PdfGate\Craft\Plugin;
use yii\base\Component;

/**
 * Renders a Craft entry to a PDF with the PDFGate generate endpoint.
 */
class EntryPdf extends Component
{
    /**
     * Says why an entry cannot be exported, or returns null when it can.
     *
     * Both sources need a section with URLs and a template for the entry's site.
     * URL rendering also needs the entry to be live, because PDFGate loads the
     * public page. HTML rendering works for drafts and disabled entries too.
     */
    public function whyNotExportable(Entry $entry): ?string
    {
        if ($this->template($entry) === null) {
            return Craft::t('pdfgate', '“{title}” has no page of its own, so there is nothing to export.', [
                'title' => $this->label($entry),
            ]);
        }

        if ($this->settings()->getSource() === Settings::SOURCE_HTML) {
            return null;
        }

        $live = $this->liveVersion($entry);

        if ($live === null || $live->getUrl() === null) {
            return Craft::t('pdfgate', '“{title}” is not live. Publish it first, or set the PDF source to HTML.', [
                'title' => $this->label($entry),
            ]);
        }

        return null;
    }

    /**
     * Whether the entry may be served to visitors through the download route.
     *
     * Drafts, revisions and entries that are not live are never public,
     * whichever source is set.
     */
    public function canServePublicly(Entry $entry): bool
    {
        return !$entry->getIsDraft()
            && !$entry->getIsRevision()
            && $entry->getStatus() === Entry::STATUS_LIVE
            && $entry->getUrl() !== null
            && $this->template($entry) !== null;
    }

    /**
     * File name used for downloads, for example "about-us.pdf".
     */
    public function filename(Entry $entry): string
    {
        return Html::pdfFilename($entry->slug, 'entry-' . ($entry->getCanonicalId() ?? $entry->id));
    }

    /**
     * The generate request sent to PDFGate for an entry.
     *
     * @return array<string,mixed>
     */
    public function buildRequest(Entry $entry): array
    {
        $payload = $this->settings()->generateOptions();

        if ($this->settings()->getSource() === Settings::SOURCE_HTML) {
            $payload['html'] = $this->renderHtml($entry);
        } else {
            $payload['url'] = (string) ($this->liveVersion($entry) ?? $entry)->getUrl();
        }

        return $payload;
    }

    /**
     * Generates the PDF and returns its bytes.
     */
    public function bytes(Entry $entry): string
    {
        $api = Plugin::getInstance()->api;
        $documentId = $api->client()->generatePdf($this->buildRequest($entry))->getId();

        try {
            return $api->bytes($documentId);
        } finally {
            $api->cleanup($documentId);
        }
    }

    /**
     * Like bytes(), but reuses a recent render of the same entry.
     *
     * Visitors clicking a download link on a popular page would otherwise spend
     * one PDFGate conversion each. The cache key changes when the entry is saved
     * or the render options change, and the cacheMinutes setting sets the lifetime.
     *
     * Only URL renders are shared. PDFGate loads the page as an anonymous visitor,
     * so the result is the same for everyone. HTML renders happen inside the
     * visitor's own request, with their session and user, and are never cached.
     */
    public function cachedBytes(Entry $entry): string
    {
        $settings = $this->settings();

        if ($settings->cacheMinutes <= 0 || $settings->getSource() === Settings::SOURCE_HTML) {
            return $this->bytes($entry);
        }

        $key = 'pdfgate:entry:' . sha1((string) json_encode([
            $entry->id,
            $entry->siteId,
            $entry->dateUpdated?->getTimestamp(),
            $entry->getUrl(),
            $settings->generateOptions(),
        ]));

        /** @var string $bytes */
        $bytes = Craft::$app->getCache()->getOrSet(
            $key,
            fn(): string => $this->bytes($entry),
            $settings->cacheMinutes * 60
        );

        return $bytes;
    }

    /**
     * Renders the entry's template and points relative URLs at the site.
     *
     * The template is rendered directly, with the entry passed in as the "entry"
     * variable, the same way Craft routes a request for the entry's URL. This
     * is why drafts work, and why the page does not have to be public.
     */
    public function renderHtml(Entry $entry): string
    {
        $template = $this->template($entry);

        if ($template === null) {
            throw new \RuntimeException('The entry has no template to render.');
        }

        $site = $entry->getSite();
        $sites = Craft::$app->getSites();
        $previousSite = $sites->getCurrentSite();
        $sites->setCurrentSite($site);

        try {
            $html = Craft::$app->getView()->renderPageTemplate($template, ['entry' => $entry], View::TEMPLATE_MODE_SITE);
        } finally {
            $sites->setCurrentSite($previousSite);
        }

        return Html::withBase($html, (string) $site->getBaseUrl());
    }

    /**
     * The site template of the entry's section, or null when the section has no URLs.
     */
    private function template(Entry $entry): ?string
    {
        $siteSettings = $entry->getSection()?->getSiteSettings()[$entry->siteId] ?? null;

        if ($siteSettings === null || !$siteSettings->hasUrls) {
            return null;
        }

        $template = trim((string) $siteSettings->template);

        return $template !== '' ? $template : null;
    }

    /**
     * The published entry behind a draft, or the entry itself, when it is live.
     */
    private function liveVersion(Entry $entry): ?Entry
    {
        if ($entry->getIsRevision()) {
            return null;
        }

        /** @var Entry $canonical */
        $canonical = $entry->getIsDraft() ? $entry->getCanonical() : $entry;

        if ($canonical->getIsDraft() || $canonical->getStatus() !== Entry::STATUS_LIVE) {
            return null;
        }

        return $canonical;
    }

    private function label(Entry $entry): string
    {
        $title = trim((string) $entry->title);

        return $title !== '' ? $title : (string) $entry->slug;
    }

    private function settings(): Settings
    {
        return Plugin::getInstance()->getSettings();
    }
}
