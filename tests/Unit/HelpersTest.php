<?php

declare(strict_types=1);

namespace PdfGate\Craft\Tests\Unit;

use PdfGate\Craft\helpers\ApiErrorMessage;
use PdfGate\Craft\helpers\DownloadToken;
use PdfGate\Craft\helpers\Html;
use PdfGate\Craft\helpers\RateLimiter;
use PdfGate\Exception\ApiException;
use PdfGate\Exception\TransportException;
use PHPUnit\Framework\TestCase;
use yii\caching\ArrayCache;

final class HelpersTest extends TestCase
{
    public function testApiMessageIsShownToTheEditor(): void
    {
        $exception = new ApiException(401, '{"statusCode":401,"message":"Invalid api key"}');

        $this->assertSame('PDFGate: Invalid api key', ApiErrorMessage::from($exception));
    }

    public function testListOfApiMessagesIsJoined(): void
    {
        $exception = new ApiException(400, '{"message":["text must be a string","opacity must not be greater than 1"]}');

        $this->assertSame(
            'PDFGate: text must be a string opacity must not be greater than 1',
            ApiErrorMessage::from($exception)
        );
    }

    public function testBodyWithoutMessageFallsBackToTheStatus(): void
    {
        $this->assertSame(
            'PDFGate responded with status 502.',
            ApiErrorMessage::from(new ApiException(502, '<html>Bad gateway</html>'))
        );
    }

    public function testTransportErrorsKeepTheirOwnMessage(): void
    {
        $this->assertSame('Connection timed out', ApiErrorMessage::from(new TransportException('Connection timed out')));
    }

    public function testDownloadSignatureMatchesOnlyItsEntryAndSite(): void
    {
        $signature = DownloadToken::create('secret', 12, 1);

        $this->assertSame(64, strlen($signature));
        $this->assertTrue(DownloadToken::isValid('secret', 12, 1, $signature));
        $this->assertFalse(DownloadToken::isValid('secret', 13, 1, $signature));
        $this->assertFalse(DownloadToken::isValid('secret', 12, 2, $signature));
        $this->assertFalse(DownloadToken::isValid('other-secret', 12, 1, $signature));
    }

    public function testMissingSignatureOrSecurityKeyIsNeverValid(): void
    {
        $this->assertFalse(DownloadToken::isValid('secret', 12, 1, null));
        $this->assertFalse(DownloadToken::isValid('secret', 12, 1, ''));
        $this->assertFalse(DownloadToken::isValid('', 12, 1, DownloadToken::create('', 12, 1)));
    }

    public function testRateLimiterAllowsUpToTheLimitInOneMinute(): void
    {
        $cache = new ArrayCache();
        $now = 1_800_000_000;

        $this->assertTrue(RateLimiter::allow($cache, '203.0.113.5', 2, $now));
        $this->assertTrue(RateLimiter::allow($cache, '203.0.113.5', 2, $now + 10));
        $this->assertFalse(RateLimiter::allow($cache, '203.0.113.5', 2, $now + 20));
    }

    public function testRateLimiterCountsEachClientOnItsOwnAndStartsAgainNextMinute(): void
    {
        $cache = new ArrayCache();
        $now = 1_800_000_040 - (1_800_000_040 % 60);

        $this->assertTrue(RateLimiter::allow($cache, '203.0.113.5', 1, $now));
        $this->assertFalse(RateLimiter::allow($cache, '203.0.113.5', 1, $now + 30));
        $this->assertTrue(RateLimiter::allow($cache, '203.0.113.9', 1, $now + 30));
        $this->assertTrue(RateLimiter::allow($cache, '203.0.113.5', 1, $now + 60));
    }

    public function testRateLimiterWithZeroLimitAlwaysAllows(): void
    {
        $cache = new ArrayCache();

        for ($i = 0; $i < 50; $i++) {
            $this->assertTrue(RateLimiter::allow($cache, '203.0.113.5', 0));
        }
    }

    public function testBaseTagIsAddedAfterTheHeadTag(): void
    {
        $html = '<html><head lang="en"><title>x</title></head><body></body></html>';

        $this->assertSame(
            '<html><head lang="en"><base href="https://example.com/"><title>x</title></head><body></body></html>',
            Html::withBase($html, 'https://example.com')
        );
    }

    public function testExistingBaseTagIsKept(): void
    {
        $html = '<html><head><base href="https://cdn.example.com/"></head></html>';

        $this->assertSame($html, Html::withBase($html, 'https://example.com/'));
    }

    public function testPageWithoutHeadOrBaseUrlIsLeftAlone(): void
    {
        $this->assertSame('<p>x</p>', Html::withBase('<p>x</p>', 'https://example.com/'));
        $this->assertSame('<head></head>', Html::withBase('<head></head>', ''));
    }

    public function testBaseUrlIsEscaped(): void
    {
        $this->assertStringContainsString(
            '<base href="https://example.com/a&quot;b/">',
            Html::withBase('<head></head>', 'https://example.com/a"b')
        );
    }

    public function testPdfFilenameIsBuiltFromTheSlug(): void
    {
        $this->assertSame('about-us.pdf', Html::pdfFilename('about-us'));
        $this->assertSame('über-uns.pdf', Html::pdfFilename('über-uns'));
        $this->assertSame('a-b-c.pdf', Html::pdfFilename('a/b\\c'));
        $this->assertSame('entry-7.pdf', Html::pdfFilename(null, 'entry-7'));
        $this->assertSame('entry.pdf', Html::pdfFilename('../'));
    }

    public function testDuplicateFilenamesGetANumber(): void
    {
        $taken = ['about.pdf' => 'x', 'about-2.pdf' => 'y'];

        $this->assertSame('terms.pdf', Html::uniqueFilename($taken, 'terms.pdf'));
        $this->assertSame('about-3.pdf', Html::uniqueFilename($taken, 'about.pdf'));
    }
}
