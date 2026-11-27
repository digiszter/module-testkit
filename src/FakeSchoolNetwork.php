<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use Psr\Http\Message\ServerRequestInterface;
use SchoolOs\ModuleApi\School\SchoolNetwork;

/** The school's network on given addresses: a request is inside when its `REMOTE_ADDR` server parameter is one of them. */
final class FakeSchoolNetwork implements SchoolNetwork
{
    /** @param list<string> $inside */
    public function __construct(private readonly array $inside = ['127.0.0.1'])
    {
    }

    public function contains(ServerRequestInterface $request): bool
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        return is_string($address) && in_array($address, $this->inside, true);
    }
}
