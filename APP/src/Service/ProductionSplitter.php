<?php

namespace App\Service;

use App\Entity\KeyLoan;
use App\Entity\Production;
use App\Entity\ProductionEvent;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Turns performances of one production into productions of their own: a production
 * entered for a whole series becomes one production per piece. Each new production is a
 * draft copy and takes its performance along with staffing, key loans and contacts.
 *
 * WordPress comes first, one performance after the other: the performance leaves the old
 * post before it moves here, so the import cannot bring it back to the old production.
 * The first refusal stops the run; what was split before it stays split.
 */
final class ProductionSplitter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WordPressPushService $push,
    ) {
    }

    /**
     * @param list<ProductionEvent> $performances
     *
     * @return array{created: list<Production>, stopped: ?string, warnings: list<string>}
     */
    public function split(Production $source, array $performances): array
    {
        usort($performances, static fn (ProductionEvent $a, ProductionEvent $b) => [$a->getDate(), $a->getTimeFrom()] <=> [$b->getDate(), $b->getTimeFrom()]);
        $created = [];
        $warnings = [];

        foreach ($performances as $performance) {
            $label = 'Vorstellung vom ' . ($performance->getDate()?->format('d.m.Y') ?? 'ohne Datum');
            if ($performance->getProduction() !== $source) {
                return ['created' => $created, 'stopped' => $label . ' gehört nicht zu dieser Produktion.', 'warnings' => $warnings];
            }

            // reservations stay with the performance on the old post, so read them live
            $reservations = $this->push->fetchReservations($performance);
            if ($reservations['status'] !== 'success') {
                return ['created' => $created, 'stopped' => $label . ': Reservierungen nicht abrufbar (' . ($reservations['message'] ?? 'Fehler') . ').', 'warnings' => $warnings];
            }
            if (($reservations['reservations'] ?? []) !== [] || ($performance->getIncomingTotal() ?? 0) > 0) {
                return ['created' => $created, 'stopped' => $label . ' hat schon Reservierungen und bleibt bei dieser Produktion.', 'warnings' => $warnings];
            }

            $removed = $this->push->deleteProductionEvent($performance);
            if ($removed['status'] === 'error') {
                return ['created' => $created, 'stopped' => $label . ': Die Website hat abgelehnt (' . ($removed['message'] ?? 'Fehler') . ').', 'warnings' => $warnings];
            }

            $copy = $this->moveToCopy($source, $performance);
            $created[] = $copy;

            $pushed = $this->push->pushProduction($copy);
            if ($pushed['status'] === 'error') {
                $warnings[] = $label . ': angelegt, aber die Übertragung an die Website ist fehlgeschlagen (' . ($pushed['message'] ?? 'Fehler') . '). Sie wird beim nächsten Abgleich wiederholt.';
            }
        }

        return ['created' => $created, 'stopped' => null, 'warnings' => $warnings];
    }

    private function moveToCopy(Production $source, ProductionEvent $performance): Production
    {
        [$copy, $contacts] = $source->copyAsDraft();
        $copy->setTitle(trim((string) $source->getTitle()) . ' – ' . ($performance->getDate()?->format('d.m.Y') ?? 'neu'));

        // only the owning side changes: taking it out of the old collection would let
        // orphan removal delete the row that staffing and key loans point at
        $performance->setProduction($copy);
        $copy->getEvents()->add($performance);
        $performance->setEventIndex(null);
        $performance->setPremiere(false);

        foreach ($performance->getContactPersons()->toArray() as $person) {
            $performance->removeContactPerson($person);
            if (isset($contacts[$person])) {
                $performance->addContactPerson($contacts[$person]);
            }
        }
        $performance->alignPricesWithProduction();

        $performance->getAppointment()?->setProduction($copy);
        foreach ($this->em->getRepository(KeyLoan::class)->findBy(['productionEvent' => $performance]) as $loan) {
            $loan->setProduction($copy);
        }

        $this->em->persist($copy);
        $this->em->flush();

        return $copy;
    }
}
