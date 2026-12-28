<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use App\Tests\Support\Builder\UserBuilder;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class UserTest extends TestCase
{
    // ── Serialization (the user kept in the session) ─────────────────

    /**
     * On every page, Symfony compares the user of the session with the one of
     * the database: a field lost on the way would log everybody out.
     */
    public function testTheSessionKeepsTheFieldsOfTheUserBundle(): void
    {
        $user = $this->aSavedUser();

        $copy = unserialize(serialize($user));

        $this->assertInstanceOf(User::class, $copy);
        $this->assertSame($this->fieldsOf($user), $this->fieldsOf($copy));
    }

    /**
     * serialize() still comes from the bundle. The two formats hold the same
     * fields in the same order, so either method reads what the other wrote.
     */
    public function testBothSerializationsOfAUserHoldTheSameFields(): void
    {
        $user = $this->aSavedUser();

        $this->assertSame(unserialize($user->serialize()), $user->__serialize());
    }

    /**
     * The sessions opened before the two methods existed are written "C:…".
     */
    public function testAUserSerializedByThePreviousVersionIsStillRead(): void
    {
        $user = $this->aSavedUser();
        $data = $user->serialize();

        $copy = unserialize(sprintf('C:%d:"%s":%d:{%s}', strlen(User::class), User::class, strlen($data), $data));

        $this->assertInstanceOf(User::class, $copy);
        $this->assertSame($this->fieldsOf($user), $this->fieldsOf($copy));
    }

    private function aSavedUser(): User
    {
        $user = UserBuilder::aUser()->withUsername('Marie.Dupont')->withEmail('Marie@example.org')->build();
        $user->setUsernameCanonical('marie.dupont');
        $user->setEmailCanonical('marie@example.org');
        $user->setPassword('the hash');
        $user->setSalt('the salt');

        $id = new \ReflectionProperty(User::class, 'id');
        $id->setAccessible(true);
        $id->setValue($user, 42);

        return $user;
    }

    /**
     * All different and none empty: a field swapped with another one shows.
     */
    private function fieldsOf(User $user): array
    {
        return [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'usernameCanonical' => $user->getUsernameCanonical(),
            'email' => $user->getEmail(),
            'emailCanonical' => $user->getEmailCanonical(),
            'password' => $user->getPassword(),
            'salt' => $user->getSalt(),
            'enabled' => $user->isEnabled(),
        ];
    }
}
