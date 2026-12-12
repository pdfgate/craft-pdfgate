<?php

declare(strict_types=1);

namespace PdfGate\Craft\Tests\Unit;

use PdfGate\Craft\models\AssetForm;
use PdfGate\Craft\models\CompressForm;
use PdfGate\Craft\models\ProtectForm;
use PdfGate\Craft\models\WatermarkForm;
use PdfGate\Craft\Tests\Support\FakeTransport;
use PdfGate\PdfGateClient;
use PHPUnit\Framework\TestCase;

final class AssetFormsTest extends TestCase
{
    private FakeTransport $transport;

    private PdfGateClient $client;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->client = PdfGateClient::createWithTransport('test_0123456789abcdef', $this->transport);
    }

    public function testModeDefaultsToReplaceAndRejectsUnknownValues(): void
    {
        $form = new CompressForm();
        $this->assertSame(AssetForm::MODE_REPLACE, $form->getMode());
        $this->assertTrue($form->validate());

        $form->setAttributes(['mode' => 'copy']);
        $this->assertSame(AssetForm::MODE_COPY, $form->getMode());
        $this->assertTrue($form->validate());

        $form->setAttributes(['mode' => 'elsewhere']);
        $this->assertFalse($form->validate());
        $this->assertSame(AssetForm::MODE_REPLACE, $form->getMode());
    }

    public function testCompressSendsTheLinearizeSetting(): void
    {
        $form = new CompressForm();
        $form->linearize = true;
        $this->transport->queueDocument('out_1');

        $document = $form->send($this->client, 'up_1');

        $request = $this->transport->requests[0];
        $this->assertSame('out_1', $document->getId());
        $this->assertSame('POST', $request->getMethod());
        $this->assertStringEndsWith('/compress/pdf', $request->getUrl());
        $this->assertSame(['documentId' => 'up_1', 'linearize' => true, 'jsonResponse' => true], $request->getJsonBody());
    }

    public function testLinearizeCannotBeSetFromTheDialog(): void
    {
        $form = new CompressForm();
        $form->setAttributes(['linearize' => '1', 'mode' => 'replace']);

        $this->assertFalse($form->linearize);
    }

    public function testTextWatermarkRequest(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes([
            'type' => 'text',
            'text' => '  DRAFT ',
            'fontSize' => '60',
            'fontColor' => '#ff0000',
            'opacity' => '25',
            'rotate' => '-30',
            'mode' => 'copy',
        ]);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertSame([
            'documentId' => 'up_1',
            'type' => 'text',
            'opacity' => 0.25,
            'rotate' => -30,
            'text' => 'DRAFT',
            'fontSize' => 60,
            'fontColor' => '#ff0000',
        ], $form->request('up_1'));
        $this->assertSame('watermarked', $form->suffix());
    }

    public function testColorPostedWithoutHashByTheColorFieldGetsOne(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['text' => 'DRAFT', 'fontColor' => 'CC0000']);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertSame('#cc0000', $form->request('up_1')['fontColor']);
    }

    public function testEmptyColorIsLeftOut(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['text' => 'DRAFT', 'fontColor' => '']);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertArrayNotHasKey('fontColor', $form->request('up_1'));
    }

    public function testTextWatermarkGoesToTheWatermarkEndpoint(): void
    {
        $form = new WatermarkForm();
        $this->transport->queueDocument('out_1');

        $form->send($this->client, 'up_1');

        $request = $this->transport->requests[0];
        $body = $request->getMultipartBody();
        $this->assertStringEndsWith('/watermark/pdf', $request->getUrl());
        $this->assertNotNull($body);
        $this->assertSame('CONFIDENTIAL', $body['text']);
        $this->assertSame('text', $body['type']);
    }

    public function testTextWatermarkNeedsATextAndSaneNumbers(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['text' => '   ', 'fontSize' => '0', 'opacity' => '300', 'rotate' => '720', 'fontColor' => 'red']);

        $this->assertFalse($form->validate());
        $errors = array_keys($form->getErrors());
        sort($errors);
        $this->assertSame(['fontColor', 'fontSize', 'opacity', 'rotate', 'text'], $errors);
    }

    public function testImageWatermarkNeedsAnImage(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => '', 'text' => '']);

        $this->assertFalse($form->validate());
        $this->assertSame(['imageAssetId'], array_keys($form->getErrors()));
    }

    public function testImageWatermarkReadsTheIdPostedByTheAssetField(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => ['42'], 'imageWidth' => '120', 'opacity' => '50', 'rotate' => '0']);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertSame(42, $form->getImageAssetId());
    }

    public function testImageWatermarkRequestCarriesTheFileAndNoTextFields(): void
    {
        $image = new \CURLFile(__FILE__, 'image/png', 'logo.png');
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => [42], 'imageWidth' => '120', 'opacity' => '50', 'rotate' => '0']);
        $form->setImage($image);

        $this->assertSame([
            'documentId' => 'up_1',
            'type' => 'image',
            'opacity' => 0.5,
            'rotate' => 0,
            'watermark' => $image,
            'imageWidth' => 120,
        ], $form->request('up_1'));
    }

    public function testImageHeightFollowsTheWidthSoTheImageKeepsItsProportions(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => [42], 'imageWidth' => '200']);
        $form->setImage(new \CURLFile(__FILE__, 'image/png', 'logo.png'), 400, 160);

        $request = $form->request('up_1');

        $this->assertSame(200, $request['imageWidth']);
        $this->assertSame(80, $request['imageHeight']);
    }

    public function testNoSizeIsSentWhenTheWidthIsEmptyEvenIfTheImageSizeIsKnown(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => [42], 'imageWidth' => '']);
        $form->setImage(new \CURLFile(__FILE__, 'image/png', 'logo.png'), 400, 160);

        $request = $form->request('up_1');

        $this->assertArrayNotHasKey('imageWidth', $request);
        $this->assertArrayNotHasKey('imageHeight', $request);
    }

    public function testImageWidthIsLeftOutWhenEmpty(): void
    {
        $form = new WatermarkForm();
        $form->setAttributes(['type' => 'image', 'imageAssetId' => [42], 'imageWidth' => '']);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertArrayNotHasKey('imageWidth', $form->request('up_1'));
    }

    public function testProtectNeedsAPasswordToOpen(): void
    {
        $form = new ProtectForm();
        $form->setAttributes(['userPassword' => '']);

        $this->assertFalse($form->validate());
        $this->assertSame(['userPassword'], array_keys($form->getErrors()));
    }

    public function testProtectUsesTheOpenPasswordAsOwnerPasswordWhenNoneIsGiven(): void
    {
        $form = new ProtectForm();
        $form->setAttributes(['userPassword' => 'open-sesame', 'disablePrint' => '1', 'disableCopy' => '', 'disableEditing' => '1']);

        $this->assertTrue($form->validate(), json_encode($form->getErrors()) ?: '');
        $this->assertSame([
            'documentId' => 'up_1',
            'userPassword' => 'open-sesame',
            'ownerPassword' => 'open-sesame',
            'disablePrint' => true,
            'disableCopy' => false,
            'disableEditing' => true,
        ], $form->request('up_1'));
    }

    public function testProtectKeepsASeparateOwnerPasswordAndCallsTheProtectEndpoint(): void
    {
        $form = new ProtectForm();
        $form->setAttributes(['userPassword' => 'open-sesame', 'ownerPassword' => 'owner-only']);
        $this->transport->queueDocument('out_1');

        $form->send($this->client, 'up_1');

        $request = $this->transport->requests[0];
        $body = $request->getJsonBody();
        $this->assertStringEndsWith('/protect/pdf', $request->getUrl());
        $this->assertNotNull($body);
        $this->assertSame('owner-only', $body['ownerPassword']);
        $this->assertSame('protected', $form->suffix());
    }

    public function testSuccessMessagesCountTheFiles(): void
    {
        $this->assertSame('PDF compressed.', (new CompressForm())->successMessage(1));
        $this->assertSame('3 PDFs compressed.', (new CompressForm())->successMessage(3));
        $this->assertSame('PDF watermarked.', (new WatermarkForm())->successMessage(1));
        $this->assertSame('2 PDFs protected.', (new ProtectForm())->successMessage(2));
    }

    public function testEachFormNamesItsOperation(): void
    {
        $this->assertSame('compress', CompressForm::operation());
        $this->assertSame('watermark', WatermarkForm::operation());
        $this->assertSame('protect', ProtectForm::operation());
        $this->assertSame('Watermark PDF', WatermarkForm::title());
    }
}
