<?php

declare(strict_types=1);

namespace PdfGate\Craft\models;

use Craft;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\PdfGateClient;

/**
 * Dialog values of the Compress PDF action.
 */
class CompressForm extends AssetForm
{
    /**
     * Also linearize the file for fast web view. Comes from the plugin settings, not from the dialog.
     */
    public bool $linearize = false;

    public static function operation(): string
    {
        return 'compress';
    }

    public static function title(): string
    {
        return Craft::t('pdfgate', 'Compress PDF');
    }

    public function suffix(): string
    {
        return 'compressed';
    }

    public function request(string $documentId): array
    {
        return [
            'documentId' => $documentId,
            'linearize' => $this->linearize,
        ];
    }

    public function send(PdfGateClient $client, string $documentId): PdfGateDocumentMetadata
    {
        return $client->compressPdf($this->request($documentId));
    }

    public function successMessage(int $count): string
    {
        return Craft::t('pdfgate', '{count, plural, =1{PDF compressed.} other{# PDFs compressed.}}', ['count' => $count]);
    }
}
