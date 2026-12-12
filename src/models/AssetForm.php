<?php

declare(strict_types=1);

namespace PdfGate\Craft\models;

use craft\base\Model;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\PdfGateClient;

/**
 * The values an editor submits in the dialog of an asset action.
 */
abstract class AssetForm extends Model
{
    public const MODE_REPLACE = 'replace';
    public const MODE_COPY = 'copy';

    /**
     * "replace" overwrites the asset file, "copy" saves a new asset next to it.
     */
    public string $mode = self::MODE_REPLACE;

    /**
     * The operation name used in URLs and template names, for example "compress".
     */
    abstract public static function operation(): string;

    /**
     * The dialog heading, for example "Compress PDF".
     */
    abstract public static function title(): string;

    /**
     * File name suffix used in copy mode, for example "compressed".
     */
    abstract public function suffix(): string;

    /**
     * The request sent to PDFGate for an uploaded document.
     *
     * @return array<string,mixed>
     */
    abstract public function request(string $documentId): array;

    /**
     * Calls the PDFGate operation for an uploaded document.
     */
    abstract public function send(PdfGateClient $client, string $documentId): PdfGateDocumentMetadata;

    abstract public function successMessage(int $count): string;

    public function getMode(): string
    {
        return $this->mode === self::MODE_COPY ? self::MODE_COPY : self::MODE_REPLACE;
    }

    /**
     * @inheritdoc
     * @return array<int,array<int|string,mixed>>
     */
    protected function defineRules(): array
    {
        return [
            [['mode'], 'required'],
            [['mode'], 'in', 'range' => [self::MODE_REPLACE, self::MODE_COPY]],
        ];
    }
}
