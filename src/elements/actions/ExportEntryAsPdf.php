<?php

declare(strict_types=1);

namespace PdfGate\Craft\elements\actions;

use Craft;
use craft\base\ElementAction;
use PdfGate\Craft\web\assets\cp\CpAsset;

/**
 * Entry index action that downloads the selected entries as PDF.
 *
 * The work happens in EntriesController::actionExport(), which the trigger
 * calls directly, so a failed export can show its reason to the editor.
 */
class ExportEntryAsPdf extends ElementAction
{
    /**
     * @inheritdoc
     */
    public function getTriggerLabel(): string
    {
        return Craft::t('pdfgate', 'Export as PDF');
    }

    /**
     * @inheritdoc
     */
    public function getTriggerHtml(): ?string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(CpAsset::class);
        $view->registerJsWithVars(fn($type): string => <<<JS
(() => {
  new Craft.ElementActionTrigger({
    type: $type,
    bulk: true,
    activate: (selectedItems, elementIndex) => {
      if (!Craft.PdfGate) {
        return;
      }
      const ids = [];
      selectedItems.each(function() {
        ids.push($(this).data('id'));
      });
      Craft.PdfGate.exportEntries(ids, elementIndex.siteId);
    },
  });
})();
JS, [static::class]);

        return null;
    }
}
