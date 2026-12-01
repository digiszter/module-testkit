<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\OutboundHttp;
use SchoolOs\ModuleApi\Integration\Outcome;

/**
 * An adapter's outbound calls without a network: the answers a test queued ({@see answer()}, {@see fail()}), in order,
 * and every call kept ({@see $calls}). Like the host, it refuses an address that is not https or not under an allowed
 * one (`$allowed`, the binding's allowlist), without sending anything.
 */
final class FakeOutboundHttp implements OutboundHttp
{
    /** @var list<array{function:string,instance:string,method:string,url:string,headers:array<string,string>,body:string}> */
    public array $calls = [];

    /** @var list<ResponseInterface|Outcome> */
    private array $queue = [];

    /** @param list<string> $allowed the allowlist (an address ending in `/` allows the paths under it) */
    public function __construct(private readonly array $allowed)
    {
    }

    /** @param array<string,string|list<string>> $headers */
    public function answer(int $status, string $body = '', array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, $body);
        return $this;
    }

    /** The next call gets no answer: the outcome says why (transient, permanent or uncertain). */
    public function fail(Outcome $outcome): self
    {
        $this->queue[] = $outcome;
        return $this;
    }

    public function send(string $function, string $instance, string $method, string $url, array $headers = [], string $body = ''): ResponseInterface
    {
        if (!str_starts_with($url, 'https://') || !$this->allows($url)) {
            throw new OutboundFailure(Outcome::permanent('refused: not an https address of its allowlist'));
        }
        $this->calls[] = ['function' => $function, 'instance' => $instance, 'method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue) ?? throw new \LogicException("No answer queued for $method $url");
        if ($next instanceof Outcome) {
            throw new OutboundFailure($next);
        }
        return $next;
    }

    private function allows(string $url): bool
    {
        foreach ($this->allowed as $allowed) {
            if ($url === $allowed || (str_ends_with($allowed, '/') && str_starts_with($url, $allowed) && !str_contains(substr($url, strlen($allowed)), '..'))) {
                return true;
            }
        }
        return false;
    }
}
