<?php

declare(strict_types=1);

namespace PdfGate\Craft\elements\actions;

use Craft;
use craft\base\ElementAction;
use PdfGate\Craft\models\AssetForm;
use PdfGate\Craft\web\assets\cp\CpAsset;

/**
 * Shared behaviour of the asset index actions.
 *
 * Each action is enabled only when every selected asset is a PDF, and opens
 * a dialog rendered by AssetsController, which also does the processing.
 */
abstract class PdfAssetAction extends ElementAction
{
    /**
     * The form model that describes the action's dialog.
     *
     * @return class-string<AssetForm>
     */
    abstract protected static function form(): string;

    /**
     * @inheritdoc
     */
    public function getTriggerLabel(): string
    {
        return static::form()::title();
    }

    /**
     * @inheritdoc
     */
    public function getTriggerHtml(): ?string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(CpAsset::class);
        $view->registerJsWithVars(fn($type, $operation): string => <<<JS
(() => {
  new Craft.ElementActionTrigger({
    type: $type,
    bulk: true,
    validateSelection: (selectedItems) => {
      for (let i = 0; i < selectedItems.length; i++) {
        if (selectedItems.eq(i).find('.element').addBack('.element').data('kind') !== 'pdf') {
          return false;
        }
      }
      return true;
    },
    activate: (selectedItems, elementIndex) => {
      if (!Craft.PdfGate) {
        return;
      }
      const ids = [];
      selectedItems.each(function() {
        ids.push($(this).data('id'));
      });
      Craft.PdfGate.openAssetDialog($operation, ids, elementIndex);
    },
  });
})();
JS, [static::class, static::form()::operation()]);

        return null;
    }
}
