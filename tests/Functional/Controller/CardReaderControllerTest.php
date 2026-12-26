<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Entity\SwipeCard;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\Builder\UniqueSequence;
use App\Tests\Support\ShiftScenarios;

/**
 * The card reader of the shop: a member swipes a badge, the shift under way
 * (or about to start) is validated. The route is public: it is the reader's.
 *
 * @internal
 */
class CardReaderControllerTest extends FunctionalTestCase
{
    use ShiftScenarios;

    /**
     * The shift is validated from CARD_READER_SHIFT_VALIDATION_ADVANCE_MINUTES
     * (15) before its start until its end.
     *
     * @dataProvider shiftsAroundNow
     */
    public function testASwipeValidatesTheShiftsOfTheWindowOnly(int $startsInMinutes, int $lastsMinutes, bool $alreadyValidated, bool $validatedByTheSwipe): void
    {
        $client = static::createClient();
        $holder = $this->aHolder();
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime(sprintf('%+d minutes', $startsInMinutes)))->lasting($lastsMinutes)->bookedBy($holder->beneficiary)->carriedOut($alreadyValidated)->build();
        static::persist($shift->getJob(), $shift);
        static::entityManager()->clear();

        $client->request('POST', '/card_reader/check', ['swipe_code' => $holder->swipeCode]);

        $page = $client->getResponse()->getContent();
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertSame($alreadyValidated || $validatedByTheSwipe, (bool) static::reloaded($shift)->getWasCarriedOut());
        $this->assertSame($validatedByTheSwipe, false !== strpos($page, 'a été validé'));
        $this->assertSame($alreadyValidated, false !== strpos($page, 'déjà été validé'));
    }

    /**
     * @return array<string, array{int, int, bool, bool}>
     */
    public function shiftsAroundNow(): array
    {
        return [
            'under way' => [-30, 90, false, true],
            'about to start' => [10, 60, false, true],
            'starts later than the advance' => [45, 60, false, false],
            'just ended' => [-90, 60, false, false],
            'already validated' => [-30, 90, true, false],
        ];
    }

    public function testAnUnknownBadgeIsSentBackToTheReaderWithAMessage(): void
    {
        $client = static::createClient();

        $client->request('POST', '/card_reader/check', ['swipe_code' => $this->withCheckDigit('299999999999')]);

        $this->assertTrue($client->getResponse()->isRedirect('/card_reader/'));
        $this->assertSame(["Oups, ce badge n'est pas actif ou n'existe pas"], static::flashes($client)['error']);
    }

    public function testADisabledBadgeValidatesNothing(): void
    {
        $client = static::createClient();
        $holder = $this->aHolder(false);
        $shift = ShiftBuilder::aShift()->startingAt(new \DateTime('-30 minutes'))->bookedBy($holder->beneficiary)->build();
        static::persist($shift->getJob(), $shift);

        $client->request('POST', '/card_reader/check', ['swipe_code' => $holder->swipeCode]);

        $this->assertTrue($client->getResponse()->isRedirect('/card_reader/'));
        $this->assertFalse((bool) static::reloaded($shift)->getWasCarriedOut());
    }

    /**
     * @dataProvider swipesThatAreNotABadge
     */
    public function testASwipeThatIsNotABadgeNumberGoesBackToTheReaderWithoutMessage(?string $swipe): void
    {
        $client = static::createClient();
        $fields = null === $swipe ? [] : ['swipe_code' => $swipe];

        $client->request('POST', '/card_reader/check', $fields);

        $this->assertTrue($client->getResponse()->isRedirect('/card_reader/'));
        $this->assertArrayNotHasKey('error', static::flashes($client));
    }

    /**
     * @return array<string, array{null|string}>
     */
    public function swipesThatAreNotABadge(): array
    {
        $valid = static::withCheckDigit('299999999999');

        return [
            'nothing' => [null],
            'empty' => [''],
            'wrong check digit' => [substr($valid, 0, 12) . (((int) substr($valid, -1) + 1) % 10)],
            'too short' => ['12345'],
        ];
    }

    /**
     * @return object{beneficiary: Beneficiary, swipeCode: string}
     */
    private function aHolder(bool $enabled = true): object
    {
        $beneficiary = static::persist(MembershipBuilder::aMembership()->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary())->build())->getMainBeneficiary();
        $code = '200000' . str_pad((string) UniqueSequence::next(), 6, '0', STR_PAD_LEFT);
        $card = new SwipeCard();
        $card->setBeneficiary($beneficiary);
        $card->setCode($code);
        $card->setNumber(1);
        $card->setEnable($enabled);
        static::persist($card);

        return (object) ['beneficiary' => $beneficiary, 'swipeCode' => $this->withCheckDigit($code)];
    }

    private static function withCheckDigit(string $code): string
    {
        foreach (range(0, 9) as $digit) {
            if (SwipeCard::checkEAN13($code . $digit)) {
                return $code . $digit;
            }
        }

        throw new \LogicException(sprintf('No EAN-13 check digit for %s.', $code));
    }
}
