<?php

namespace App\Tests\Functional\Controller;

use App\Entity\AccessToken;
use App\Entity\Client;
use App\Entity\Job;
use App\Entity\Shift;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * GET /api/v1/shifts and /api/v1/shifts/{id}: the read access to the shifts
 * for the tools of the cooperative, called with an OAuth bearer token.
 *
 * The shifts are placed in a distant year, so that those of the fixtures
 * never fall in the periods asked for.
 *
 * @internal
 */
class ApiShiftControllerTest extends FunctionalTestCase
{
    private const DAY = '2031-03-10';

    public function testAShiftManagerListsTheShiftsOfAPeriod(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $free = $this->aShift('09:00');
        $booked = $this->aShift('14:00', 120, null, 'ROLE_USER', 4242);

        $body = $this->get($client, $token, '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY]);

        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->assertSame(2, $body['total']);
        $this->assertSame(1, $body['page']);
        $this->assertSame(100, $body['limit']);
        $this->assertSame([$free->getId(), $booked->getId()], array_column($body['items'], 'id'), 'Sorted by start.');

        $this->assertNull($body['items'][0]['shifter'], 'A free shift has nobody on it.');
        $this->assertSame($free->getStart()->format(\DateTime::ATOM), $body['items'][0]['start']);
        $this->assertSame($free->getJob()->getName(), $body['items'][0]['job']['name']);
        $this->assertFalse($body['items'][0]['wasCarriedOut']);

        $shifter = $body['items'][1]['shifter'];
        $this->assertSame($booked->getShifter()->getId(), $shifter['id']);
        $this->assertSame(4242, $shifter['memberNumber']);
        $this->assertSame('Camille', $shifter['firstname']);
        $this->assertSame('DURAND', $shifter['lastname'], 'As stored: the application keeps last names in capitals.');
        $this->assertNotNull($body['items'][1]['bookedAt']);
        $this->assertArrayNotHasKey('email', $shifter, 'No contact details.');
    }

    public function testTheStatusKeepsTheFreeOrTheBookedShifts(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $free = $this->aShift('09:00');
        $booked = $this->aShift('14:00', 120, null, 'ROLE_USER');
        $period = ['from' => self::DAY, 'to' => self::DAY];

        $onlyFree = $this->get($client, $token, '/api/v1/shifts', $period + ['status' => 'free']);
        $onlyBooked = $this->get($client, $token, '/api/v1/shifts', $period + ['status' => 'booked']);

        $this->assertSame([$free->getId()], array_column($onlyFree['items'], 'id'));
        $this->assertSame([$booked->getId()], array_column($onlyBooked['items'], 'id'));
    }

    public function testOnlyTheShiftsOverlappingThePeriodAreListed(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $this->aShift('06:00', 180); // ends exactly when the period starts
        $overlapping = $this->aShift('08:00', 120); // starts before the period, ends inside
        $inside = $this->aShift('10:00', 60);
        $this->aShift('11:00', 60); // starts exactly when the period ends

        $body = $this->get($client, $token, '/api/v1/shifts', [
            'from' => self::DAY . 'T09:00:00',
            'to' => self::DAY . 'T11:00:00',
        ]);

        $this->assertSame([$overlapping->getId(), $inside->getId()], array_column($body['items'], 'id'));
    }

    public function testADateAloneAsUpperBoundIncludesThatWholeDay(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $evening = $this->aShift('20:00', 120);

        $body = $this->get($client, $token, '/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY]);

        $this->assertSame([$evening->getId()], array_column($body['items'], 'id'));
    }

    public function testTheJobAndTheBeneficiaryNarrowTheSelection(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $one = $this->aShift('09:00', 120, null, 'ROLE_USER');
        $other = $this->aShift('09:00', 120, null, 'ROLE_USER');
        $period = ['from' => self::DAY, 'to' => self::DAY];

        $byJob = $this->get($client, $token, '/api/v1/shifts', $period + ['job' => (string) $one->getJob()->getId()]);
        $byBeneficiary = $this->get($client, $token, '/api/v1/shifts', $period + ['beneficiary' => (string) $other->getShifter()->getId()]);

        $this->assertSame([$one->getId()], array_column($byJob['items'], 'id'));
        $this->assertSame([$other->getId()], array_column($byBeneficiary['items'], 'id'));
    }

    public function testThePagesSliceTheSelectionAndTheTotalCountsItAll(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $first = $this->aShift('08:00', 60);
        $second = $this->aShift('09:00', 60);
        $third = $this->aShift('10:00', 60);
        $period = ['from' => self::DAY, 'to' => self::DAY, 'limit' => '2'];

        $page1 = $this->get($client, $token, '/api/v1/shifts', $period);
        $page2 = $this->get($client, $token, '/api/v1/shifts', $period + ['page' => '2']);

        $this->assertSame([$first->getId(), $second->getId()], array_column($page1['items'], 'id'));
        $this->assertSame([$third->getId()], array_column($page2['items'], 'id'));
        $this->assertSame(3, $page1['total']);
        $this->assertSame(3, $page2['total']);
        $this->assertSame(2, $page2['page']);
    }

    /**
     * @dataProvider invalidQueries
     *
     * @param array<string, string> $query
     */
    public function testAnInvalidQueryIsRefusedWithItsReason(array $query, string $code): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));

        $body = $this->get($client, $token, '/api/v1/shifts', $query);

        $this->assertSame(400, $client->getResponse()->getStatusCode());
        $this->assertSame($code, $body['error']['code']);
        $this->assertNotEmpty($body['error']['message']);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public function invalidQueries(): array
    {
        $period = ['from' => self::DAY, 'to' => self::DAY];

        return [
            'no period' => [[], 'invalid_period'],
            'no end' => [['from' => self::DAY], 'invalid_period'],
            'not a date' => [['from' => 'tomorrow', 'to' => self::DAY], 'invalid_period'],
            'impossible date' => [['from' => '2031-02-30', 'to' => self::DAY], 'invalid_period'],
            'end before start' => [['from' => '2031-03-11', 'to' => '2031-03-10'], 'invalid_period'],
            'empty period' => [['from' => self::DAY . 'T09:00:00', 'to' => self::DAY . 'T09:00:00'], 'invalid_period'],
            'period too long' => [['from' => '2031-03-01', 'to' => '2031-05-01'], 'range_too_large'],
            'unknown status' => [$period + ['status' => 'all-of-them'], 'invalid_parameter'],
            'job not a number' => [$period + ['job' => 'abc'], 'invalid_parameter'],
            'empty job' => [$period + ['job' => ''], 'invalid_parameter'],
            'empty beneficiary' => [$period + ['beneficiary' => ''], 'invalid_parameter'],
            'empty page' => [$period + ['page' => ''], 'invalid_parameter'],
            'empty limit' => [$period + ['limit' => ''], 'invalid_parameter'],
            'page zero' => [$period + ['page' => '0'], 'invalid_parameter'],
            'limit zero' => [$period + ['limit' => '0'], 'invalid_parameter'],
            'limit too high' => [$period + ['limit' => '501'], 'invalid_parameter'],
            'page whose offset overflows' => [$period + ['page' => '100000000000000000'], 'invalid_parameter'],
        ];
    }

    public function testAShiftIsReadByItsId(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));
        $shift = $this->aShift('09:00', 120, null, 'ROLE_USER', 4242);

        $body = $this->get($client, $token, '/api/v1/shifts/' . $shift->getId());

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame($shift->getId(), $body['id']);
        $this->assertSame(4242, $body['shifter']['memberNumber']);
        $this->assertIsBool($body['fixed']);
        $this->assertIsBool($body['locked']);
        $this->assertIsBool($body['wasCarriedOut']);
    }

    public function testAnUnknownShiftIsNotFound(): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));

        $body = $this->get($client, $token, '/api/v1/shifts/999999999');

        $this->assertSame(404, $client->getResponse()->getStatusCode());
        $this->assertSame('shift_not_found', $body['error']['code']);
    }

    /**
     * What matches no route never reaches the controller: the answer is the
     * JSON error of the API all the same, with the code not_found and not
     * shift_not_found, kept for a well-formed id that is no shift.
     *
     * @dataProvider pathsWithoutRouteProvider
     */
    public function testWhatMatchesNoRouteIsNotFoundAsJson(string $path): void
    {
        $client = static::createClient();
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));

        $body = $this->get($client, $token, $path);

        $this->assertSame(404, $client->getResponse()->getStatusCode());
        $this->assertSame('application/json', $client->getResponse()->headers->get('Content-Type'));
        $this->assertSame('not_found', $body['error']['code']);
        $this->assertIsString($body['error']['message']);
    }

    /**
     * @return array<string, array{string}>
     */
    public function pathsWithoutRouteProvider(): array
    {
        return [
            // not a TypeError, hence a 500
            'an id too big for an integer' => ['/api/v1/shifts/99999999999999999999999'],
            'an id of eleven digits' => ['/api/v1/shifts/12345678901'],
            'an id that is not a number' => ['/api/v1/shifts/abc'],
            'a negative id' => ['/api/v1/shifts/-1'],
            'an unknown resource' => ['/api/v1/nothing-here'],
        ];
    }

    public function testAMethodTheRouteDoesNotAcceptIsRefusedAsJson(): void
    {
        $client = static::createClient();
        $shift = $this->aShift('09:00');
        $token = $this->aTokenFor($this->aUser('ROLE_SHIFT_MANAGER'));

        $client->request('DELETE', '/api/v1/shifts/' . $shift->getId(), [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertSame(405, $client->getResponse()->getStatusCode());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('method_not_allowed', $body['error']['code']);
        $this->assertStringContainsString('GET', (string) $client->getResponse()->headers->get('Allow'));
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, string> $query
     */
    public function testAUserWhoDoesNotManageTheShiftsIsRefused(string $path, array $query): void
    {
        $client = static::createClient();
        $shift = $this->aShift('09:00');
        $token = $this->aTokenFor($this->aUser('ROLE_USER'));

        $body = $this->get($client, $token, str_replace('{id}', (string) $shift->getId(), $path), $query);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertSame('forbidden', $body['error']['code']);
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, string> $query
     */
    public function testWithoutATokenTheApiIsClosed(string $path, array $query): void
    {
        $client = static::createClient();
        $shift = $this->aShift('09:00');

        $client->request('GET', str_replace('{id}', (string) $shift->getId(), $path), $query);

        $this->assertSame(401, $client->getResponse()->getStatusCode());
        // answered by the OAuth firewall, in the format of OAuth2 and not in the one of the API
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertIsString($body['error']);
        $this->assertArrayHasKey('error_description', $body);
    }

    /**
     * A shift manager logged in a browser does not read the API with the
     * session cookie.
     *
     * @dataProvider routes
     *
     * @param array<string, string> $query
     */
    public function testTheSessionCookieDoesNotOpenTheApi(string $path, array $query): void
    {
        static::createClient();
        $shift = $this->aShift('09:00');
        $client = static::createAuthenticatedClient($this->aUser('ROLE_SHIFT_MANAGER'));

        $client->request('GET', str_replace('{id}', (string) $shift->getId(), $path), $query);

        $this->assertSame(401, $client->getResponse()->getStatusCode());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public function routes(): array
    {
        return [
            'list' => ['/api/v1/shifts', ['from' => self::DAY, 'to' => self::DAY]],
            'one shift' => ['/api/v1/shifts/{id}', []],
        ];
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<string, mixed> the decoded JSON body
     */
    private function get(KernelBrowser $client, string $token, string $path, array $query = []): array
    {
        // As in production, where the entities come from the database and not from the test
        static::entityManager()->clear();

        $client->request('GET', $path, $query, [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $decoded = json_decode($client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * A shift of the test day, booked by a new member when $role is given.
     *
     * @param null|string $role a role, to book the shift for a member
     */
    private function aShift(string $time, int $minutes = 120, ?Job $job = null, ?string $role = null, ?int $memberNumber = null): Shift
    {
        $builder = ShiftBuilder::aShift()->startingAt(new \DateTime(self::DAY . ' ' . $time))->lasting($minutes);
        if (null !== $job) {
            $builder->forJob($job);
        }
        if (null !== $role) {
            $membership = MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named('Camille', 'Durand')->withUser(UserBuilder::aUser()->withRoles($role)))
            ;
            if (null !== $memberNumber) {
                $membership->withMemberNumber($memberNumber);
            }
            $builder->bookedBy(static::persist($membership->build())->getMainBeneficiary());
        }
        $shift = $builder->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    private function aUser(string $role): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles($role)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }

    private function aTokenFor(User $user, string $scope = 'api_shifts_read'): string
    {
        $client = new Client();
        $client->setRedirectUris(['https://tool.example.test/callback']);
        $client->setAllowedGrantTypes(['authorization_code']);
        static::persist($client);

        $token = new AccessToken();
        $token->setClient($client);
        $token->setUser($user);
        $token->setToken(bin2hex(random_bytes(16)));
        $token->setExpiresAt(time() + 3600);
        $token->setScope($scope);
        static::persist($token);

        return $token->getToken();
    }
}
