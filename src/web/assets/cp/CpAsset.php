<?php

declare(strict_types=1);

namespace PdfGate\Craft\web\assets\cp;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset as CraftCpAsset;
use craft\web\View;

/**
 * The control panel script that runs exports and opens the asset dialogs.
 */
class CpAsset extends AssetBundle
{
    /**
     * @inheritdoc
     */
    public $sourcePath = __DIR__ . '/dist';

    /**
     * @inheritdoc
     */
    public $depends = [CraftCpAsset::class];

    /**
     * @inheritdoc
     */
    public $js = ['pdfgate.js'];

    /**
     * @inheritdoc
     */
    public function registerAssetFiles($view): void
    {
        parent::registerAssetFiles($view);

        if ($view instanceof View) {
            $view->registerTranslations('pdfgate', [
                'Generating the PDF…',
                'The PDF could not be generated.',
            ]);
        }
    }
}
