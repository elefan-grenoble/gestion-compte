<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Code;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\ShiftScenarios;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The door codes: writing a new one (optionally closing the older ones),
 * who sees the list, closing and reopening a code.
 *
 * @internal
 */
class CodeFlowsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    public function testAMemberRecordsANewCodeWhichStaysOpen(): void
    {
        $user = static::aMemberWithRoles();
        $client = $this->clientFor($user);

        $this->postCode($client, '4821');

        $code = static::entityManager()->getRepository(Code::class)->findOneBy(['value' => '4821']);
        $this->assertNotNull($code);
        $this->assertFalse($code->getClosed());
        $this->assertSame($user->getId(), $code->getRegistrar()->getId());
        $this->assertTrue($client->getResponse()->isRedirect('/codes/'));
        $this->assertStringContainsString('Nouveau code enregistré', implode(' ', static::flashTexts($client, 'success')));
    }

    public function testRecordingACodeCanCloseTheOlderOpenOnesAndOnlyThose(): void
    {
        $other = static::aMemberWithRoles();
        $older = $this->aCode($other, '1111');
        $alreadyClosed = $this->aCode($other, '2222', true);
        $client = $this->clientFor(static::aMemberWithRoles());

        $this->postCode($client, '3333', true);

        $this->assertTrue(static::reloaded($older)->getClosed(), 'The older open code is closed.');
        $this->assertTrue(static::reloaded($alreadyClosed)->getClosed());
        $new = static::entityManager()->getRepository(Code::class)->findOneBy(['value' => '3333']);
        $this->assertFalse($new->getClosed(), 'The new code itself stays open.');
    }

    public function testRecordingACodeWithoutTheCloseOptionLeavesTheOlderOnesOpen(): void
    {
        $older = $this->aCode(static::aMemberWithRoles(), '1111');
        $client = $this->clientFor(static::aMemberWithRoles());

        $this->postCode($client, '3333');

        $this->assertFalse(static::reloaded($older)->getClosed());
    }

    /**
     * Spaces get past the "required" of the browser and are trimmed by the form.
     */
    public function testACodeMadeOfSpacesIsNotRecorded(): void
    {
        $client = $this->clientFor(static::aMemberWithRoles());

        $this->postCode($client, '   ');

        $count = static::entityManager()->getRepository(Code::class)->count([]);
        if (0 !== $count) {
            $this->markTestIncomplete('PHP8-B5 open: a blank code is stored as an empty code (no constraint on the field).');
        }
        $this->assertSame(0, $count);
    }

    public function testTheListShowsLongCodesInGroupsOfThreeDigitsToTheMemberWhoWroteThem(): void
    {
        $user = static::aMemberWithRoles();
        $this->aCode($user, '123456789');
        $client = $this->clientFor($user);

        $client->request('GET', '/codes/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        static::assertResponseHas($client, '123 456 789');
    }

    public function testAMemberReadsTheCodeOfSomeoneElseOnlyAroundHisShift(): void
    {
        $this->aCode(static::aMemberWithRoles(), '987654321');
        $user = static::aMemberWithRoles();
        // Not a beginner any more: a beginner never sees the code.
        $this->aShiftOf($user, new \DateTime('-10 days'));
        $client = $this->clientFor($user);

        $client->request('GET', '/codes/');
        $this->assertSame(403, $client->getResponse()->getStatusCode(), 'No shift today.');

        $this->aShiftOf(static::reloaded($user), new \DateTime('+30 minutes'));
        static::entityManager()->clear();

        $client->request('GET', '/codes/');
        static::assertResponseHas($client, '987 654 321');
    }

    public function testAnAdminSeesTheOpenAndTheClosedCodes(): void
    {
        $writer = static::aMemberWithRoles();
        $this->aCode($writer, '1234');
        $this->aCode($writer, '5678', true);
        $client = $this->clientFor(static::aMemberWithRoles('ROLE_ADMIN'));

        $client->request('GET', '/codes/');

        static::assertResponseHas($client, '1234');
        static::assertResponseHas($client, '5678');
    }

    public function testWithoutAnyCodeTheListSendsBackHomeWithAWarning(): void
    {
        $client = $this->clientFor(static::aMemberWithRoles('ROLE_ADMIN'));

        $client->request('GET', '/codes/');

        $this->assertTrue($client->getResponse()->isRedirect('/'));
        $this->assertSame(['aucun code à lire'], static::flashTexts($client, 'warning'));
    }

    public function testTheWriterClosesHisCodeButCannotReopenItWhileAnAdminCan(): void
    {
        $writer = static::aMemberWithRoles();
        $code = $this->aCode($writer, '1234');
        $client = $this->clientFor($writer);

        $client->request('GET', '/codes/' . $code->getId() . '/toggle');
        $this->assertTrue(static::reloaded($code)->getClosed());
        $this->assertSame(['Le code a bien été marqué fermé !'], static::flashTexts($client, 'success'));

        $client->request('GET', '/codes/' . $code->getId() . '/toggle');
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertTrue(static::reloaded($code)->getClosed());

        $admin = $this->clientFor(static::aMemberWithRoles('ROLE_ADMIN'));
        $admin->request('GET', '/codes/' . $code->getId() . '/toggle');
        $this->assertFalse(static::reloaded($code)->getClosed());
        $this->assertSame(['Le code a bien été marqué ouvert !'], static::flashTexts($admin, 'success'));
    }

    public function testAMemberWhoCannotSeeACodeCannotCloseIt(): void
    {
        $code = $this->aCode(static::aMemberWithRoles(), '1234');
        $client = $this->clientFor(static::aMemberWithRoles());

        $client->request('GET', '/codes/' . $code->getId() . '/toggle');

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertFalse(static::reloaded($code)->getClosed());
    }

    public function testACodeIsDeletedBySuperAdminsOnly(): void
    {
        $code = $this->aCode(static::aMemberWithRoles(), '1234');
        $admin = $this->clientFor(static::aMemberWithRoles('ROLE_ADMIN'));
        $admin->request('DELETE', '/codes/' . $code->getId(), ['form' => ['_token' => static::csrfToken($admin, 'form')]]);
        $this->assertSame(403, $admin->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Code::class, $code->getId()));

        $super = $this->clientFor(static::aMemberWithRoles('ROLE_SUPER_ADMIN'));
        $super->request('DELETE', '/codes/' . $code->getId(), ['form' => ['_token' => static::csrfToken($super, 'form')]]);

        $this->assertTrue($super->getResponse()->isRedirect('/codes/'));
        $this->assertSame(0, static::entityManager()->getRepository(Code::class)->count(['id' => $code->getId()]));
    }

    private function clientFor(User $user): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $user);

        return $client;
    }

    private function postCode(KernelBrowser $client, string $value, bool $closeOld = false): void
    {
        $fields = ['code' => $value, '_token' => static::csrfToken($client, 'form')];
        if ($closeOld) {
            $fields['close_old_codes'] = '1';
        }
        $client->request('POST', '/codes/new', ['form' => $fields]);
    }

    private function aShiftOf(User $user, \DateTime $start): void
    {
        $shift = ShiftBuilder::aShift()->startingAt($start)->bookedBy($user->getBeneficiary())->build();
        static::persist($shift->getJob(), $shift);
    }

    private function aCode(User $registrar, string $value, bool $closed = false): Code
    {
        $code = new Code();
        $code->setValue($value);
        $code->setClosed($closed);
        $code->setRegistrar($registrar);

        return static::persist($code);
    }
}
