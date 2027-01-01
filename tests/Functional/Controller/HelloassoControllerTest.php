<?php

namespace App\Tests\Functional\Controller;

use App\Entity\HelloassoPayment;
use App\Entity\User;
use App\Helper\SwipeCard;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\Builder\UserBuilder;
use App\Tests\Support\HelloassoApiPayloads;
use App\Tests\Support\Kernel\FakeHelloassoClient;
use App\Tests\Support\Kernel\UsesFakeRemoteServices;
use App\Tests\Support\ShiftScenarios;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The HelloAsso screens of the finance managers and the webhook, with the
 * HelloAsso API replaced by a fake (nothing leaves the machine).
 *
 * @internal
 *
 * @setting OIDC_ENABLE=false
 */
class HelloassoControllerTest extends FunctionalTestCase
{
    use HelloassoApiPayloads;
    use ShiftScenarios;
    use UsesFakeRemoteServices;

    public function testThePaymentsAreListedFiftyAtATimeNewestFirst(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $oldest = null;
        for ($i = 0; $i < 51; ++$i) {
            $payment = $this->aPayment('p' . $i . '@example.org', new \DateTime('2026-01-01 10:00:00 +' . $i . ' minutes'));
            $payment->setCreatedAt(new \DateTime('2026-01-01 10:00:00 +' . $i . ' minutes'));
            $em->persist($payment);
            $oldest ??= $payment;
        }
        $em->flush();
        static::logIn($client, $this->aFinanceManager());

        $crawler = $client->request('GET', '/helloasso/payments');
        $this->assertSame(50, $crawler->filterXPath('//tbody/tr[starts-with(@id, "helloasso_")]')->count());
        $this->assertSame(0, $crawler->filterXPath(sprintf('//tr[@id="helloasso_%d"]', $oldest->getId()))->count());

        $crawler = $client->request('GET', '/helloasso/payments', ['page' => '2']);
        $this->assertSame(1, $crawler->filterXPath('//tbody/tr[starts-with(@id, "helloasso_")]')->count());
        $this->assertSame(1, $crawler->filterXPath(sprintf('//tr[@id="helloasso_%d"]', $oldest->getId()))->count());
    }

    public function testAnEmptyPaymentListIsStillAPage(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aFinanceManager());

        $crawler = $client->request('GET', '/helloasso/payments');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame(0, $crawler->filterXPath('//tbody/tr')->count());
    }

    public function testAFinanceManagerAddsAPaymentFoundOnHelloassoOnlyOnce(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function (string $id) {
            return static::apiPayment((int) $id, 4200, 'new-payer@example.org');
        });
        static::logIn($client, $this->aFinanceManager());

        $client->request('POST', '/helloasso/manualPaimentAdd/5150');
        $this->assertTrue($client->getResponse()->isRedirect('/helloasso/browser/Membership/adhesion'));
        $this->assertSame(['Ce paiement a bien été enregistré'], static::flashes($client)['success']);
        $saved = static::entityManager()->getRepository(HelloassoPayment::class)->findOneBy(['paymentId' => 5150]);
        $this->assertSame(42.0, (float) $saved->getAmount());

        $client->request('POST', '/helloasso/manualPaimentAdd/5150');
        $this->assertSame(['Ce paiement est déjà enregistré'], static::flashes($client)['error']);
        $this->assertSame(1, static::entityManager()->getRepository(HelloassoPayment::class)->count(['paymentId' => 5150]));
    }

    public function testAManualAddWhenHelloassoDoesNotAnswerSaysSoAndSavesNothing(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function () {
            throw new ConnectException('down', new Request('GET', 'payments/1'));
        });
        static::logIn($client, $this->aFinanceManager());

        $client->request('POST', '/helloasso/manualPaimentAdd/1', ['formType' => 'Membership', 'slug' => 'adhesion']);

        $this->assertTrue($client->getResponse()->isRedirect('/helloasso/browser/Membership/adhesion'));
        $this->assertSame(['Impossible de récupérer les informations depuis helloasso'], static::flashes($client)['error']);
        $this->assertSame(0, static::entityManager()->getRepository(HelloassoPayment::class)->count([]));
    }

    public function testTheBrowserListsTheCampaignsAndExplainsAnUnreachableHelloasso(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aFinanceManager());
        FakeHelloassoClient::on('getForms', function () {
            return [json_decode('{"title":"Adhesion 2026","formType":"Membership","formSlug":"adhesion","state":"Public","url":"https://example.org/adhesion"}')];
        });

        $crawler = $client->request('GET', '/helloasso/browser');
        $this->assertSame('Adhesion 2026', trim($crawler->filterXPath('//h5[@class="card-title"]')->text()));

        FakeHelloassoClient::on('getForms', function () {
            throw new ConnectException('down', new Request('GET', 'organizations/x/forms'));
        });
        $client->request('GET', '/helloasso/browser');
        $this->assertTrue($client->getResponse()->isRedirect('/admin/'));
        $this->assertSame(['Connexion à helloasso impossible'], static::flashes($client)['error']);
    }

    public function testACampaignShowsItsPaymentsPageByPage(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getFormPayments', function () {
            return json_decode('{"data":[{"id":11,"date":"2026-03-01T10:00:00+00:00","amount":3550,"paymentMeans":"Card","state":"Authorized","payer":{"firstName":"Paula","lastName":"Payer","email":"p@example.org","country":"FRA"},"items":[]}],"pagination":{"totalPages":3}}');
        });
        FakeHelloassoClient::on('getFormDetails', function () {
            return json_decode('{"title":"Adhesion 2026","formType":"Membership","formSlug":"adhesion","state":"Public","url":"https://example.org/adhesion"}');
        });
        static::logIn($client, $this->aFinanceManager());

        $crawler = $client->request('GET', '/helloasso/browser/Membership/adhesion', ['page' => '2']);

        $this->assertSame(['getFormPayments', ['Membership', 'adhesion', ['page' => '2']]], FakeHelloassoClient::calls()[0]);
        $this->assertSame('35.5', trim($crawler->filterXPath('//tr[@id="helloassopayment_11"]/td[3]')->text()));
        $this->assertSame('2', trim($crawler->filterXPath('//ul[@class="pagination"]/li[@class="active"]')->text()));
        $this->assertSame(3, $crawler->filterXPath('//ul[@class="pagination"]/li[not(.//i)]')->count());
    }

    public function testAnUnknownCampaignSendsBackToTheBrowser(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getFormPayments', function () {
            throw new ConnectException('404', new Request('GET', 'x'));
        });
        static::logIn($client, $this->aFinanceManager());

        $client->request('GET', '/helloasso/browser/Membership/nothing');

        $this->assertTrue($client->getResponse()->isRedirect('/helloasso/browser'));
        $this->assertSame(['campaign not found'], static::flashes($client)['error']);
    }

    public function testThePayerOfAnOrphanPaymentSeesTheConfirmationPageThroughTheMailedLink(): void
    {
        $client = static::createClient();
        $payment = static::persist($this->aPayment('payer@example.org'));
        static::logIn($client, $this->aMember());

        $client->request('GET', $this->mailedLink('helloasso_resolve_orphan', $payment, 'payer@example.org'));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('payer@example.org', $client->getResponse()->getContent());
    }

    public function testALinkForAnotherEmailIsRefusedWithAMessage(): void
    {
        $client = static::createClient();
        $payment = static::persist($this->aPayment('payer@example.org'));
        static::logIn($client, $this->aMember());

        $client->request('GET', $this->mailedLink('helloasso_resolve_orphan', $payment, 'someone-else@example.org'));

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(['Oups, ce lien ne semble pas fonctionner !'], static::flashes($client)['error']);
    }

    /**
     * @setting REGISTRATION_DURATION=1 year
     */
    public function testConfirmingAnOrphanPaymentRegistersTheLoggedInMember(): void
    {
        $client = static::createClient();
        $payment = static::persist($this->aPayment('payer@example.org', new \DateTime('-2 days')));
        $member = $this->aMember(true);
        static::logIn($client, $member);

        $client->request('GET', $this->mailedLink('helloasso_confirm_resolve_orphan', $payment, 'payer@example.org'));

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(['Merci !'], static::flashes($client)['success']);
        $registration = static::reloaded($payment)->getRegistration();
        $this->assertNotNull($registration);
        $this->assertSame($member->getBeneficiary()->getMembership()->getId(), $registration->getMembership()->getId());
    }

    public function testAValidatedPaymentNotificationIsRecordedFromTheApiDataOnce(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function (string $id) {
            return static::apiPayment((int) $id, 1550, 'payer@example.org');
        });

        $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6001, 'state' => 'Authorized', 'amount' => 999999]]);
        $this->assertSame(201, $client->getResponse()->getStatusCode());
        $this->assertSame('Successfully handled.', $client->getResponse()->getContent());
        $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => '6001', 'state' => 'Authorized']]);

        $this->assertSame(['6001', '6001'], array_column(array_column(FakeHelloassoClient::calls(), 1), 0));
        $rows = static::entityManager()->getRepository(HelloassoPayment::class)->findBy(['paymentId' => 6001]);
        $this->assertCount(1, $rows);
        $this->assertSame(15.5, $rows[0]->getAmount());
    }

    /**
     * @dataProvider notificationsThatAreNotValidatedPayments
     */
    public function testANotificationThatIsNotAValidatedPaymentDoesNotCallHelloasso(array $notification): void
    {
        $client = static::createClient();

        $this->notify($client, $notification);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame([], FakeHelloassoClient::calls());
        $this->assertSame(0, static::entityManager()->getRepository(HelloassoPayment::class)->count([]));
    }

    /**
     * @return array<string, array{array}>
     */
    public function notificationsThatAreNotValidatedPayments(): array
    {
        return [
            'other event type' => [['eventType' => 'Order', 'data' => ['id' => 1, 'state' => 'Authorized']]],
            'payment still pending' => [['eventType' => 'Payment', 'data' => ['id' => 1, 'state' => 'Pending']]],
            'no state' => [['eventType' => 'Payment', 'data' => ['id' => 1]]],
            'state of the wrong type' => [['eventType' => 'Payment', 'data' => ['id' => 1, 'state' => ['Authorized']]]],
        ];
    }

    /**
     * @dataProvider paymentIdsThatAreNotNumbers
     *
     * @param mixed $id
     */
    public function testANotificationWithoutAUsablePaymentIdIsRefusedBeforeAnyApiCall($id): void
    {
        $client = static::createClient();

        $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => $id, 'state' => 'Authorized']]);

        $this->assertSame(422, $client->getResponse()->getStatusCode());
        $this->assertSame('invalid payment id in helloasso notification', $client->getResponse()->getContent());
        $this->assertNotContains('getPayment', array_column(FakeHelloassoClient::calls(), 0));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public function paymentIdsThatAreNotNumbers(): array
    {
        return ['missing' => [null], 'decimal' => [12.5], 'empty text' => [''], 'signed text' => ['-5'], 'list' => [[1]], 'text with letters' => ['12a']];
    }

    public function testANotificationForAnotherFormOfTheOrganizationIsIgnoredWhenTheMembershipFormIsConfigured(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function (string $id) {
            return static::apiPayment((int) $id, 1000, 'donor@example.org', '2026-03-01T10:00:00+00:00', 'donations');
        });

        // The notification itself says nothing about the form: the API data decides.
        static::withEnv(['HELLOASSO_CAMPAIGN_SLUG' => 'adhesion'], function () use ($client) {
            $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6002, 'state' => 'Authorized']]);
        });

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame('Successfully handled, but not a membership payment.', $client->getResponse()->getContent());
        $this->assertSame(0, static::entityManager()->getRepository(HelloassoPayment::class)->count([]));
    }

    public function testANotificationAnnouncingAnotherFormIsIgnoredWithoutAskingHelloasso(): void
    {
        $client = static::createClient();

        static::withEnv(['HELLOASSO_CAMPAIGN_SLUG' => 'adhesion'], function () use ($client) {
            $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6003, 'state' => 'Authorized', 'order' => ['formSlug' => 'donations']]]);
        });

        $this->assertSame('Successfully handled, but not a membership payment.', $client->getResponse()->getContent());
        $this->assertSame([], FakeHelloassoClient::calls());
    }

    public function testANotificationOfTheConfiguredMembershipFormIsRecorded(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function (string $id) {
            return static::apiPayment((int) $id, 3500, 'payer@example.org', '2026-03-01T10:00:00+00:00', 'adhesion');
        });

        static::withEnv(['HELLOASSO_CAMPAIGN_SLUG' => 'adhesion'], function () use ($client) {
            $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6004, 'state' => 'Authorized']]);
        });

        $this->assertSame(201, $client->getResponse()->getStatusCode());
        $this->assertSame(1, static::entityManager()->getRepository(HelloassoPayment::class)->count(['paymentId' => 6004]));
    }

    public function testAnInstanceWithoutHelloassoCredentialsAnswersThatItIsNotConfigured(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('isConfigured', function () {
            return false;
        });

        $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6005, 'state' => 'Authorized']]);

        $this->assertSame(503, $client->getResponse()->getStatusCode());
        $this->assertSame([['isConfigured', []]], FakeHelloassoClient::calls());
    }

    public function testAnApiFailureIsAnsweredWithItsMessageAndNothingIsRecorded(): void
    {
        $client = static::createClient();
        FakeHelloassoClient::on('getPayment', function () {
            throw new ConnectException('HelloAsso is down', new Request('GET', 'payments/6006'));
        });

        $this->notify($client, ['eventType' => 'Payment', 'data' => ['id' => 6006, 'state' => 'Authorized']]);

        $this->assertSame(500, $client->getResponse()->getStatusCode());
        $this->assertSame('HelloAsso is down', $client->getResponse()->getContent());
        $this->assertSame(0, static::entityManager()->getRepository(HelloassoPayment::class)->count([]));
    }

    /**
     * @param array<string, mixed> $notification
     */
    private function notify(KernelBrowser $client, array $notification): void
    {
        $client->request('POST', '/helloassoNotify', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($notification));
    }

    private function aFinanceManager(): User
    {
        return $this->aMember(false, 'ROLE_FINANCE_MANAGER');
    }

    private function aMember(bool $expired = false, string ...$roles): User
    {
        $registered = new \DateTime($expired ? 'today -400 days' : 'today');

        return static::persist(
            MembershipBuilder::aMembership()->registeredOn($registered)->withMainBeneficiary(
                BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles(...$roles))
            )->build()
        )->getMainBeneficiary()->getUser();
    }

    private function aPayment(string $email, ?\DateTime $date = null): HelloassoPayment
    {
        $payment = new HelloassoPayment();
        $payment->setPaymentId(UniqueSequence::next());
        $payment->setCampaignId(777);
        $payment->setDate($date ?? new \DateTime('-1 month'));
        $payment->setAmount(35.0);
        $payment->setEmail($email);
        $payment->setPayerFirstName('Paula');
        $payment->setPayerLastName('Payer');
        $payment->setStatus('Authorized');

        return $payment;
    }

    /**
     * The link as the mail of the listener builds it: the coded email is
     * url-encoded, then encoded again by the router.
     */
    private function mailedLink(string $route, HelloassoPayment $payment, string $email): string
    {
        return static::$container->get('router')->generate($route, [
            'id' => $payment->getId(),
            'code' => urlencode(static::$container->get(SwipeCard::class)->vigenereEncode($email)),
        ]);
    }
}
