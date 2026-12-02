<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit\Tests;

use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\Website\Poster;
use SchoolOs\ModuleApi\Website\PosterImage;
use SchoolOs\ModuleApi\Website\PosterList;
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;
use SchoolOs\ModuleTestkit\FakeWebsiteFeed;
use SchoolOs\ModuleTestkit\WebsiteFeedConformance;

/** The in-memory website keeps the port's rules, and the conformance check sees an adapter that does not. */
final class FakeWebsiteFeedTest extends TestCase
{
    public function testTheFakeConforms(): void
    {
        $this->assertSame([], WebsiteFeedConformance::problems($this->site(), (new FakeWebsiteFeed())->failList()));
        $this->assertSame([], WebsiteFeedConformance::problems(new FakeWebsiteFeed()), 'an empty website too');
    }

    public function testItsListImagesAndFailures(): void
    {
        $site = $this->site();
        $this->assertTrue($site->posters()->complete);
        $this->assertFalse($site->partial()->posters()->complete);
        $poster = $site->posters()->posters[0];
        $this->assertSame('image/jpeg', $site->image($poster)->type);
        $this->assertSame(['event-1'], $site->fetched);
        $moved = new Poster('event-1', '', 'https://www.example.org/elsewhere.jpg', 'v1', '', '2099-12-31');
        $this->assertSame('permanent', $this->failure(static fn () => $site->image($moved))->outcome->kind, 'only the image of the list as it is now');
        $broken = new Poster('event-3', '', 'https://www.example.org/3.jpg', 'v1', '', '2099-12-31');
        $site->put($broken, new OutboundFailure(Outcome::transient('busy', 30)));
        $this->assertSame('transient', $this->failure(static fn () => $site->image($broken))->outcome->kind);
        $site->remove('event-3')->failList();
        $this->assertSame('transient', $this->failure(static fn () => $site->posters())->outcome->kind);
        $this->assertCount(2, $site->failList(false)->posters()->posters);
    }

    public function testTheConformanceSeesABrokenAdapter(): void
    {
        $empty = new class implements WebsiteFeedSource {
            private int $reads = 0;

            public function posters(): PosterList
            {
                // a second read differs, and an unreadable website gives an empty list instead of a failure
                return new PosterList(++$this->reads === 1 ? [new Poster('a', '', 'https://www.example.org/a.jpg', 'v1', '', '2099-12-31')] : []);
            }

            public function image(Poster $poster): PosterImage
            {
                return new PosterImage("\xFF\xD8\xFFsample", 'image/jpeg');
            }
        };
        $this->assertSame([
            'a list read twice gives the same posters, keys and fingerprints',
            'the image of a poster not on the list is refused',
            'a list that cannot be read is an OutboundFailure, never a list',
        ], WebsiteFeedConformance::problems($empty, clone $empty));
    }

    private function site(): FakeWebsiteFeed
    {
        $jpeg = new PosterImage("\xFF\xD8\xFFsample", 'image/jpeg');
        return (new FakeWebsiteFeed())
            ->put(new Poster('event-1', 'Sample concert', 'https://www.example.org/1.jpg', 'v1', '', '2099-12-31'), $jpeg)
            ->put(new Poster('event-2', '', 'https://www.example.org/2.png', 'v7', '2026-12-01', '2099-12-31'), new PosterImage("\x89PNG\r\n\x1A\nsample", 'image/png'));
    }

    private function failure(\Closure $call): OutboundFailure
    {
        try {
            $call();
        } catch (OutboundFailure $e) {
            return $e;
        }
        $this->fail('no OutboundFailure');
    }
}
