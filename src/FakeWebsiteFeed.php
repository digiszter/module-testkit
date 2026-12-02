<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\Website\Poster;
use SchoolOs\ModuleApi\Website\PosterImage;
use SchoolOs\ModuleApi\Website\PosterList;
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;

/**
 * An in-memory website (`core.website_feed`) for a host's tests, keeping the port's rules: posters with their images
 * ({@see put()}), a list that left entries out ({@see partial()}), a list or an image that cannot be read (a failure
 * given), and every image fetched ({@see $fetched}, by key). An image is given only for a poster of the list as it is now.
 */
final class FakeWebsiteFeed implements WebsiteFeedSource
{
    /** @var list<string> the keys whose image was fetched, in order */
    public array $fetched = [];

    /** @var array<string,array{Poster,PosterImage|\Throwable}> key → the poster and its image (or what fetching it throws) */
    private array $posters = [];

    private bool $complete = true;

    private ?\Throwable $listFailure = null;

    /** Puts a poster on the website (a poster of the same key is replaced), with its image or what fetching it throws. */
    public function put(Poster $poster, PosterImage|\Throwable $image): self
    {
        $this->posters[$poster->key] = [$poster, $image];
        return $this;
    }

    /** Takes a poster off the website. */
    public function remove(string $key): self
    {
        unset($this->posters[$key]);
        return $this;
    }

    /** The list leaves out entries it could not read (it is not complete), or not. */
    public function partial(bool $partial = true): self
    {
        $this->complete = !$partial;
        return $this;
    }

    /** The list cannot be read: true a transient failure, or the failure given; false: it can again. */
    public function failList(\Throwable|bool $failure = true): self
    {
        $this->listFailure = match (true) {
            $failure instanceof \Throwable => $failure,
            $failure => new OutboundFailure(Outcome::transient('the website does not answer', 60)),
            default => null,
        };
        return $this;
    }

    public function posters(): PosterList
    {
        if ($this->listFailure !== null) {
            throw $this->listFailure;
        }
        return new PosterList(array_map(static fn (array $entry): Poster => $entry[0], array_values($this->posters)), $this->complete);
    }

    public function image(Poster $poster): PosterImage
    {
        [$current, $image] = $this->posters[$poster->key] ?? [null, null];
        if ($current === null || $image === null || $current->image !== $poster->image) {
            throw new OutboundFailure(Outcome::permanent('no such poster image on the website'));
        }
        $this->fetched[] = $poster->key;
        if ($image instanceof \Throwable) {
            throw $image;
        }
        return $image;
    }
}
