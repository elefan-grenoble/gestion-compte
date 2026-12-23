<?php

namespace App\Tests\Functional\Controller;

use App\Entity\TimeLog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\PersistsEntities;

/**
 * The follow-up lists of the ambassadors (/ambassador/).
 *
 * @internal
 */
class AmbassadorControllerTest extends FunctionalTestCase
{
    use PersistsEntities;

    public function testTheMembersLateOnTheirShiftsAreExportedAsCsv(): void
    {
        $client = static::createClient();
        $registeredOn = new \DateTime('-2 months');
        $late = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Camille', 'Martin'))
            ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Dominique', 'Durand'))
            ->registeredOn($registeredOn)
            ->build()
        ;
        $upToDate = MembershipBuilder::aMembership()->build();
        static::persist($late, $upToDate, $this->aTimeLog($late, -180), $this->aTimeLog($upToDate, 180));
        static::entityManager()->clear(); // read the entities as stored, as a request does
        static::logIn($client, static::persist(UserBuilder::aUser()->withRoles('ROLE_USER_MANAGER')->build()));

        $crawler = $client->request('GET', '/ambassador/shifttimelog');
        ob_start(); // the kernel sends a streamed response while it handles the request

        try {
            $client->submit($crawler->selectButton('Export CSV')->form());
        } finally {
            $csv = ob_get_clean();
        }

        $response = $client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $rows = array_map('str_getcsv', explode("\n", trim($csv)));
        $this->assertCount(1, $rows, 'only the member who is late');
        [$memberNumber, $names, $lastRegistration, $hours] = $rows[0];
        $this->assertSame((string) $late->getMemberNumber(), $memberNumber);
        $names = explode(' & ', $names);
        sort($names);
        $this->assertSame(['Camille MARTIN', 'Dominique DURAND'], $names);
        $this->assertSame($registeredOn->format('d/m/Y'), $lastRegistration);
        $this->assertSame('-3', $hours);
    }

    private function aTimeLog($membership, int $minutes): TimeLog
    {
        $log = new TimeLog();
        $log->setMembership($membership);
        $log->setType(TimeLog::TYPE_CUSTOM);
        $log->setTime($minutes);

        return $log;
    }
}
