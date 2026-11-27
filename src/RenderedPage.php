<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use SchoolOs\ModuleApi\Http\Page;

/**
 * The page frame of the tests: the module's template rendered with {@see TestView}, under an `<h1>` of the title, no
 * frame. The response's body is the HTML; the last rendered page's parts stay readable.
 */
final class RenderedPage implements Page
{
    public string $title = '';

    /** @var list<string> */
    public array $styles = [];

    public function render(string $title, string $template, array $data = [], array $styles = [], array $scripts = []): ResponseInterface
    {
        $this->title = $title;
        $this->styles = $styles;
        $view = new TestView();
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], '<h1>'.$view->e($title).'</h1>'.$view->render($template, $data));
    }

    public function renderBody(string $template, array $data = [], array $styles = [], array $scripts = []): ResponseInterface
    {
        $this->styles = $styles;
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], (new TestView())->render($template, $data));
    }

    public function forbidden(): ResponseInterface
    {
        return new Response(403, [], 'forbidden');
    }

    public function notFound(): ResponseInterface
    {
        return new Response(404, [], 'not found');
    }
}
