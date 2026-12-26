<?php

namespace App\Tests\Unit\EventListener;

use App\Entity\Beneficiary;
use App\EventListener\SetFirstPasswordListener;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LifecycleEventArgs;
use FOS\UserBundle\Event\UserEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Routing\Router;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Accounts created through the identity provider have no password of their
 * own: until they choose one, every page sends them to the change-password
 * form.
 *
 * @internal
 */
class SetFirstPasswordListenerTest extends TestCase
{
    private const PASSWORD_URL = '/user/change_password';

    public function testAMemberWhoMustSetAPasswordIsSentToTheChangePasswordForm(): void
    {
        $this->aLoggedInUserHoldingTheRole(true);
        $event = $this->requestOn('homepage');

        $this->listener()->forcePasswordChange($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame(self::PASSWORD_URL, $event->getResponse()->getTargetUrl());
    }

    /**
     * @dataProvider requestsLeftAlone
     */
    public function testOtherRequestsAreLeftAlone(?string $route, bool $holdsTheRole, bool $loggedIn): void
    {
        if ($loggedIn) {
            $this->aLoggedInUserHoldingTheRole($holdsTheRole);
        }
        $event = $this->requestOn($route);

        $this->listener()->forcePasswordChange($event);

        $this->assertNull($event->getResponse());
    }

    /**
     * @return array<string, array{null|string, bool, bool}>
     */
    public function requestsLeftAlone(): array
    {
        return [
            'the change password form itself' => ['user_change_password', true, true],
            'a request without route (assets, profiler)' => [null, true, true],
            'a member who has a password' => ['homepage', false, true],
            'nobody logged in' => ['homepage', false, false],
        ];
    }

    public function testAnAccountCreatedByTheIdentityProviderMustSetAPassword(): void
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->build();
        $beneficiary->setOpenId('sub-1');

        $this->listener()->prePersist($this->persisting($beneficiary));

        $this->assertTrue($beneficiary->getUser()->hasRole(SetFirstPasswordListener::ROLE_PASSWORD_TO_SET));
    }

    public function testAnAccountCreatedByTheStaffKeepsItsOwnPasswordFlow(): void
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->build();

        $this->listener()->prePersist($this->persisting($beneficiary));

        $this->assertFalse($beneficiary->getUser()->hasRole(SetFirstPasswordListener::ROLE_PASSWORD_TO_SET));
    }

    public function testAnExistingAccountIsNotForcedToChangeItsPassword(): void
    {
        $beneficiary = BeneficiaryBuilder::aBeneficiary()->build();
        $beneficiary->setOpenId('sub-1');
        $idOfTheUser = new \ReflectionProperty(get_class($beneficiary->getUser()), 'id');
        $idOfTheUser->setAccessible(true);
        $idOfTheUser->setValue($beneficiary->getUser(), 12);

        $this->listener()->prePersist($this->persisting($beneficiary));

        $this->assertFalse($beneficiary->getUser()->hasRole(SetFirstPasswordListener::ROLE_PASSWORD_TO_SET));
    }

    public function testChoosingAPasswordLiftsTheObligationAndSavesIt(): void
    {
        $user = UserBuilder::aUser()->withRoles(SetFirstPasswordListener::ROLE_PASSWORD_TO_SET, 'ROLE_ADMIN')->build();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($user);
        $em->expects($this->once())->method('flush');

        (new SetFirstPasswordListener($em, new TokenStorage(), $this->createMock(Router::class)))->onPasswordChanged(new UserEvent($user, new Request()));

        $this->assertFalse($user->hasRole(SetFirstPasswordListener::ROLE_PASSWORD_TO_SET));
        $this->assertTrue($user->hasRole('ROLE_ADMIN'));
    }

    private function listener(): SetFirstPasswordListener
    {
        $router = $this->createMock(Router::class);
        $router->method('generate')->with('user_change_password')->willReturn(self::PASSWORD_URL);

        return new SetFirstPasswordListener($this->createMock(EntityManagerInterface::class), $this->storage, $router);
    }

    /** @var TokenStorage */
    private $storage;

    protected function setUp(): void
    {
        $this->storage = new TokenStorage();
    }

    private function aLoggedInUserHoldingTheRole(bool $holdsTheRole)
    {
        $user = UserBuilder::aUser()->withRoles(...($holdsTheRole ? [SetFirstPasswordListener::ROLE_PASSWORD_TO_SET] : []))->build();
        $this->storage->setToken(new UsernamePasswordToken($user, null, 'main', $user->getRoles()));

        return $user;
    }

    private function requestOn(?string $route): RequestEvent
    {
        $request = new Request();
        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }

        return new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MASTER_REQUEST);
    }

    private function persisting(Beneficiary $beneficiary): LifecycleEventArgs
    {
        $args = $this->createMock(LifecycleEventArgs::class);
        $args->method('getObject')->willReturn($beneficiary);

        return $args;
    }
}
