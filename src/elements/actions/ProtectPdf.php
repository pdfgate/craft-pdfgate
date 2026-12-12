<?php

declare(strict_types=1);

namespace PdfGate\Craft\elements\actions;

use PdfGate\Craft\models\ProtectForm;

/**
 * Asset index action that encrypts the selected PDF assets with a password.
 */
class ProtectPdf extends PdfAssetAction
{
    protected static function form(): string
    {
        return ProtectForm::class;
    }
}
