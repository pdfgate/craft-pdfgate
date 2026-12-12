<?php

declare(strict_types=1);

namespace PdfGate\Craft\services;

use Craft;
use craft\elements\Asset;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\FileHelper;
use PdfGate\Craft\models\AssetForm;
use PdfGate\Craft\Plugin;
use PdfGate\Dto\PdfGateDocumentMetadata;
use yii\base\Component;

/**
 * Sends a PDF asset through a PDFGate operation and writes the result back to Craft.
 */
class AssetPdf extends Component
{
    /**
     * Whether the asset is a PDF stored in a volume.
     */
    public function isPdf(Asset $asset): bool
    {
        return $asset->getVolumeId() !== null && strtolower($asset->getExtension()) === 'pdf';
    }

    /**
     * Whether the user may write the result of an operation for this asset.
     *
     * Replacing the file needs the same rights as Craft's own Replace file
     * action. Saving a copy needs the right to upload to the volume.
     */
    public function canProcess(Asset $asset, string $mode, User $user): bool
    {
        if ($asset->getVolumeId() === null) {
            return false;
        }

        $uid = $asset->getVolume()->uid;

        if ($mode === AssetForm::MODE_COPY) {
            return $user->can("saveAssets:$uid");
        }

        if (!$user->can("replaceFiles:$uid")) {
            return false;
        }

        return $asset->uploaderId === null
            || (int) $asset->uploaderId === (int) $user->id
            || $user->can("replacePeerFiles:$uid");
    }

    /**
     * Uploads the asset, runs the operation and stores the result.
     *
     * @param string $mode "replace" overwrites the asset file, "copy" saves a new asset next to it.
     * @param string $suffix Appended to the file name in copy mode, for example "compressed".
     * @param callable(string): PdfGateDocumentMetadata $operation Receives the uploaded document ID and returns the processed document.
     * @return Asset The asset that now holds the processed file.
     */
    public function process(Asset $asset, string $mode, string $suffix, callable $operation): Asset
    {
        $api = Plugin::getInstance()->api;
        $uploadedId = $this->upload($asset);
        $resultId = null;

        try {
            $resultId = $operation($uploadedId)->getId();
            $path = $this->download($resultId);

            try {
                return $mode === AssetForm::MODE_COPY
                    ? $this->saveCopy($asset, $path, $suffix)
                    : $this->replace($asset, $path);
            } finally {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        } finally {
            $api->cleanup(...array_filter([$uploadedId, $resultId]));
        }
    }

    private function upload(Asset $asset): string
    {
        $path = $asset->getCopyOfFile();

        try {
            $document = Plugin::getInstance()->api->client()->uploadFile([
                'file' => new \CURLFile($path, 'application/pdf', $asset->getFilename()),
            ]);

            return $document->getId();
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Saves a processed document to a temporary file and returns its path.
     */
    private function download(string $documentId): string
    {
        $directory = Craft::$app->getPath()->getTempPath();
        FileHelper::createDirectory($directory);
        $path = $directory . DIRECTORY_SEPARATOR . 'pdfgate-' . bin2hex(random_bytes(8)) . '.pdf';

        if (file_put_contents($path, Plugin::getInstance()->api->bytes($documentId)) === false) {
            throw new \RuntimeException('Could not write the processed PDF to the temporary folder.');
        }

        return $path;
    }

    private function replace(Asset $asset, string $path): Asset
    {
        Craft::$app->getAssets()->replaceAssetFile($asset, $path, $asset->getFilename(), 'application/pdf');

        return $asset;
    }

    private function saveCopy(Asset $asset, string $path, string $suffix): Asset
    {
        $copy = new Asset();
        $copy->tempFilePath = $path;
        $copy->setFilename($this->copyFilename($asset, $suffix));
        $copy->newFolderId = $asset->folderId;
        $copy->setVolumeId($asset->getVolumeId());
        $copy->uploaderId = Craft::$app->getUser()->getId();
        $copy->avoidFilenameConflicts = true;
        $copy->setScenario(Asset::SCENARIO_CREATE);

        if (!Craft::$app->getElements()->saveElement($copy)) {
            throw new \RuntimeException(implode(' ', $copy->getFirstErrors()) ?: 'Could not save the new asset.');
        }

        return $copy;
    }

    /**
     * A file name for the copy that no asset in the folder uses yet,
     * for example "report-compressed.pdf", then "report-compressed-2.pdf".
     */
    private function copyFilename(Asset $asset, string $suffix): string
    {
        $base = $asset->getFilename(false) . '-' . $suffix;
        $extension = $asset->getExtension();

        for ($attempt = 1; $attempt <= 50; $attempt++) {
            $filename = $base . ($attempt > 1 ? '-' . $attempt : '') . '.' . $extension;
            $taken = Asset::find()
                ->folderId($asset->folderId)
                ->filename(Db::escapeParam($filename))
                ->status(null)
                ->exists();

            if (!$taken) {
                return $filename;
            }
        }

        // Craft picks a free name itself when the asset is saved.
        return $base . '.' . $extension;
    }
}
