<?php

declare(strict_types=1);

namespace PdfGate\Craft\controllers;

use Craft;
use craft\elements\Asset;
use craft\helpers\App;
use craft\web\Controller;
use PdfGate\Craft\helpers\ApiErrorMessage;
use PdfGate\Craft\models\AssetForm;
use PdfGate\Craft\models\CompressForm;
use PdfGate\Craft\models\ProtectForm;
use PdfGate\Craft\models\WatermarkForm;
use PdfGate\Craft\Plugin;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\Exception\PdfGateException;
use yii\base\InvalidConfigException;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/**
 * Control panel endpoints behind the Compress, Watermark and Protect PDF actions.
 */
class AssetsController extends Controller
{
    private const FORMS = [
        'compress' => CompressForm::class,
        'watermark' => WatermarkForm::class,
        'protect' => ProtectForm::class,
    ];

    /**
     * Renders the dialog of an asset action.
     */
    public function actionForm(): Response
    {
        $this->requireCpRequest();
        $this->requireAcceptsJson();

        $form = $this->form((string) $this->request->getParam('operation'));
        $assets = $this->pdfAssets((array) $this->request->getParam('assetIds', []));

        if ($assets === []) {
            throw new BadRequestHttpException('No PDF asset was selected.');
        }

        return $this->asCpModal()
            ->action('pdfgate/assets/process')
            ->submitButtonLabel($form::title())
            ->contentTemplate('pdfgate/_modals/' . $form::operation(), [
                'form' => $form,
                'assets' => $assets,
                'title' => $form::title(),
            ]);
    }

    /**
     * Runs the operation on every selected PDF asset.
     */
    public function actionProcess(): ?Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $plugin = Plugin::getInstance();
        $form = $this->form((string) $this->request->getBodyParam('operation'));
        $form->setAttributes((array) $this->request->getBodyParams());

        if ($form instanceof CompressForm) {
            $form->linearize = $plugin->getSettings()->linearize;
        }

        if (!$form->validate()) {
            return $this->asModelFailure($form, Craft::t('pdfgate', 'Check the fields and try again.'), 'form');
        }

        $assets = $this->pdfAssets((array) $this->request->getBodyParam('assetIds', []));

        if ($assets === []) {
            return $this->asFailure(Craft::t('pdfgate', 'Select at least one PDF asset.'));
        }

        $user = static::currentUser();
        $mode = $form->getMode();

        foreach ($assets as $asset) {
            if ($user === null || !$plugin->assetPdf->canProcess($asset, $mode, $user)) {
                return $this->asFailure(Craft::t('pdfgate', 'You are not allowed to change files in the volume of “{file}”.', [
                    'file' => $asset->getFilename(),
                ]));
            }
        }

        App::maxPowerCaptain();

        $imagePath = null;
        $done = 0;
        $current = null;

        try {
            $imagePath = $this->attachImage($form);
            $client = $plugin->api->client();

            foreach ($assets as $asset) {
                $current = $asset->getFilename();
                $plugin->assetPdf->process(
                    $asset,
                    $mode,
                    $form->suffix(),
                    fn(string $documentId): PdfGateDocumentMetadata => $form->send($client, $documentId)
                );
                $done++;
            }
        } catch (PdfGateException $exception) {
            return $this->asFailure($this->failure($current, ApiErrorMessage::from($exception), $done));
        } catch (InvalidConfigException $exception) {
            return $this->asFailure($exception->getMessage());
        } catch (\Throwable $exception) {
            Craft::error($exception, __METHOD__);

            return $this->asFailure($this->failure($current, $exception->getMessage(), $done));
        } finally {
            if ($imagePath !== null && is_file($imagePath)) {
                @unlink($imagePath);
            }
        }

        return $this->asSuccess($form->successMessage($done));
    }

    /**
     * Hands the chosen watermark image to the form and returns the temporary file to remove afterwards.
     */
    private function attachImage(AssetForm $form): ?string
    {
        if (!$form instanceof WatermarkForm || !$form->isImage()) {
            return null;
        }

        $image = Asset::find()->id($form->getImageAssetId())->kind(Asset::KIND_IMAGE)->one();
        $user = static::currentUser();

        if (!$image instanceof Asset || $user === null || !Craft::$app->getElements()->canView($image, $user)) {
            throw new \RuntimeException(Craft::t('pdfgate', 'The watermark image could not be found.'));
        }

        $path = $image->getCopyOfFile();
        $form->setImage(
            new \CURLFile($path, (string) $image->getMimeType(), $image->getFilename()),
            $image->getWidth() ?: null,
            $image->getHeight() ?: null
        );

        return $path;
    }

    /**
     * @throws BadRequestHttpException when the operation is unknown.
     */
    private function form(string $operation): AssetForm
    {
        $class = self::FORMS[$operation] ?? null;

        if ($class === null) {
            throw new BadRequestHttpException('Unknown operation.');
        }

        return new $class();
    }

    /**
     * The PDF assets among the given IDs that the current user may view.
     *
     * @param array<mixed> $ids
     * @return Asset[]
     */
    private function pdfAssets(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return [];
        }

        $user = static::currentUser();
        $elements = Craft::$app->getElements();
        $assetPdf = Plugin::getInstance()->assetPdf;

        /** @var Asset[] $assets */
        $assets = Asset::find()->id($ids)->status(null)->fixedOrder()->all();

        return array_values(array_filter(
            $assets,
            static fn(Asset $asset): bool => $assetPdf->isPdf($asset) && $user !== null && $elements->canView($asset, $user)
        ));
    }

    private function failure(?string $file, string $message, int $done): string
    {
        $text = $file !== null ? $file . ': ' . $message : $message;

        if ($done > 0) {
            $text .= ' ' . Craft::t('pdfgate', '{count, plural, =1{One file was} other{# files were}} processed before the error.', ['count' => $done]);
        }

        return $text;
    }
}
