<?php

declare(strict_types=1);

namespace PdfGate\Craft\services;

use PdfGate\Craft\Plugin;
use PdfGate\Http\HttpTransportInterface;
use PdfGate\PdfGateClient;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * Builds the PDFGate client from the plugin settings.
 */
class Api extends Component
{
    private ?PdfGateClient $client = null;

    private ?HttpTransportInterface $transport = null;

    /**
     * Whether an API key is set that the SDK accepts.
     */
    public function isConfigured(): bool
    {
        return Plugin::getInstance()->getSettings()->hasUsableApiKey();
    }

    /**
     * @throws InvalidConfigException when no usable API key is set.
     */
    public function client(): PdfGateClient
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $settings = Plugin::getInstance()->getSettings();

        if (!$settings->hasUsableApiKey()) {
            throw new InvalidConfigException('The PDFGate API key is missing or does not start with live_ or test_.');
        }

        $this->client = $this->transport !== null
            ? PdfGateClient::createWithTransport($settings->getApiKey(), $this->transport)
            : new PdfGateClient($settings->getApiKey());

        return $this->client;
    }

    /**
     * Replaces the HTTP transport, for tests.
     */
    public function setTransport(?HttpTransportInterface $transport): void
    {
        $this->transport = $transport;
        $this->client = null;
    }

    /**
     * Deletes documents from the PDFGate account when the plugin is set to.
     *
     * The file has already been delivered or stored at this point, so a failed
     * delete is not an error for the user.
     */
    public function cleanup(string ...$documentIds): void
    {
        if (!Plugin::getInstance()->getSettings()->deleteRemoteDocuments) {
            return;
        }

        foreach ($documentIds as $documentId) {
            try {
                $this->client()->deleteDocument($documentId);
            } catch (\Throwable) {
                // Nothing to do.
            }
        }
    }

    /**
     * Downloads a document and returns its bytes.
     */
    public function bytes(string $documentId): string
    {
        $stream = $this->client()->getFile($documentId);

        try {
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }
}
