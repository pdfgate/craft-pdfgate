<?php

declare(strict_types=1);

namespace PdfGate\Craft\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use PdfGate\Craft\helpers\ApiErrorMessage;
use PdfGate\Craft\helpers\DownloadToken;
use PdfGate\Craft\helpers\RateLimiter;
use PdfGate\Craft\Plugin;
use PdfGate\Exception\PdfGateException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\ServerErrorHttpException;
use yii\web\TooManyRequestsHttpException;

/**
 * Public route behind craft.pdfgate.downloadUrl().
 *
 * Links are signed, so only URLs created by the plugin work, and entries that
 * are not live are never served.
 */
class DownloadController extends Controller
{
    /**
     * @inheritdoc
     */
    protected array|bool|int $allowAnonymous = ['entry'];

    public function actionEntry(int $id): Response
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $site = Craft::$app->getSites()->getCurrentSite();
        $securityKey = (string) Craft::$app->getConfig()->getGeneral()->securityKey;

        if (
            !$settings->downloadRoute
            || !$plugin->api->isConfigured()
            || !DownloadToken::isValid($securityKey, $id, (int) $site->id, $this->signature())
        ) {
            throw new NotFoundHttpException();
        }

        $entry = Entry::find()->id($id)->siteId($site->id)->status(Entry::STATUS_LIVE)->one();

        if (!$entry instanceof Entry || !$plugin->entryPdf->canServePublicly($entry)) {
            throw new NotFoundHttpException();
        }

        if (!RateLimiter::allow(Craft::$app->getCache(), (string) $this->request->getUserIP(), $settings->throttle)) {
            throw new TooManyRequestsHttpException();
        }

        try {
            $bytes = $plugin->entryPdf->cachedBytes($entry);
        } catch (PdfGateException $exception) {
            Craft::error(ApiErrorMessage::from($exception), __METHOD__);

            throw new ServerErrorHttpException('The PDF could not be generated.');
        }

        return $this->response->sendContentAsFile($bytes, $plugin->entryPdf->filename($entry), [
            'mimeType' => 'application/pdf',
        ]);
    }

    /**
     * The signature of the link. It is not called "token", because Craft keeps
     * that query parameter for its own preview tokens.
     */
    private function signature(): ?string
    {
        $value = $this->request->getQueryParam(DownloadToken::PARAM);

        return is_string($value) ? $value : null;
    }
}
