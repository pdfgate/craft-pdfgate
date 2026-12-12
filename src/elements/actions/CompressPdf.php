<?php

declare(strict_types=1);

namespace PdfGate\Craft\elements\actions;

use PdfGate\Craft\models\CompressForm;

/**
 * Asset index action that compresses the selected PDF assets.
 */
class CompressPdf extends PdfAssetAction
{
    protected static function form(): string
    {
        return CompressForm::class;
    }
}
