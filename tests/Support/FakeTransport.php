<?php

declare(strict_types=1);

namespace PdfGate\Craft\Tests\Support;

use PdfGate\Http\HttpRequest;
use PdfGate\Http\HttpResponse;
use PdfGate\Http\HttpTransportInterface;

/**
 * Records requests and replies with queued responses.
 */
final class FakeTransport implements HttpTransportInterface
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var list<HttpResponse> */
    private array $queue = [];

    /**
     * Queues the JSON answer PDFGate gives for a processed document.
     */
    public function queueDocument(string $id): self
    {
        $this->queue[] = new HttpResponse(
            200,
            (string) json_encode([
                'id' => $id,
                'status' => 'completed',
                'type' => 'processed',
                'size' => 1024,
                'createdAt' => '2026-12-12T08:00:00.000Z',
            ]),
            ['content-type' => 'application/json']
        );

        return $this;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;

        $response = array_shift($this->queue);
        if ($response === null) {
            throw new \RuntimeException('No queued response for ' . $request->getMethod() . ' ' . $request->getUrl());
        }

        return $response;
    }
}
