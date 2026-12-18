<?php

namespace App\Tests\Unit;

use App\Entity\EventCategory;
use App\Entity\Production;
use App\Entity\ProductionCategory;
use App\Entity\ProductionEvent;
use App\Enum\EventStatus;
use PHPUnit\Framework\TestCase;

final class PerformanceStateTest extends TestCase
{
    public function testOnlyPublishedPerformancesThatReachedTheWebsiteAreOnline(): void
    {
        $production = (new Production())->setTitle('Stück')->setExternalId(3612)->setWebsiteStatus('publish');
        $performance = (new ProductionEvent())->setDate(new \DateTime('2027-05-31'))->setEventIndex(0)->setStatus(EventStatus::ACTIVE);
        $production->addEvent($performance);
        self::assertTrue($performance->isOnWebsite());

        $performance->setStatus(EventStatus::INACTIVE);
        self::assertFalse($performance->isOnWebsite(), 'closed performances are not on the website');
        self::assertTrue($performance->isClosed());

        $performance->setStatus(EventStatus::ACTIVE)->setTentative(true);
        self::assertFalse($performance->isOnWebsite(), 'pencilled in');

        $performance->setTentative(false)->setEventIndex(null);
        self::assertFalse($performance->isOnWebsite(), 'not pushed yet');

        $performance->setEventIndex(0);
        $production->markPushed('Authentifizierung erforderlich');
        self::assertFalse($performance->isOnWebsite(), 'failed push');

        $production->markPushed(null)->setWebsiteStatus('draft');
        self::assertFalse($performance->isOnWebsite(), 'draft post');
    }

    public function testCancelledIsTheCategoryNotTheStatus(): void
    {
        $performance = (new ProductionEvent())->setStatus(EventStatus::ACTIVE);
        $performance->addCategory((new EventCategory())->setName('Abgesagt')->setSlug('abgesagt-event'));

        self::assertTrue($performance->isCancelled());
        self::assertFalse($performance->isClosed());

        $performance->setStatus(EventStatus::INACTIVE);
        self::assertFalse($performance->isClosed(), 'cancelled wins');
    }

    public function testCalendarSeriesLeavesOutCategoriesThatAreNoSeries(): void
    {
        $production = (new Production())->setTitle('Reportagen Live');
        $production->addCategory((new ProductionCategory())->setName('VIP')->setShownInCalendar(false));
        self::assertNull($production->getCalendarSeries());

        $production->addCategory((new ProductionCategory())->setName('Journalismusfest'));
        $production->addCategory((new ProductionCategory())->setName('Höranlage')->setShownInCalendar(false));
        self::assertSame('Journalismusfest', $production->getCalendarSeries());

        $production->addCategory((new ProductionCategory())->setName('Brucklinn'));
        self::assertSame('Brucklinn, Journalismusfest', $production->getCalendarSeries());

        $own = (new Production())->setTitle('VORBRENNER: Hit the shoe');
        $own->addCategory((new ProductionCategory())->setName('VORBRENNER'));
        self::assertNull($own->getCalendarSeries(), 'no "VORBRENNER: VORBRENNER: …"');
    }
}
