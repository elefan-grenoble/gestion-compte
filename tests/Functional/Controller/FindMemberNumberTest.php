<?php

namespace App\Tests\Functional\Controller;

use App\Controller\BeneficiaryController;
use App\Entity\Membership;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * "Find my member number" (/beneficiary/find_member_number), the public page
 * a member without an account starts from.
 *
 * @internal
 */
class FindMemberNumberTest extends FunctionalTestCase
{
    use ShiftScenarios;

    private const PATH = '/beneficiary/find_member_number';

    /**
     * @dataProvider searchProvider
     *
     * @param int[] $expected member numbers, in the order of the page
     */
    public function testAVisitorFindsTheirMemberNumber(string $firstname, string $initial, array $expected): void
    {
        $client = static::createClient();
        static::persist(
            $this->aMember(7001, 'Marie-Claude', 'Durand'),
            $this->aMember(7002, 'Marie', 'Blanc'),
            $this->aMember(7003, 'Marie', 'Étienne'),
            $this->aMember(7004, 'Jo', 'Martin'),
            $this->aMember(7005, 'Joëlle', 'Petit'),
            $this->aMember(7006, "D'Arcy", 'Roux'),
            $this->aMember(7007, 'Jo-Anne', 'Simon')
        );

        $this->search($client, $firstname, $initial);

        $this->assertSame($expected, $this->listed($client));
    }

    public function searchProvider(): array
    {
        return [
            'the same first name comes first' => ['Marie', '', [7002, 7003, 7001]],
            'part of a first name' => ['claude', '', [7001]],
            'three letters, no accent' => ['joe', '', [7005]],
            'a two-letter first name' => ['Jo', '', [7004]],
            'two letters and a hyphen' => ['Jo-', '', []],
            'three letters and a hyphen' => ['jo-a', '', [7007]],
            'an apostrophe' => ["d'arcy", '', [7006]],
            'with the initial of the last name' => ['Marie', 'b', [7002]],
            'an initial with an accent' => ['Marie', 'E', [7003]],
            'an initial nobody has' => ['Marie', 'z', []],
        ];
    }

    /**
     * @dataProvider incompleteFirstNameProvider
     */
    public function testAFirstNameNeedsTwoLetters(string $firstname): void
    {
        $client = static::createClient();
        static::persist($this->aMember(7001, 'Marie', 'Durand'));

        $this->search($client, $firstname);

        $this->assertSame([], $this->listed($client));
        $this->assertStringContainsString('Indique au moins 2 lettres du prénom', $client->getResponse()->getContent());
        $this->assertStringContainsString('name="form[firstname]"', $client->getResponse()->getContent(), 'The form is shown again.');
    }

    public function incompleteFirstNameProvider(): array
    {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'one letter' => ['a'],
            'punctuation' => ['%%%'],
            'one letter and punctuation' => ['_a_'],
        ];
    }

    public function testPunctuationIsSearchedAsTyped(): void
    {
        $client = static::createClient();
        static::persist(
            $this->aMember(7001, 'Marie', 'Durand'),
            $this->aMember(7002, 'Ma%ie', 'Durand'),
            $this->aMember(7003, 'Ma\ie', 'Durand')
        );

        foreach (['Ma%ie' => [7002], 'ma_ie' => [], 'Ma\ie' => [7003]] as $firstname => $expected) {
            $this->search($client, $firstname);
            $this->assertSame($expected, $this->listed($client), $firstname);
        }

        $this->search($client, 'Marie', '%');
        $this->assertSame([], $this->listed($client));
        $this->assertStringContainsString('Indique une seule lettre', $client->getResponse()->getContent());
    }

    public function testALongListIsCutAndTheVisitorIsToldHowToNarrowIt(): void
    {
        $max = BeneficiaryController::MAX_FOUND_MEMBERS;
        $client = static::createClient();
        for ($i = 0; $i < $max; ++$i) {
            static::persist($this->aMember(7100 + $i, 'Camille', 'Durand'));
        }

        $this->search($client, 'Camille');
        $this->assertCount($max, $this->listed($client));
        $this->assertStringNotContainsString('initiale du nom', $client->getResponse()->getContent(), 'Nobody was left out.');

        static::persist($this->aMember(7900, 'Camille', 'Zola'));

        $this->search($client, 'Camille');
        $this->assertCount($max, $this->listed($client));
        $this->assertNotContains(7900, $this->listed($client));
        $this->assertStringContainsString('initiale du nom', $client->getResponse()->getContent());

        $this->search($client, 'Camille', 'Z');
        $this->assertSame([7900], $this->listed($client));
    }

    public function testAClosedMembershipIsNotListed(): void
    {
        $client = static::createClient();
        $closed = $this->aMember(7001, 'Marie', 'Durand');
        $closed->setWithdrawn(true);
        static::persist($closed, $this->aMember(7002, 'Marie', 'Durand'));

        $this->search($client, 'Marie');

        $this->assertSame([7002], $this->listed($client));
    }

    private function aMember(int $number, string $firstname, string $lastname): Membership
    {
        return MembershipBuilder::aMembership()
            ->withMemberNumber($number)
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->named($firstname, $lastname))
            ->build()
        ;
    }

    private function search(KernelBrowser $client, string $firstname, string $initial = ''): void
    {
        $fields = ['firstname' => $firstname, 'find' => '', '_token' => static::csrfToken($client, 'form')];
        if ('' !== $initial) {
            $fields['lastname_initial'] = $initial;
        }
        $client->request('POST', self::PATH, ['form' => $fields]);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    /**
     * @return int[]
     */
    private function listed(KernelBrowser $client): array
    {
        preg_match_all('/#(7\d{3}) /', $client->getResponse()->getContent(), $matches);

        return array_map('intval', $matches[1]);
    }
}
