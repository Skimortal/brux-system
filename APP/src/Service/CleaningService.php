<?php

namespace App\Service;

use App\Entity\CleaningException;
use App\Entity\CleaningSchedule;
use App\Entity\Contact;
use App\Enum\CleaningArea;
use App\Enum\ContactRole;
use App\Repository\ContactRepository;
use App\Repository\AppointmentRepository;
use App\Repository\CleaningScheduleRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cancelling single occurrences of a cleaning schedule, the monthly list and the default cleaning company.
 */
final class CleaningService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CleaningScheduleRepository $schedules,
        private readonly AppointmentRepository $appointments,
        private readonly ContactRepository $contacts,
        private readonly AppSettings $settings,
    ) {
    }

    /**
     * The cleaning company to preselect: the one chosen in the administration, else the one
     * used most often (extra cleanings and plans), else the only one there is.
     */
    public function defaultContact(): ?Contact
    {
        $candidates = $this->contacts->findByRole(ContactRole::CLEANING);
        $byId = [];
        foreach ($candidates as $contact) {
            $byId[$contact->getId()] = $contact;
        }
        $chosen = $this->settings->defaultCleaningContactId();
        if ($chosen !== null && isset($byId[$chosen])) {
            return $byId[$chosen];
        }
        $uses = [];
        foreach ($this->appointments->findBy(['type' => 'cleaning']) as $appointment) {
            $id = $appointment->getCleaningContact()?->getId();
            if ($id !== null && isset($byId[$id])) {
                $uses[$id] = ($uses[$id] ?? 0) + 1;
            }
        }
        foreach ($this->schedules->findAll() as $schedule) {
            $id = $schedule->getCleaningContact()?->getId();
            if ($id !== null && isset($byId[$id])) {
                $uses[$id] = ($uses[$id] ?? 0) + 1;
            }
        }
        if ($uses !== []) {
            arsort($uses);

            return $byId[array_key_first($uses)];
        }

        return \count($candidates) === 1 ? $candidates[0] : null;
    }

    public function setCancelled(CleaningSchedule $schedule, \DateTimeImmutable $day, bool $cancelled): void
    {
        $existing = $schedule->getCancellation($day);
        if ($cancelled && $existing === null && $schedule->occursOn($day)) {
            $exception = new CleaningException($schedule, $day);
            $schedule->getExceptions()->add($exception);
            $this->em->persist($exception);
        } elseif (!$cancelled && $existing !== null) {
            $schedule->getExceptions()->removeElement($existing);
            $this->em->remove($existing);
        }
        $this->em->flush();
    }

    /**
     * @return array{
     *     regular: array<int, array{start: \DateTimeImmutable, end: \DateTimeImmutable, cancelled: bool}>,
     *     extra: \App\Entity\Appointment[],
     *     hours: float
     * }
     */
    public function monthlyReport(Contact $contact, \DateTimeImmutable $month): array
    {
        $from = $month->modify('first day of this month')->setTime(0, 0);
        $to = $from->modify('first day of next month');

        $regular = [];
        foreach ($this->schedules->findActiveBetween($from, $to) as $schedule) {
            if ($schedule->getCleaningContact()?->getId() !== $contact->getId()) {
                continue;
            }
            for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
                if ($schedule->occursOn($day)) {
                    $regular[] = [
                        'start' => $schedule->startOn($day),
                        'end' => $schedule->endOn($day),
                        'cancelled' => $schedule->isCancelledOn($day),
                    ];
                }
            }
        }
        usort($regular, static fn ($a, $b) => $a['start'] <=> $b['start']);

        $extra = $this->appointments->findCleaningsOfContact((int) $contact->getId(), $from, $to);

        $seconds = 0;
        foreach ($regular as $occurrence) {
            if (!$occurrence['cancelled']) {
                $seconds += $occurrence['end']->getTimestamp() - $occurrence['start']->getTimestamp();
            }
        }
        foreach ($extra as $appointment) {
            $seconds += $appointment->getEndDate()->getTimestamp() - $appointment->getStartDate()->getTimestamp();
        }

        return ['regular' => $regular, 'extra' => $extra, 'hours' => round($seconds / 3600, 2)];
    }

    /**
     * The month as a list for the cleaning company: per day which areas get an extra cleaning
     * and whether the daily cleaning (the regular plan) takes place.
     *
     * @return list<array{day: \DateTimeImmutable, areas: array<string, bool>, daily: bool}>
     */
    public function monthlyGrid(Contact $contact, \DateTimeImmutable $month): array
    {
        $from = $month->modify('first day of this month')->setTime(0, 0);
        $to = $from->modify('first day of next month');
        $schedules = array_filter(
            $this->schedules->findActiveBetween($from, $to),
            static fn ($s) => $s->getCleaningContact()?->getId() === $contact->getId(),
        );
        $extra = $this->appointments->findCleaningsOfContact((int) $contact->getId(), $from, $to);

        $days = [];
        for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
            $areas = [];
            $daily = false;
            foreach ($schedules as $schedule) {
                $daily = $daily || ($schedule->occursOn($day) && !$schedule->isCancelledOn($day));
            }
            foreach ($extra as $appointment) {
                if (\DateTimeImmutable::createFromInterface($appointment->getStartDate())->format('Y-m-d') !== $day->format('Y-m-d')) {
                    continue;
                }
                foreach ($appointment->getCleaningAreas() as $area) {
                    // an extra "daily cleaning" orders the daily cleaning for that day
                    if ($area === CleaningArea::DAILY) {
                        $daily = true;
                    } else {
                        $areas[$area->value] = true;
                    }
                }
            }
            $days[] = ['day' => $day, 'areas' => $areas, 'daily' => $daily];
        }

        return $days;
    }
}
