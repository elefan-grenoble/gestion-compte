<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Beneficiary;
use App\Entity\Event;
use App\Entity\Membership;
use App\Entity\Proxy;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class EventTest extends TestCase
{
    /**
     * A proxy waiting for its owner has none (I-BUG-2: the filter
     * dereferenced the missing owner).
     */
    public function testProxiesByOwnerSkipTheProxiesWaitingForAnOwner(): void
    {
        $owner = new Beneficiary();
        $membership = new Membership();
        $membership->setMainBeneficiary($owner);
        $owner->setMembership($membership);

        $event = new Event();
        $held = (new Proxy())->setOwner($owner);
        $event->addProxy($held);
        $event->addProxy((new Proxy())->setGiver(new Membership()));

        $this->assertSame([$held], array_values($event->getProxiesByOwnerMembershipMainBeneficiary($owner)->toArray()));
    }

    /**
     * The duration shown next to an event, in the event widget and in the
     * admin list.
     *
     * @dataProvider durationProvider
     */
    public function testTheDurationOfAnEventIsReadable(string $start, ?string $end, ?string $duration): void
    {
        $timezone = new \DateTimeZone('Europe/Paris');
        $event = new Event();
        $event->setDate(new \DateTime($start, $timezone));
        $event->setEnd($end ? new \DateTime($end, $timezone) : null);

        $this->assertSame($duration, $event->getDuration());
    }

    public function durationProvider(): array
    {
        return [
            'an evening' => ['2026-06-10 18:30', '2026-06-10 21:00', '2h 30 min'],
            'over midnight' => ['2026-12-31 20:00', '2027-01-01 02:00', '6h'],
            'one day' => ['2026-06-10 09:00', '2026-06-11 09:00', '1 jour'],
            'several days over the end of a month' => ['2026-06-30 09:00', '2026-07-02 18:00', '2 jours 9h'],
            'the weekend the clocks go forward' => ['2026-03-28 10:00', '2026-03-29 18:00', '1 jour 8h'],
            'the night the clocks go forward' => ['2026-03-28 20:00', '2026-03-29 06:00', '9h'],
            'the weekend the clocks go back' => ['2026-10-24 10:00', '2026-10-25 18:00', '1 jour 8h'],
            'the night the clocks go back' => ['2026-10-24 20:00', '2026-10-25 06:00', '11h'],
            'two months' => ['2026-07-01 09:00', '2026-09-01 09:00', '2 mois'],
            'one year' => ['2026-09-01 09:00', '2027-09-01 09:00', '1 an'],
            'without end' => ['2026-06-10 18:30', null, null],
        ];
    }
}
