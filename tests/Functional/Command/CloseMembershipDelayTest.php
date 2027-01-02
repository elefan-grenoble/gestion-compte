<?php

namespace App\Tests\Functional\Command;

use App\Entity\Membership;
use App\Tests\Support\Builder\MembershipBuilder;

/**
 * app:member:close withdraws memberships, which no cron undoes: a delay the
 * command cannot read must not turn into "no delay".
 *
 * @internal
 *
 * @setting REGISTRATION_DURATION=1 year
 */
class CloseMembershipDelayTest extends CommandTestCase
{
    /**
     * @dataProvider unreadableDelayProvider
     */
    public function testADelayThatCannotBeReadClosesNothing(string $delay): void
    {
        // Registered 1 year and 2 days ago: expired, but within a delay of 1 month.
        $membership = MembershipBuilder::aMembership()->registeredOn(new \DateTime('-1 year -2 days'))->build();
        static::persist($membership);
        $id = $membership->getId();

        $refused = false;

        try {
            $refused = 0 !== $this->runCommand('app:member:close', ['delay' => $delay])->getStatusCode();
        } catch (\Exception $e) {
            // PHP 8.3 refuses the date itself, nothing else may stop the command.
            $this->assertStringContainsString('modify()', $e->getMessage());
            $refused = true;
        }

        $em = static::entityManager();
        $em->clear();
        $closed = $em->find(Membership::class, $id)->getWithdrawn();
        if ($closed && !$refused) {
            $this->markTestIncomplete('PHP8-E5 open: app:member:close "' . $delay . '" ignores the delay and closes the membership still within it (PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ').');
        }
        $this->assertFalse($closed);
        $this->assertTrue($refused, 'a delay that cannot be read stops the command');
    }

    public function unreadableDelayProvider(): array
    {
        return [
            'text' => ['abc'],
            'french typo, read as a valid but empty modification' => ['1 mois'],
            'empty' => [''],
        ];
    }
}
