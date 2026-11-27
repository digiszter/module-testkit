<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use SchoolOs\ModuleApi\Http\Confirmation;
use SchoolOs\ModuleApi\Http\Responses;

/**
 * The responses port as plain PSR-7 responses: a fragment rendered with {@see TestView}, the toasts and events in the
 * `HX-Trigger` header as the host writes them, a dialog as JSON of its fields.
 */
final class TestResponses implements Responses
{
    public function fragment(string $template, array $data = [], int $status = 200): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], (new TestView())->render($template, $data));
    }

    public function toast(ResponseInterface $response, string $type, string $text): ResponseInterface
    {
        return $this->trigger($response, 'dg:toast', ['type' => $type, 'text' => $text]);
    }

    public function event(ResponseInterface $response, string $event): ResponseInterface
    {
        return $this->trigger($response, $event, true);
    }

    public function redirect(string $path): ResponseInterface
    {
        return new Response(200, ['HX-Redirect' => $path]);
    }

    public function confirm(Confirmation $confirmation): ResponseInterface
    {
        return $this->json((array) $confirmation);
    }

    public function json(array $data, int $status = 200): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function spreadsheet(string $fileName, array $sheets): ResponseInterface
    {
        $list = [];
        foreach ($sheets as $name => $rows) {
            $list[] = ['name' => (string) $name, 'rows' => $rows];
        }
        return $this->json(['fileName' => $fileName, 'sheets' => $list]);
    }

    /** The PDF as the host sends it: to open in the browser (`inline`), under its file name. */
    public function pdf(string $pdf, string $fileName): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addcslashes($fileName, '"\\').'"',
            'Content-Length' => (string) strlen($pdf)], $pdf);
    }

    public function forbidden(string $message = 'Nincs jogosultság a művelethez.', string $rule = ''): ResponseInterface
    {
        return $this->toast(new Response(403), 'error', $message);
    }

    public function notFound(string $message = 'Nincs ilyen elem.'): ResponseInterface
    {
        return $this->toast(new Response(404), 'error', $message);
    }

    public function invalid(string $message): ResponseInterface
    {
        return $this->toast(new Response(422), 'error', $message);
    }

    /** Marks the response with `X-Uncounted: 1`, so a test can see it. */
    public function uncounted(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('X-Uncounted', '1');
    }

    private function trigger(ResponseInterface $response, string $event, mixed $value): ResponseInterface
    {
        $events = json_decode($response->getHeaderLine('HX-Trigger') ?: '{}', true);
        $events = is_array($events) ? $events : [];
        $events[$event] = $value;
        return $response->withHeader('HX-Trigger', (string) json_encode($events, JSON_UNESCAPED_SLASHES));
    }
}
