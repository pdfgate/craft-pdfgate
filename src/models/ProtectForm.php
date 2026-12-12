<?php

declare(strict_types=1);

namespace PdfGate\Craft\models;

use Craft;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\PdfGateClient;

/**
 * Dialog values of the Protect PDF action.
 */
class ProtectForm extends AssetForm
{
    /**
     * Required to open the PDF.
     */
    public string $userPassword = '';

    /**
     * Lifts the restrictions. Empty means the open password is used.
     */
    public string $ownerPassword = '';

    public bool|string|int $disablePrint = false;

    public bool|string|int $disableCopy = false;

    public bool|string|int $disableEditing = false;

    public static function operation(): string
    {
        return 'protect';
    }

    public static function title(): string
    {
        return Craft::t('pdfgate', 'Protect PDF');
    }

    public function suffix(): string
    {
        return 'protected';
    }

    public function request(string $documentId): array
    {
        // AES-256 refuses an empty owner password, so the open password doubles as owner password.
        return [
            'documentId' => $documentId,
            'userPassword' => $this->userPassword,
            'ownerPassword' => $this->ownerPassword !== '' ? $this->ownerPassword : $this->userPassword,
            'disablePrint' => (bool) $this->disablePrint,
            'disableCopy' => (bool) $this->disableCopy,
            'disableEditing' => (bool) $this->disableEditing,
        ];
    }

    public function send(PdfGateClient $client, string $documentId): PdfGateDocumentMetadata
    {
        return $client->protectPdf($this->request($documentId));
    }

    public function successMessage(int $count): string
    {
        return Craft::t('pdfgate', '{count, plural, =1{PDF protected.} other{# PDFs protected.}}', ['count' => $count]);
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels(): array
    {
        return [
            'userPassword' => Craft::t('pdfgate', 'Password to open'),
            'ownerPassword' => Craft::t('pdfgate', 'Owner password'),
        ];
    }

    /**
     * @inheritdoc
     * @return array<int,array<int|string,mixed>>
     */
    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['userPassword'], 'required'],
            [['userPassword', 'ownerPassword'], 'string', 'max' => 128],
            [['disablePrint', 'disableCopy', 'disableEditing'], 'boolean'],
        ]);
    }
}
