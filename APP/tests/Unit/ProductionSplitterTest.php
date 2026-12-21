<?php

namespace App\Tests\Unit;

use App\Entity\Appointment;
use App\Entity\Production;
use App\Entity\ProductionCategory;
use App\Entity\ProductionContactPerson;
use App\Entity\ProductionEvent;
use App\Entity\ProductionPrice;
use App\Service\FieldOwnership;
use App\Service\ProductionSplitter;
use App\Service\WordPressPushService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ProductionSplitterTest extends TestCase
{
    /** @var list<array{method: string, url: string}> */
    private array $requests = [];

    public function testPerformanceBecomesADraftProductionOfItsOwn(): void
    {
        [$series, $first, $second] = $this->series(2);
        $contact = (new ProductionContactPerson())->setName('Anna');
        $series->addContactPerson($contact);
        $first->addContactPerson($contact);
        $staffing = (new Appointment())->setProduction($series);
        $first->setAppointment($staffing);

        $result = $this->splitter([
            ['success' => true, 'reservations' => []],
            ['success' => true],
            ['success' => true, 'action' => 'created', 'external_id' => 900],
            ['success' => true, 'action' => 'created', 'event_index' => 0],
        ])->split($series, [$first]);

        self::assertNull($result['stopped']);
        self::assertSame([], $result['warnings']);
        [$copy] = $result['created'];
        self::assertSame('Figurentheater – 07.02.2027', $copy->getTitle());
        self::assertSame(900, $copy->getExternalId());
        self::assertSame('draft', $copy->getWebsiteStatus());
        self::assertNull($copy->getPermalink());
        self::assertSame(['Figurentheater'], array_map(static fn ($c) => $c->getName(), $copy->getCategories()->toArray()));
        self::assertCount(1, $copy->getPriceList());
        self::assertNotSame($series->getPriceList()->first(), $copy->getPriceList()->first());

        self::assertSame($copy, $first->getProduction());
        self::assertSame(0, $first->getEventIndex(), 'index of the new post');
        self::assertSame($copy, $staffing->getProduction(), 'staffing goes along');
        $moved = $first->getContactPersons()->first();
        self::assertNotSame($contact, $moved, 'contact points at the copy, not the old production');
        self::assertSame($copy, $moved->getProduction());

        self::assertSame($series, $second->getProduction());
        self::assertSame(0, $second->getEventIndex(), 'renumbered like WordPress does');

        self::assertSame([
            'GET reservations?post_id=500&event_index=0',
            'DELETE productions/500/events/0',
            'PUT production',
            'PUT event',
        ], $this->calls());
    }

    public function testSeveralPerformancesAreSplitOneAfterTheOther(): void
    {
        [$series, $first, $second, $third] = $this->series(3);

        $result = $this->splitter([
            ['success' => true, 'reservations' => []],
            ['success' => true],
            ['success' => true, 'external_id' => 901],
            ['success' => true, 'event_index' => 0],
            ['success' => true, 'reservations' => []],
            ['success' => true],
            ['success' => true, 'external_id' => 902],
            ['success' => true, 'event_index' => 0],
        ])->split($series, [$second, $first]);

        self::assertNull($result['stopped']);
        self::assertCount(2, $result['created']);
        self::assertSame(0, $first->getEventIndex(), 'a moved performance is not renumbered with its old production');
        self::assertSame(0, $second->getEventIndex());
        self::assertSame(0, $third->getEventIndex());
        self::assertSame($series, $third->getProduction());
        self::assertSame([
            'GET reservations?post_id=500&event_index=0',
            'DELETE productions/500/events/0',
            'PUT production',
            'PUT event',
            'GET reservations?post_id=500&event_index=0',
            'DELETE productions/500/events/0',
            'PUT production',
            'PUT event',
        ], $this->calls(), 'by date, each time at the then current index');
    }

    public function testPerformanceWithReservationsStays(): void
    {
        [$series, $first] = $this->series(2);

        $result = $this->splitter([
            ['success' => true, 'reservations' => [['name' => 'Gast']]],
        ])->split($series, [$first]);

        self::assertSame([], $result['created']);
        self::assertStringContainsString('Reservierungen', (string) $result['stopped']);
        self::assertSame($series, $first->getProduction());
        self::assertSame(0, $first->getEventIndex());
        self::assertSame(['GET reservations?post_id=500&event_index=0'], $this->calls());
    }

    public function testRefusalOfTheWebsiteChangesNothing(): void
    {
        [$series, $first] = $this->series(2);

        $result = $this->splitter([
            ['success' => true, 'reservations' => []],
            new MockResponse(json_encode(['success' => false, 'message' => 'Nicht erlaubt']), ['http_code' => 403]),
        ])->split($series, [$first]);

        self::assertSame([], $result['created']);
        self::assertStringContainsString('Nicht erlaubt', (string) $result['stopped']);
        self::assertSame($series, $first->getProduction());
        self::assertSame(0, $first->getEventIndex());
    }

    public function testFailedCreationKeepsTheCopyForTheRetry(): void
    {
        [$series, $first] = $this->series(2);

        $result = $this->splitter([
            ['success' => true, 'reservations' => []],
            ['success' => true],
            new MockResponse('', ['http_code' => 500]),
        ])->split($series, [$first]);

        self::assertNull($result['stopped']);
        self::assertCount(1, $result['warnings']);
        [$copy] = $result['created'];
        self::assertNull($copy->getExternalId());
        self::assertNotNull($copy->getLastPushError(), 'retried with the next import');
        self::assertSame($copy, $first->getProduction());
        self::assertNull($first->getEventIndex());
    }

    /** @return list<mixed> the production „Figurentheater“ in WordPress, then its performances in date order */
    private function series(int $count): array
    {
        $series = (new Production())->setTitle('Figurentheater')->setExternalId(500)->setWebsiteStatus('publish')->setPermalink('https://www.brux.at/figurentheater/');
        $series->addCategory((new ProductionCategory())->setName('Figurentheater'));
        $series->addPriceList((new ProductionPrice())->setPriceIndex(0)->setPriceLabel('15 €')->setCategoryLabel('Normal'));
        $performances = [];
        foreach (['2027-02-07', '2027-03-14', '2027-04-11'] as $index => $date) {
            if ($index === $count) {
                break;
            }
            $performance = (new ProductionEvent())->setDate(new \DateTime($date))->setTimeFrom('11:00')->setEventIndex($index);
            $series->addEvent($performance);
            $performances[] = $performance;
        }

        return [$series, ...$performances];
    }

    /** @return list<string> */
    private function calls(): array
    {
        return array_map(static fn (array $r) => $r['method'] . ' ' . substr($r['url'], \strlen('https://wp.test/wp-json/brux-crud/v1/')), $this->requests);
    }

    /** @param list<array|MockResponse> $responses */
    private function splitter(array $responses): ProductionSplitter
    {
        $client = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url];
            $next = array_shift($responses);

            return $next instanceof MockResponse ? $next : new MockResponse(json_encode($next), ['http_code' => 200]);
        });
        $loans = $this->createMock(EntityRepository::class);
        $loans->method('findBy')->willReturn([]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($loans);

        $push = new WordPressPushService(
            $client,
            $em,
            new FieldOwnership(['production' => ['permalink'], 'production_event' => ['incomingTotal', 'freeSeats', 'reservations']]),
            new NullLogger(),
            'https://wp.test/wp-json/brux-crud/v1/',
            'brux_api_crud',
            'app pass word',
        );

        return new ProductionSplitter($em, $push);
    }
}
