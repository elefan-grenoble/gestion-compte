<?php

namespace App\Tests\Functional\Controller;

use App\Entity\ProcessUpdate;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\UserBuilder;

/**
 * The home page asks the server, by Ajax, how many news were published since
 * the member's last visit: the answer is a JSON number the page compares to 0
 * and prints in the badge and the tab title.
 *
 * @internal
 */
class ProcessUpdateCountUnreadTest extends FunctionalTestCase
{
    public function testTheCountOfUnreadNewsIsAJsonNumberOfTheNewsAfterTheDate(): void
    {
        $user = static::persist(UserBuilder::aUser()->build());
        foreach (['2040-01-05 10:00', '2040-01-10 10:00', '2040-01-20 10:00'] as $date) {
            $update = new ProcessUpdate();
            $update->setDate(new \DateTime($date));
            $update->setTitle('News ' . $date);
            $update->setDescription('Something changed');
            static::persist($update);
        }
        $client = static::createAuthenticatedClient($user);
        $url = $client->getContainer()->get('router')->generate('process_update_count_unread');

        $client->xmlHttpRequest('POST', $url, ['date' => '2040-01-05T10:00:00+00:00']);

        $this->assertTrue($client->getResponse()->isSuccessful());
        $answer = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals(2, $answer['count']);
        $this->assertIsNumeric($answer['count']);
        $this->assertSame('2040-01-05T10:00:00+00:00', $answer['date']);

        $client->xmlHttpRequest('POST', $url, ['date' => '2041-01-01T00:00:00+00:00']);
        $this->assertEquals(0, json_decode($client->getResponse()->getContent(), true)['count']);
    }
}
