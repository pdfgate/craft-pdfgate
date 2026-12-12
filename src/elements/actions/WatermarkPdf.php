<?php

declare(strict_types=1);

namespace PdfGate\Craft\elements\actions;

use PdfGate\Craft\models\WatermarkForm;

/**
 * Asset index action that stamps a text or an image on the selected PDF assets.
 */
class WatermarkPdf extends PdfAssetAction
{
    protected static function form(): string
    {
        return WatermarkForm::class;
    }
}
