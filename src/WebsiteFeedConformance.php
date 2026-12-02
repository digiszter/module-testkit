<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Website\Poster;
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;

/**
 * The shared invariants of a `core.website_feed` adapter ({@see WebsiteFeedSource}), without a host: what a host relies
 * on. Run it against the adapter on a synthetic website (its outbound calls answered by a test double), whose list can be
 * read and every image of it too; it returns the rules broken, in sentences ([]: none):
 * - a list read twice gives the same posters, keys and fingerprints (a read changes nothing);
 * - the image of every poster of the list is given;
 * - the image of a poster not on the list (an unknown key and image reference) is refused (an `OutboundFailure` or an
 *   `InvalidInput`), never another poster's image;
 * - a list that cannot be read is an `OutboundFailure`, never an empty list (checked with `$unreadable`, the same adapter
 *   on a website that does not answer or answers with a document of a wrong shape).
 */
final class WebsiteFeedConformance
{
    /** @return list<string> */
    public static function problems(WebsiteFeedSource $source, ?WebsiteFeedSource $unreadable = null): array
    {
        $problems = [];
        try {
            $first = $source->posters();
            $second = $source->posters();
        } catch (\Throwable $e) {
            return ['the list of the synthetic website can be read ('.$e::class.': '.$e->getMessage().')'];
        }
        $shape = static fn (Poster $poster): string => $poster->key.'|'.$poster->fingerprint.'|'.$poster->image;
        if (array_map($shape, $first->posters) !== array_map($shape, $second->posters) || $first->complete !== $second->complete) {
            $problems[] = 'a list read twice gives the same posters, keys and fingerprints';
        }
        foreach ($first->posters as $poster) {
            try {
                $source->image($poster);
            } catch (\Throwable $e) {
                $problems[] = "the image of the poster {$poster->key} of the list is given (".$e::class.')';
            }
        }
        $stranger = new Poster('conformance-no-such-poster', '', 'https://conformance.invalid/no-such-poster.jpg', 'conformance', '', '2099-12-31');
        try {
            $source->image($stranger);
            $problems[] = 'the image of a poster not on the list is refused';
        } catch (OutboundFailure|InvalidInput) {
        } catch (\Throwable $e) {
            $problems[] = 'the image of a poster not on the list is refused with an OutboundFailure or an InvalidInput, not '.$e::class;
        }
        if ($unreadable !== null) {
            try {
                $unreadable->posters();
                $problems[] = 'a list that cannot be read is an OutboundFailure, never a list';
            } catch (OutboundFailure) {
            } catch (\Throwable $e) {
                $problems[] = 'a list that cannot be read is an OutboundFailure, not '.$e::class;
            }
        }
        return $problems;
    }
}
