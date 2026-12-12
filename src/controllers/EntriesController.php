<?php

declare(strict_types=1);

namespace PdfGate\Craft\controllers;

use Craft;
use craft\elements\Entry;
use craft\helpers\App;
use craft\web\Controller;
use PdfGate\Craft\helpers\ApiErrorMessage;
use PdfGate\Craft\helpers\Html;
use PdfGate\Craft\Plugin;
use PdfGate\Exception\PdfGateException;
use yii\base\InvalidConfigException;
use yii\web\Response;

/**
 * Control panel endpoint behind the Export as PDF action.
 */
class EntriesController extends Controller
{
    /**
     * Sends one entry as a PDF, or several as a zip of PDFs.
     */
    public function actionExport(): Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $this->request->getBodyParam('entryIds', [])))));
        $siteId = (int) $this->request->getBodyParam('siteId') ?: Craft::$app->getSites()->getCurrentSite()->id;
        $limit = $plugin->getSettings()->maxEntriesPerExport;

        if ($ids === []) {
            return $this->fail(Craft::t('pdfgate', 'Select at least one entry.'));
        }

        if (count($ids) > $limit) {
            return $this->fail(Craft::t('pdfgate', 'Select up to {limit} entries for one export.', ['limit' => $limit]));
        }

        /** @var Entry[] $entries */
        $entries = Entry::find()
            ->id($ids)
            ->siteId($siteId)
            ->status(null)
            ->drafts(null)
            ->provisionalDrafts(null)
            ->fixedOrder()
            ->all();

        if ($entries === []) {
            return $this->fail(Craft::t('pdfgate', 'The selected entries could not be found.'));
        }

        $user = static::currentUser();
        $elements = Craft::$app->getElements();

        foreach ($entries as $entry) {
            if ($user === null || !$elements->canView($entry, $user)) {
                return $this->fail(Craft::t('pdfgate', 'You are not allowed to view “{title}”.', ['title' => (string) $entry->title]));
            }

            $reason = $plugin->entryPdf->whyNotExportable($entry);
            if ($reason !== null) {
                return $this->fail($reason);
            }
        }

        App::maxPowerCaptain();

        try {
            if (count($entries) === 1) {
                return $this->response->sendContentAsFile(
                    $plugin->entryPdf->bytes($entries[0]),
                    $plugin->entryPdf->filename($entries[0]),
                    ['mimeType' => 'application/pdf']
                );
            }

            $files = [];
            foreach ($entries as $entry) {
                $name = Html::uniqueFilename($files, $plugin->entryPdf->filename($entry));
                $files[$name] = $plugin->entryPdf->bytes($entry);
            }
        } catch (PdfGateException $exception) {
            return $this->fail(ApiErrorMessage::from($exception));
        } catch (InvalidConfigException $exception) {
            return $this->fail($exception->getMessage());
        } catch (\Throwable $exception) {
            Craft::error($exception, __METHOD__);

            return $this->fail(Craft::t('pdfgate', 'The page could not be rendered. {error}', ['error' => $exception->getMessage()]));
        }

        return $this->response->sendContentAsFile($this->zip($files), 'entries.zip', ['mimeType' => 'application/zip']);
    }

    /**
     * @param array<string,string> $files File contents keyed by file name.
     */
    private function zip(array $files): string
    {
        $path = Craft::$app->getPath()->getTempPath() . DIRECTORY_SEPARATOR . 'pdfgate-' . bin2hex(random_bytes(8)) . '.zip';
        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the zip file.');
        }

        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }

        $zip->close();

        try {
            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function fail(string $message): Response
    {
        $this->response->setStatusCode(400);

        return $this->asJson(['message' => $message]);
    }
}
