<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Integration\ExternalId;
use SchoolOs\ModuleApi\Integration\InboundHandler;
use SchoolOs\ModuleApi\Integration\InboundMessage;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\InvalidInput;

/**
 * The shared invariants of a function's handler (D-24), checked without a host: a valid message is accepted, the same
 * external id again is a duplicate (nothing happens twice), the same value from another source is another record, and
 * wrong data is refused as the user's input ({@see InvalidInput}) without a commit. Every broken rule is one line;
 * none: it conforms. `$committed` counts the handler's records (e.g. the rows of its table), to see what it wrote.
 */
final class InboundConformance
{
    /**
     * @param array<string,mixed> $valid one valid message's data
     * @param array<string,mixed> $invalid data the function's schema refuses
     * @param \Closure():int $committed
     * @return list<string>
     */
    public static function problems(InboundHandler $handler, array $valid, array $invalid, \Closure $committed): array
    {
        $problems = [];
        $at = new \DateTimeImmutable('2026-01-05T08:00:00+01:00');
        $before = $committed();
        $first = $handler->receive(new InboundMessage(new ExternalId('conformance', 'msg-1'), $at, $valid));
        if ($first->kind !== Outcome::ACCEPTED) {
            $problems[] = "a valid message is {$first->kind}, not accepted";
        }
        if ($committed() !== $before + 1) {
            $problems[] = 'an accepted message committed '.($committed() - $before).' records, not one';
        }
        $again = $handler->receive(new InboundMessage(new ExternalId('conformance', 'msg-1'), $at, $valid));
        if ($again->kind !== Outcome::DUPLICATE) {
            $problems[] = "the same external id again is {$again->kind}, not duplicate";
        }
        if ($committed() !== $before + 1) {
            $problems[] = 'a duplicate committed a record again';
        }
        $other = $handler->receive(new InboundMessage(new ExternalId('conformance_other', 'msg-1'), $at, $valid));
        if ($other->kind !== Outcome::ACCEPTED) {
            $problems[] = "the same id from another source is {$other->kind}, not accepted (the source is part of the key)";
        }
        $count = $committed();
        try {
            $wrong = $handler->receive(new InboundMessage(new ExternalId('conformance', 'msg-2'), $at, $invalid));
            if ($wrong->kind !== Outcome::PERMANENT) {
                $problems[] = "wrong data is {$wrong->kind}, not refused (InvalidInput or a permanent outcome)";
            }
        } catch (InvalidInput) {
            // refused as the user's input: the host makes it a permanent outcome
        }
        if ($committed() !== $count) {
            $problems[] = 'wrong data committed a record';
        }
        return $problems;
    }
}
