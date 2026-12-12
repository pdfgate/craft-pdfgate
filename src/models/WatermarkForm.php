<?php

declare(strict_types=1);

namespace PdfGate\Craft\models;

use Craft;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\PdfGateClient;

/**
 * Dialog values of the Watermark PDF action.
 */
class WatermarkForm extends AssetForm
{
    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';

    public string $type = self::TYPE_TEXT;

    public string $text = 'CONFIDENTIAL';

    public int|string $fontSize = 48;

    public string $fontColor = '#000000';

    /**
     * The image asset chosen in the dialog. The asset field posts a list of IDs.
     *
     * @var int|string|array<int|string>|null
     */
    public int|string|array|null $imageAssetId = null;

    /**
     * Width of the image on the page, in points. Empty keeps the image's own size.
     */
    public int|string|null $imageWidth = null;

    /**
     * Opacity in percent, 1 to 100.
     */
    public int|string $opacity = 30;

    /**
     * Rotation in degrees.
     */
    public int|string $rotate = 45;

    /**
     * The image file sent to PDFGate. Set by the controller once the asset is resolved.
     */
    private ?\CURLFile $image = null;

    /**
     * Height of the image divided by its width, used to keep its proportions.
     */
    private ?float $imageRatio = null;

    public static function operation(): string
    {
        return 'watermark';
    }

    public static function title(): string
    {
        return Craft::t('pdfgate', 'Watermark PDF');
    }

    public function suffix(): string
    {
        return 'watermarked';
    }

    public function isImage(): bool
    {
        return $this->type === self::TYPE_IMAGE;
    }

    /**
     * The ID of the chosen image asset, or null when none is chosen.
     */
    public function getImageAssetId(): ?int
    {
        $value = is_array($this->imageAssetId) ? reset($this->imageAssetId) : $this->imageAssetId;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param int|null $width Width of the image in pixels, when known.
     * @param int|null $height Height of the image in pixels, when known.
     */
    public function setImage(?\CURLFile $image, ?int $width = null, ?int $height = null): void
    {
        $this->image = $image;
        $this->imageRatio = $width !== null && $height !== null && $width > 0 && $height > 0
            ? $height / $width
            : null;
    }

    public function request(string $documentId): array
    {
        $request = [
            'documentId' => $documentId,
            'type' => $this->isImage() ? self::TYPE_IMAGE : self::TYPE_TEXT,
            'opacity' => ((int) $this->opacity) / 100,
            'rotate' => (int) $this->rotate,
        ];

        if ($this->isImage()) {
            if ($this->image !== null) {
                $request['watermark'] = $this->image;
            }

            if ($this->imageWidth !== null && $this->imageWidth !== '') {
                $request['imageWidth'] = (int) $this->imageWidth;

                // PDFGate stretches the image when only a width is given, so the height is sent with it.
                if ($this->imageRatio !== null) {
                    $request['imageHeight'] = max(1, (int) round((int) $this->imageWidth * $this->imageRatio));
                }
            }

            return $request;
        }

        $request['text'] = $this->text;
        $request['fontSize'] = (int) $this->fontSize;

        // Craft's color field posts "cc0000", PDFGate wants "#cc0000".
        $color = ltrim(trim($this->fontColor), '#');
        if ($color !== '') {
            $request['fontColor'] = '#' . strtolower($color);
        }

        return $request;
    }

    public function send(PdfGateClient $client, string $documentId): PdfGateDocumentMetadata
    {
        return $client->watermarkPdf($this->request($documentId));
    }

    public function successMessage(int $count): string
    {
        return Craft::t('pdfgate', '{count, plural, =1{PDF watermarked.} other{# PDFs watermarked.}}', ['count' => $count]);
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels(): array
    {
        return [
            'text' => Craft::t('pdfgate', 'Text'),
            'fontSize' => Craft::t('pdfgate', 'Font size'),
            'fontColor' => Craft::t('pdfgate', 'Color'),
            'imageAssetId' => Craft::t('pdfgate', 'Image'),
            'imageWidth' => Craft::t('pdfgate', 'Image width'),
            'opacity' => Craft::t('pdfgate', 'Opacity'),
            'rotate' => Craft::t('pdfgate', 'Rotation'),
        ];
    }

    /**
     * @inheritdoc
     * @return array<int,array<int|string,mixed>>
     */
    protected function defineRules(): array
    {
        $isText = fn(): bool => !$this->isImage();
        $isImage = fn(): bool => $this->isImage();

        return array_merge(parent::defineRules(), [
            [['type'], 'in', 'range' => [self::TYPE_TEXT, self::TYPE_IMAGE]],
            [['text'], 'trim'],
            [['text'], 'required', 'when' => $isText],
            [['text'], 'string', 'max' => 500],
            [['fontSize'], 'required', 'when' => $isText],
            [['fontSize'], 'integer', 'min' => 1, 'max' => 500],
            [['fontColor'], 'match', 'pattern' => '/^#?[0-9a-fA-F]{6}$/', 'skipOnEmpty' => true],
            [['imageAssetId'], 'validateImage', 'skipOnEmpty' => false, 'when' => $isImage],
            [['imageWidth'], 'integer', 'min' => 1, 'max' => 5000, 'skipOnEmpty' => true],
            [['opacity'], 'required'],
            [['opacity'], 'integer', 'min' => 1, 'max' => 100],
            [['rotate'], 'required'],
            [['rotate'], 'integer', 'min' => -360, 'max' => 360],
        ]);
    }

    public function validateImage(string $attribute): void
    {
        if ($this->getImageAssetId() === null) {
            $this->addError($attribute, Craft::t('pdfgate', 'Choose an image.'));
        }
    }
}
