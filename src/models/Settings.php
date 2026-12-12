<?php

declare(strict_types=1);

namespace PdfGate\Craft\models;

use craft\base\Model;
use craft\helpers\App;

/**
 * Plugin settings. Every value can also be set in config/pdfgate.php.
 */
class Settings extends Model
{
    public const SOURCE_URL = 'url';
    public const SOURCE_HTML = 'html';

    public const PAGE_SIZES = ['a0', 'a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'ledger', 'tabloid', 'legal', 'letter'];

    /**
     * The PDFGate API key, or a reference to an environment variable such as "$PDFGATE_API_KEY".
     */
    public string $apiKey = '';

    /**
     * What PDFGate renders when an entry is exported.
     *
     * "url" loads the entry's public URL, so the site must be reachable from the
     * internet and the entry must be live. "html" renders the entry's template in
     * Craft and sends the HTML, which also works for drafts and private sites.
     */
    public string $source = self::SOURCE_URL;

    public string $pageSize = 'a4';

    public bool $printBackground = true;

    /**
     * Extra options for the generate PDF endpoint, set from config/pdfgate.php.
     *
     * @var array<string,mixed>
     */
    public array $options = [];

    /**
     * The most entries one export from the control panel may contain.
     */
    public int $maxEntriesPerExport = 20;

    /**
     * Whether the public download route used by craft.pdfgate.downloadUrl() is registered.
     */
    public bool $downloadRoute = true;

    /**
     * Public downloads allowed per minute for each IP address. 0 turns the limit off.
     */
    public int $throttle = 10;

    /**
     * How long a PDF rendered for the public download route is reused. 0 renders on every request.
     */
    public int $cacheMinutes = 60;

    /**
     * Whether compressed PDFs are also linearized for fast web view.
     */
    public bool $linearize = false;

    /**
     * Whether documents are deleted from the PDFGate account once the file is back in Craft or sent to the browser.
     */
    public bool $deleteRemoteDocuments = true;

    /**
     * The API key with any environment variable resolved.
     */
    public function getApiKey(): string
    {
        $value = App::parseEnv($this->apiKey);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * True when a key is set and carries a prefix the PDFGate SDK accepts.
     */
    public function hasUsableApiKey(): bool
    {
        return self::isUsableKey($this->getApiKey());
    }

    public static function isUsableKey(string $key): bool
    {
        return str_starts_with($key, 'live_') || str_starts_with($key, 'test_');
    }

    public function getSource(): string
    {
        return $this->source === self::SOURCE_HTML ? self::SOURCE_HTML : self::SOURCE_URL;
    }

    /**
     * The options sent to the generate PDF endpoint, without the page source.
     *
     * @return array<string,mixed>
     */
    public function generateOptions(): array
    {
        $options = $this->options + [
            'pageSizeType' => $this->pageSize,
            'printBackground' => $this->printBackground,
        ];

        unset($options['url'], $options['html'], $options['jsonResponse']);

        return $options;
    }

    /**
     * @inheritdoc
     * @return array<int,array<int|string,mixed>>
     */
    protected function defineRules(): array
    {
        return [
            [['apiKey'], 'trim'],
            [['apiKey'], 'validateApiKey'],
            [['source'], 'in', 'range' => [self::SOURCE_URL, self::SOURCE_HTML]],
            [['pageSize'], 'in', 'range' => self::PAGE_SIZES],
            [['maxEntriesPerExport'], 'integer', 'min' => 1, 'max' => 200],
            [['throttle'], 'integer', 'min' => 0, 'max' => 10000],
            [['cacheMinutes'], 'integer', 'min' => 0, 'max' => 525600],
            [['printBackground', 'downloadRoute', 'linearize', 'deleteRemoteDocuments'], 'boolean'],
        ];
    }

    /**
     * A key typed in directly must look like a PDFGate key. A reference to an
     * environment variable is accepted as it is, because the variable may only
     * exist on another environment.
     */
    public function validateApiKey(string $attribute): void
    {
        $value = trim($this->apiKey);

        if ($value === '' || str_starts_with($value, '$')) {
            return;
        }

        if (!self::isUsableKey($value)) {
            $this->addError($attribute, \Craft::t('pdfgate', 'A PDFGate API key starts with live_ or test_.'));
        }
    }
}
