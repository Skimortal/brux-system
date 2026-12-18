<?php

namespace App\Service;

use App\Entity\Appointment;
use App\Entity\Production;
use App\Entity\ProductionContactPerson;
use App\Enum\AppointmentStatusEnum;
use App\Enum\AppointmentTypeEnum;
use App\Enum\EmailTemplateKey;
use App\Repository\AppointmentRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * All dates of a production in one list (rehearsals, HP, GP, lighting, programming, photos,
 * performances), as a PDF and by mail to its contact person.
 */
class ProductionSchedule
{
    private const FROM = 'no-reply@brux.at';

    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly Environment $twig,
        private readonly MailerInterface $mailer,
        private readonly MailTemplateRenderer $templates,
        private readonly AppSettings $settings,
    ) {
    }

    /**
     * @return list<array{start: \DateTimeImmutable, end: ?\DateTimeImmutable, allDay: bool, kind: string, room: ?string, note: ?string, performance: bool, panel: string}> by start
     */
    public function entries(Production $production): array
    {
        $rows = [];
        foreach ($production->getEvents() as $performance) {
            if ($performance->getStartsAt() === null) {
                continue;
            }
            $rows[] = [
                'start' => $performance->getStartsAt(),
                'end' => $performance->getEndsAt(),
                'allDay' => $performance->isAllDay(),
                'kind' => 'Vorstellung',
                'room' => $performance->getRoom()?->getName(),
                'note' => $performance->isCancelled() ? 'abgesagt' : ($performance->isPencilledIn() ? 'vielleicht' : ($performance->isClosed() ? 'geschlossen' : null)),
                'performance' => true,
                'panel' => 'pe-' . $performance->getId(),
            ];
        }
        /** @var Appointment $appointment */
        foreach ($this->appointments->findBy(['production' => $production, 'type' => AppointmentTypeEnum::PRODUCTION]) as $appointment) {
            // a performance's own staffing appointment is the performance itself
            if ($appointment->getProductionEvent() !== null || $appointment->getStartDate() === null) {
                continue;
            }
            $rows[] = [
                'start' => \DateTimeImmutable::createFromInterface($appointment->getStartDate()),
                'end' => $appointment->getEndDate() ? \DateTimeImmutable::createFromInterface($appointment->getEndDate()) : null,
                'allDay' => $appointment->isAllDay(),
                'kind' => $appointment->getEventType()?->label() ?? 'Produktionstermin',
                'room' => $appointment->getRoom()?->getName(),
                // only the exception is worth a note: still just reserved
                'note' => $appointment->getStatus() === AppointmentStatusEnum::RESERVED ? 'reserviert' : null,
                'performance' => false,
                'panel' => 'a-' . $appointment->getId(),
            ];
        }
        usort($rows, static fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $rows;
    }

    public function pdf(Production $production): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->twig->render('production/schedule.pdf.twig', [
            'production' => $production,
            'entries' => $this->entries($production),
            'office_email' => $this->settings->officeEmail(),
        ]), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public function filename(Production $production): string
    {
        return 'termine-' . trim((string) preg_replace('/[^a-z0-9]+/i', '-', (string) $production->getTitle()), '-') . '.pdf';
    }

    /** The contact persons with a mail address, the main contact first. */
    public function recipients(Production $production): array
    {
        $people = array_values(array_filter($production->getContactPersons()->toArray(), static fn (ProductionContactPerson $c) => trim((string) $c->getEmail()) !== ''));
        usort($people, static fn ($a, $b) => (int) $b->isHauptansprechperson() <=> (int) $a->isHauptansprechperson());

        return $people;
    }

    /** Sends the list as PDF; answers go to the office. */
    public function send(Production $production, ProductionContactPerson $to, string $message): void
    {
        $rendered = $this->templates->render(EmailTemplateKey::PRODUCTION_SCHEDULE, 'de', [
            'name' => $to->getName(),
            'production' => (string) $production->getTitle(),
            'message' => $message,
            'count' => \count($this->entries($production)),
        ]);
        $email = (new Email())
            ->from(new Address(self::FROM, 'BRUX / Freies Theater Innsbruck'))
            ->to(new Address(trim((string) $to->getEmail()), (string) $to->getName()))
            ->replyTo($this->settings->officeEmail())
            ->subject($rendered->subject)
            ->html($rendered->html)
            ->attach($this->pdf($production), $this->filename($production), 'application/pdf');
        if ($rendered->text) {
            $email->text($rendered->text);
        }
        $this->mailer->send($email);
    }
}
