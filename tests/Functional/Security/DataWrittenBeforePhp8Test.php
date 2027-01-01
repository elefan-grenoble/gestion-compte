<?php

namespace App\Tests\Functional\Security;

use App\Entity\AnonymousBeneficiary;
use App\Entity\SwipeCard;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\MembershipBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * What the members already have on the day the instance moves to PHP 8, or from
 * the 1.47 to the 2.0: their password, their open session, their badge, the
 * links of their mails. The hash and the codes were written by PHP 7.4.33; the
 * sessions are rebuilt in the format it wrote.
 *
 * @internal
 */
class DataWrittenBeforePhp8Test extends FunctionalTestCase
{
    /** Hash of PASSWORD, at the cost used in production. */
    private const PASSWORD_HASH = '$2y$13$ajolu95xoPy3hbPghcj3ku4lXPFO7mpGaZG1iI5XW50OH9aYwTM/u';
    private const PASSWORD = 'Mot de passe de 2024 é!';

    /** Badge 421234567890, as printed in the QR code of the badge. */
    private const BADGE = '421234567890';
    private const BADGE_IN_THE_QR_CODE = 'h6maopiHmpmpna2E';

    /** marie.dupont@example.org, as written in the link of the invitation mail. */
    private const INVITED = 'marie.dupont@example.org';
    private const INVITATION = 'wNjb2cqBydji1OLIr6rmxN/p3Nl85N/J';

    /**
     * @setting OIDC_ENABLE=false
     */
    public function testAMemberLogsInWithThePasswordTheyAlreadyHad(): void
    {
        static::createClient();
        $user = $this->aMember();
        static::entityManager()->getConnection()->update('fos_user', ['password' => self::PASSWORD_HASH], ['id' => $user->getId()]);
        static::entityManager()->clear();

        $client = $this->loginAs($user->getUsername(), 'mauvais mot de passe');
        $this->assertNull($this->loggedInUser($client), 'Another password is refused.');

        $client = $this->loginAs($user->getUsername(), self::PASSWORD);
        $this->assertSame($user->getId(), $this->loggedInUser($client));
    }

    /**
     * PHP 7.4 wrote the user of the session with Serializable ("C:"), whatever
     * PHP 8 writes: deploying must not log everybody out, nor break the pages.
     */
    public function testASessionOpenedBeforePhp8StaysOpen(): void
    {
        $client = static::createClient();
        $user = $this->aMember();

        $this->openSessionWith($client, $this->tokenWrittenByPhp74('App\Entity\User', $user));
        $client->request('GET', '/booking/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame($user->getId(), $this->loggedInUser($client));
    }

    /**
     * In the 1.47 the user was AppBundle\Entity\User, a class that is gone:
     * these sessions cannot stay open, their owners are asked to log in.
     *
     * @setting OIDC_ENABLE=false
     */
    public function testASessionOpenedInTheVersion147AsksToLogInAgain(): void
    {
        $client = static::createClient();
        $user = $this->aMember();

        $this->openSessionWith($client, $this->tokenWrittenByPhp74('AppBundle\Entity\User', $user));
        $client->request('GET', '/booking/');
        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/login'));

        $client->request('GET', '/login');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('name="_password"', $client->getResponse()->getContent());
    }

    /**
     * A "remember me" cookie is made of the user (class and name), a date and a
     * signature: written before PHP 8, it still logs its owner in.
     */
    public function testARememberMeCookieWrittenBeforePhp8StillLogsItsOwnerIn(): void
    {
        $client = static::createClient();
        $user = $this->aMember();

        $client->getCookieJar()->set($this->rememberMeCookie('App\Entity\User', $user));
        $client->request('GET', '/');

        $this->assertSame($user->getId(), $this->loggedInUser($client));
    }

    /**
     * That of the 1.47, just as well signed, names the class that is gone.
     */
    public function testARememberMeCookieOfTheVersion147IsForgotten(): void
    {
        $client = static::createClient();
        $user = $this->aMember();

        $client->getCookieJar()->set($this->rememberMeCookie('AppBundle\Entity\User', $user));
        $client->request('GET', '/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertNull($this->loggedInUser($client));
        $this->assertNull($client->getCookieJar()->get('REMEMBERME'), 'The browser drops the cookie.');
    }

    public function testABadgeAlreadyPrintedStillLogsItsOwnerIn(): void
    {
        $client = static::createClient();
        $user = $this->aMember();
        $card = new SwipeCard();
        $card->setBeneficiary($user->getBeneficiary());
        $card->setCode(self::BADGE);
        $card->setNumber(1);
        $card->setEnable(true);
        static::persist($card);

        $client->request('GET', '/sw/in/' . self::BADGE_IN_THE_QR_CODE);

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame($user->getId(), $this->loggedInUser($client));
    }

    /**
     * @setting OIDC_ENABLE=false
     */
    public function testAnInvitationAlreadySentStillOpensTheRegistrationForm(): void
    {
        $client = static::createClient();
        $invited = new AnonymousBeneficiary();
        $invited->setEmail(self::INVITED);
        $invited->setAmount('15');
        $invited->setRegistrar($this->aMember());
        static::persist($invited);

        $crawler = $client->request('GET', '/member/new?code=' . urlencode(self::INVITATION));

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame([self::INVITED], $crawler->filterXPath('//input[@type="email"]')->extract(['value']));
    }

    private function aMember(): User
    {
        return static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary()->getUser();
    }

    private function loggedInUser(KernelBrowser $client): ?int
    {
        $token = $client->getContainer()->get('session')->get('_security_main');
        if (null === $token) {
            return null;
        }
        $user = unserialize($token)->getUser();

        return $user instanceof User ? $user->getId() : null;
    }

    private function openSessionWith(KernelBrowser $client, string $token): void
    {
        $session = $client->getContainer()->get('session');
        $session->set('_security_main', $token);
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * The cookie as Symfony 4.4 writes and signs it, valid for a day.
     */
    private function rememberMeCookie(string $class, User $user): Cookie
    {
        $expires = time() + 86400;
        $signature = hash_hmac(
            'sha256',
            implode(':', [$class, $user->getUsername(), $expires, $user->getPassword()]),
            static::$container->getParameter('kernel.secret')
        );
        $value = base64_encode(implode(':', [$class, base64_encode($user->getUsername()), $expires, $signature]));

        return new Cookie('REMEMBERME', $value, null, '/', 'localhost');
    }

    /**
     * The security token as PHP 7.4 serialized it, for this user.
     */
    private function tokenWrittenByPhp74(string $class, User $user): string
    {
        $data = serialize([
            $user->getPassword(),
            $user->getSalt(),
            $user->getUsernameCanonical(),
            $user->getUsername(),
            $user->isEnabled(),
            $user->getId(),
            $user->getEmail(),
            $user->getEmailCanonical(),
        ]);
        $serializedUser = sprintf('C:%d:"%s":%d:{%s}', strlen($class), $class, strlen($data), $data);

        $token = serialize(new UsernamePasswordToken('the user', null, 'main', ['ROLE_USER']));
        $this->assertStringContainsString('s:8:"the user";', $token);

        return str_replace('s:8:"the user";', $serializedUser, $token);
    }
}
