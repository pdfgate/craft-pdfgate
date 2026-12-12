<?php

declare(strict_types=1);

namespace PdfGate\Craft;

use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\events\DefineMenuItemsEvent;
use craft\events\RegisterElementActionsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use PdfGate\Craft\elements\actions\CompressPdf;
use PdfGate\Craft\elements\actions\ExportEntryAsPdf;
use PdfGate\Craft\elements\actions\ProtectPdf;
use PdfGate\Craft\elements\actions\WatermarkPdf;
use PdfGate\Craft\models\Settings;
use PdfGate\Craft\services\Api;
use PdfGate\Craft\services\AssetPdf;
use PdfGate\Craft\services\EntryPdf;
use PdfGate\Craft\variables\PdfGateVariable;
use PdfGate\Craft\web\assets\cp\CpAsset;
use yii\base\Event;

/**
 * PDFGate for Craft CMS.
 *
 * Exports entries as PDF and compresses, watermarks or protects PDF assets
 * with the PDFGate API.
 *
 * @property-read Api $api
 * @property-read EntryPdf $entryPdf
 * @property-read AssetPdf $assetPdf
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    public bool $hasCpSettings = true;

    /**
     * @inheritdoc
     * @return array<string,mixed>
     */
    public static function config(): array
    {
        return [
            'components' => [
                'api' => Api::class,
                'entryPdf' => EntryPdf::class,
                'assetPdf' => AssetPdf::class,
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function init(): void
    {
        parent::init();

        $this->registerTwigVariable();
        $this->registerDownloadRoute();

        if (Craft::$app->getRequest()->getIsCpRequest()) {
            $this->registerControlPanelActions();
        }
    }

    /**
     * @inheritdoc
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    /**
     * @inheritdoc
     */
    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('pdfgate/settings', [
            'settings' => $this->getSettings(),
            'overrides' => array_keys((array) Craft::$app->getConfig()->getConfigFromFile('pdfgate')),
            'pageSizes' => Settings::PAGE_SIZES,
        ]);
    }

    /**
     * Makes craft.pdfgate available in templates.
     */
    private function registerTwigVariable(): void
    {
        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('pdfgate', PdfGateVariable::class);
            }
        );
    }

    /**
     * Registers /pdfgate/entries/<id>, the public route behind craft.pdfgate.downloadUrl().
     */
    private function registerDownloadRoute(): void
    {
        if (!$this->getSettings()->downloadRoute) {
            return;
        }

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_SITE_URL_RULES,
            static function (RegisterUrlRulesEvent $event): void {
                $event->rules['pdfgate/entries/<id:\d+>'] = 'pdfgate/download/entry';
            }
        );
    }

    /**
     * Adds the entry and asset actions. They stay out of the control panel
     * until a usable API key is set, so a missing key never breaks a listing.
     */
    private function registerControlPanelActions(): void
    {
        if (!$this->getSettings()->hasUsableApiKey()) {
            return;
        }

        Event::on(
            Entry::class,
            Element::EVENT_REGISTER_ACTIONS,
            static function (RegisterElementActionsEvent $event): void {
                $event->actions[] = ExportEntryAsPdf::class;
            }
        );

        Event::on(
            Asset::class,
            Element::EVENT_REGISTER_ACTIONS,
            static function (RegisterElementActionsEvent $event): void {
                $event->actions[] = CompressPdf::class;
                $event->actions[] = WatermarkPdf::class;
                $event->actions[] = ProtectPdf::class;
            }
        );

        Event::on(
            Entry::class,
            Element::EVENT_DEFINE_ACTION_MENU_ITEMS,
            function (DefineMenuItemsEvent $event): void {
                /** @var Entry $entry */
                $entry = $event->sender;

                if (!$entry->id || $this->entryPdf->whyNotExportable($entry) !== null) {
                    return;
                }

                $id = sprintf('action-pdfgate-export-%s', mt_rand());
                $view = Craft::$app->getView();
                $view->registerAssetBundle(CpAsset::class);
                $view->registerJsWithVars(fn($id, $entryId, $siteId): string => <<<JS
(() => {
  $('#' + $id).on('activate', () => {
    if (Craft.PdfGate) {
      Craft.PdfGate.exportEntries([$entryId], $siteId);
    }
  });
})();
JS, [
                    $view->namespaceInputId($id),
                    $entry->id,
                    $entry->siteId,
                ]);

                $event->items[] = [
                    'id' => $id,
                    'icon' => 'file-pdf',
                    'label' => Craft::t('pdfgate', 'Export as PDF'),
                ];
            }
        );
    }
}
