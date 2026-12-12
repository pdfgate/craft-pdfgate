<?php

declare(strict_types=1);

namespace PdfGate\Craft\Tests\Unit;

use PdfGate\Craft\models\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('PDFGATE_TEST_KEY');
        unset($_SERVER['PDFGATE_TEST_KEY'], $_ENV['PDFGATE_TEST_KEY']);
    }

    public function testKeyPrefixesAcceptedByTheSdkAreUsable(): void
    {
        $this->assertTrue(Settings::isUsableKey('live_abc'));
        $this->assertTrue(Settings::isUsableKey('test_abc'));
        $this->assertFalse(Settings::isUsableKey(''));
        $this->assertFalse(Settings::isUsableKey('sk_abc'));
    }

    public function testNoKeyMeansNotUsable(): void
    {
        $settings = new Settings();

        $this->assertSame('', $settings->getApiKey());
        $this->assertFalse($settings->hasUsableApiKey());
    }

    public function testKeyTypedInDirectlyIsTrimmed(): void
    {
        $settings = new Settings(['apiKey' => '  test_0123456789abcdef ']);

        $this->assertSame('test_0123456789abcdef', $settings->getApiKey());
        $this->assertTrue($settings->hasUsableApiKey());
    }

    public function testKeyIsReadFromAnEnvironmentVariable(): void
    {
        putenv('PDFGATE_TEST_KEY=test_fromenv');
        $settings = new Settings(['apiKey' => '$PDFGATE_TEST_KEY']);

        $this->assertSame('test_fromenv', $settings->getApiKey());
        $this->assertTrue($settings->hasUsableApiKey());
    }

    public function testMissingEnvironmentVariableIsNotUsable(): void
    {
        $settings = new Settings(['apiKey' => '$PDFGATE_TEST_KEY']);

        $this->assertFalse($settings->hasUsableApiKey());
    }

    public function testLiteralKeyWithWrongPrefixFailsValidation(): void
    {
        $settings = new Settings(['apiKey' => 'not-a-key']);

        $this->assertFalse($settings->validate());
        $this->assertArrayHasKey('apiKey', $settings->getErrors());
    }

    public function testEnvironmentVariableReferencePassesValidation(): void
    {
        $settings = new Settings(['apiKey' => '$PDFGATE_API_KEY']);

        $this->assertTrue($settings->validate());
    }

    public function testEmptyKeyPassesValidationSoThePluginCanBeInstalledFirst(): void
    {
        $this->assertTrue((new Settings())->validate());
    }

    public function testUnknownSourceFailsValidationAndFallsBackToUrl(): void
    {
        $settings = new Settings(['source' => 'screenshot']);

        $this->assertFalse($settings->validate());
        $this->assertSame(Settings::SOURCE_URL, $settings->getSource());
    }

    public function testHtmlSourceIsKept(): void
    {
        $this->assertSame(Settings::SOURCE_HTML, (new Settings(['source' => 'html']))->getSource());
    }

    public function testNumbersOutOfRangeFailValidation(): void
    {
        $settings = new Settings(['maxEntriesPerExport' => 0, 'throttle' => -1, 'cacheMinutes' => -5, 'pageSize' => 'b5']);

        $this->assertFalse($settings->validate());
        $this->assertSame(
            ['cacheMinutes', 'maxEntriesPerExport', 'pageSize', 'throttle'],
            $this->sorted(array_keys($settings->getErrors()))
        );
    }

    public function testGenerateOptionsComeFromThePageSettings(): void
    {
        $settings = new Settings(['pageSize' => 'letter', 'printBackground' => false]);

        $this->assertSame(['pageSizeType' => 'letter', 'printBackground' => false], $settings->generateOptions());
    }

    public function testOptionsFromTheConfigFileWinAndNeverSetThePageSource(): void
    {
        $settings = new Settings([
            'pageSize' => 'a4',
            'options' => [
                'pageSizeType' => 'a3',
                'margin' => ['top' => '20mm'],
                'url' => 'https://example.com',
                'html' => '<p>x</p>',
                'jsonResponse' => false,
            ],
        ]);

        $this->assertSame(
            ['pageSizeType' => 'a3', 'margin' => ['top' => '20mm'], 'printBackground' => true],
            $settings->generateOptions()
        );
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
