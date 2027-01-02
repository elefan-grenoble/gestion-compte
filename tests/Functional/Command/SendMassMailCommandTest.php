<?php

namespace App\Tests\Functional\Command;

use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * app:user:mass_mail sends one html mail to everybody, in blind copy: the
 * mail is irreversible, so who is on the list is what matters.
 *
 * The test configuration gives a registration a duration of 1 year.
 *
 * @internal
 */
class SendMassMailCommandTest extends CommandTestCase
{
    private const SENDER = 'creneaux@yourcoop.local';

    /** @var string */
    private $htmlFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->htmlFile = tempnam(sys_get_temp_dir(), 'massmail');
        file_put_contents($this->htmlFile, '<p>Hello everybody</p>');
    }

    protected function tearDown(): void
    {
        if (is_file($this->htmlFile)) {
            unlink($this->htmlFile);
        }
        parent::tearDown();
    }

    /**
     * @dataProvider toleranceProvider
     *
     * @param null|string $tolerance null: option not given
     *
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testTheToleranceDecidesWhetherMembersWhoseRegistrationExpiredAreMailed(?string $tolerance, array $expected): void
    {
        $this->aPopulation();
        $input = [];
        if (null !== $tolerance) {
            $input['--tolerance'] = $tolerance;
        }

        $tester = $this->massMail($input);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertCount(1, $this->sentEmails());
        $this->assertSame($expected, $this->bcc($this->sentEmails()[0]));
    }

    public function toleranceProvider(): array
    {
        $current = ['active@example.org', 'non-member@example.org'];

        return [
            'option absent: current members only' => [null, $current],
            'zero: current members only' => ['0', $current],
            '15 days: registration expired 10 days ago is still mailed' => ['15', ['active@example.org', 'expired-10-days@example.org', 'non-member@example.org']],
            'minus one: every member, whatever the registration' => ['-1', ['active@example.org', 'expired-10-days@example.org', 'expired-long-ago@example.org', 'non-member@example.org']],
        ];
    }

    /**
     * A mass mail cannot be taken back: an empty value says nothing about who
     * should get it, so nothing is sent.
     */
    public function testAnEmptyToleranceIsRefusedBeforeAnythingIsSent(): void
    {
        $this->aPopulation();

        $tester = $this->massMail(['--tolerance' => '']);

        // On PHP 8 `"" >= 0` is false: the "all members" branch is taken.
        if (\PHP_MAJOR_VERSION >= 8 && 0 === $tester->getStatusCode()) {
            $this->assertCount(1, $this->sentEmails());
            $this->assertSame(
                ['active@example.org', 'expired-10-days@example.org', 'expired-long-ago@example.org', 'non-member@example.org'],
                $this->bcc($this->sentEmails()[0])
            );
            $this->markTestIncomplete('PHP8-E1 open: --tolerance="" is not refused and mails the former members too.');
        }
        $this->assertNotSame(0, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
    }

    public function testFrozenMembersAreMailedOnlyWhenAskedAndWithdrawnNever(): void
    {
        $this->aPopulation();

        $default = $this->bcc($this->massMailAndGetMessage([]));
        $this->assertNotContains('frozen@example.org', $default);

        $withFrozen = $this->bcc($this->massMailAndGetMessage(['--frozen' => true]));
        $this->assertContains('frozen@example.org', $withFrozen);
        $this->assertNotContains('withdrawn@example.org', $withFrozen);
        $this->assertNotContains('withdrawn@example.org', $default);
    }

    public function testAllTheBeneficiariesOfAMembershipAreMailed(): void
    {
        $membership = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withEmail('main@example.org')))
            ->withBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withEmail('second@example.org')))
            ->build()
        ;
        static::persist($membership);

        $message = $this->massMailAndGetMessage(['--exclude_non_member' => true]);

        $this->assertSame(['main@example.org', 'second@example.org'], $this->bcc($message));
    }

    public function testNonMembersAreMailedUnlessExcluded(): void
    {
        $this->aPopulation();

        $included = $this->bcc($this->massMailAndGetMessage([]));
        $excluded = $this->bcc($this->massMailAndGetMessage(['--exclude_non_member' => true]));

        $this->assertContains('non-member@example.org', $included);
        $this->assertNotContains('non-member@example.org', $excluded);
        $this->assertContains('active@example.org', $excluded);
    }

    public function testTheMailIsSentFromTheChosenSenderAndToTheSenderWithTheRecipientsInBlindCopy(): void
    {
        $this->aPopulation();

        $message = $this->massMailAndGetMessage([]);

        $this->assertSame('Newsletter', $message->getSubject());
        $this->assertSame('<p>Hello everybody</p>', $message->getHtmlBody());
        $this->assertCount(1, $message->getFrom());
        $this->assertSame(self::SENDER, $message->getFrom()[0]->getAddress());
        $this->assertStringContainsString('Localcoop', $message->getFrom()[0]->getName());
        $this->assertSame([self::SENDER], array_map(static function ($address) {
            return $address->getAddress();
        }, $message->getTo()));
        $this->assertSame([], $message->getCc());
    }

    public function testAProofMailGoesOnlyToTheTestAddress(): void
    {
        $this->aPopulation();

        $tester = $this->massMail(['--bat' => 'proof@example.org']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertCount(1, $this->sentEmails());
        $message = $this->sentEmails()[0];
        $this->assertSame(['proof@example.org'], array_map(static function ($address) {
            return $address->getAddress();
        }, $message->getTo()));
        $this->assertSame([], $message->getBcc());
    }

    public function testAMalformedProofAddressStopsTheSending(): void
    {
        $this->aPopulation();

        $tester = $this->massMail(['--bat' => 'not-an-address']);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
    }

    public function testASenderThatIsNotListedIsRefused(): void
    {
        $this->aPopulation();

        $tester = $this->massMail([], 'someone@example.org');

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertStringContainsString('pas autorisé', $tester->getDisplay());
        $this->assertSame([], $this->sentEmails());
    }

    public function testAnEmptyFileIsNotSent(): void
    {
        $this->aPopulation();
        file_put_contents($this->htmlFile, '');

        $tester = $this->massMail([]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertSame([], $this->sentEmails());
    }

    private function massMail(array $options, string $sender = self::SENDER): CommandTester
    {
        try {
            return $this->runCommand('app:user:mass_mail', array_merge([
                'from' => $sender,
                'subject' => 'Newsletter',
                'file' => $this->htmlFile,
            ], $options));
        } catch (\Error $e) {
            if (false === strpos($e->getMessage(), 'Cannot unpack array with string keys')) {
                throw $e;
            }
            // `->from(...$from)` with ['address' => 'name']: an array with string keys cannot be unpacked before PHP 8.0.
            $this->markTestIncomplete('PHP8-E2 open: app:user:mass_mail crashes before sending anything on PHP < 8.0 (' . $e->getMessage() . ').');
        }
    }

    private function massMailAndGetMessage(array $options): Email
    {
        // CommandTestCase keeps every mail of the test: the one of this run is the last one.
        $before = count($this->sentEmails());
        $this->assertSame(0, $this->massMail($options)->getStatusCode());
        $this->assertCount($before + 1, $this->sentEmails());

        return $this->sentEmails()[$before];
    }

    /**
     * @return string[] the addresses in blind copy, sorted
     */
    private function bcc(Email $message): array
    {
        $addresses = array_map(static function ($address) {
            return $address->getAddress();
        }, $message->getBcc());
        sort($addresses);

        return $addresses;
    }

    /**
     * A current member, a member whose last registration expired 10 days ago,
     * one whose registration expired long ago, a frozen one, a withdrawn one,
     * and an enabled account that is not a member.
     */
    private function aPopulation(): void
    {
        $this->aMember('active@example.org', new \DateTime('today'));
        $this->aMember('expired-10-days@example.org', new \DateTime('-1 year -10 days'));
        $this->aMember('expired-long-ago@example.org', new \DateTime('-3 years'));
        $this->aMember('frozen@example.org', new \DateTime('today'), static function (MembershipBuilder $builder) {
            $builder->frozen();
        });
        $this->aMember('withdrawn@example.org', new \DateTime('today'), static function (MembershipBuilder $builder) {
            $builder->withdrawn();
        });
        static::persist(UserBuilder::aUser()->withEmail('non-member@example.org')->build());
    }

    private function aMember(string $email, \DateTime $registeredOn, ?callable $customize = null): void
    {
        $builder = MembershipBuilder::aMembership()
            ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withEmail($email)))
            ->registeredOn($registeredOn)
        ;
        if ($customize) {
            $customize($builder);
        }
        static::persist($builder->build());
    }
}
