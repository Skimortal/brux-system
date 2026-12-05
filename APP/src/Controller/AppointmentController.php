<?php

namespace App\Controller;

use App\Calendar\CalendarPage;
use App\Entity\Appointment;
use App\Form\AppointmentType;
use App\Service\AppointmentManager;
use App\Service\OpenCall;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/termine')]
final class AppointmentController extends AbstractController
{
    use CalendarActionTrait;

    public function __construct(
        private readonly CalendarPage $page,
        private readonly AppointmentManager $manager,
    ) {
    }

    #[Route('/neu', name: 'app_appointment_create', methods: ['POST'])]
    public function create(Request $request, OpenCall $openCall): Response
    {
        $appointment = new Appointment();
        $form = $this->createForm(AppointmentType::class, $appointment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            [$frequency, $until, $dates] = $this->recurrence($form) + [2 => []];
            $this->manager->create($appointment, $frequency, $until, $dates);
            $this->addFlash('success', $frequency ? 'Terminserie angelegt.' : 'Termin angelegt.');
            if ($form->has('openCall') && $form->get('openCall')->getData() && $appointment->getType()->hasAssignments()) {
                $this->addFlash(...$openCall->message($appointment, $openCall->send($appointment)));
            }

            // the dialog closes after saving
            return $this->backToCalendar($request, $this->page, ['panel' => null]);
        }

        $query = $this->page->queryFromReturn($request);

        return $this->page->render($query, $request, ['appointment' => $form], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/{id}', name: 'app_appointment_update', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function update(Appointment $appointment, Request $request): Response
    {
        $form = $this->createForm(AppointmentType::class, $appointment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $scope = $form->has('scope') ? (string) $form->get('scope')->getData() : 'single';
            [$frequency, $until, $dates] = $this->recurrence($form) + [2 => []];
            $this->manager->update($appointment, $scope, $frequency, $until, $dates);
            $this->addFlash('success', $scope === 'series' ? 'Alle Termine der Serie gespeichert.' : 'Termin gespeichert.');

            // the dialog closes after saving
            return $this->backToCalendar($request, $this->page, ['panel' => null]);
        }

        return $this->page->render($this->page->queryFromReturn($request), $request, ['appointment' => $form], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/{id}/duplizieren', name: 'app_appointment_duplicate', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function duplicate(Appointment $appointment, Request $request, CsrfTokenManagerInterface $csrf): Response
    {
        $this->requireCsrf($request, $csrf, 'appointment-' . $appointment->getId());
        $copy = $this->manager->duplicate($appointment);
        $this->addFlash('success', 'Kopie angelegt – bitte Datum anpassen.');

        return $this->backToCalendar($request, $this->page, ['panel' => 'a-' . $copy->getId()]);
    }

    #[Route('/{id}/loeschen', name: 'app_appointment_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Appointment $appointment, Request $request, CsrfTokenManagerInterface $csrf): Response
    {
        $this->requireCsrf($request, $csrf, 'appointment-' . $appointment->getId());
        $scope = $request->request->getString('scope', 'single') === 'series' ? 'series' : 'single';
        $this->manager->delete($appointment, $scope);
        $this->addFlash('success', $scope === 'series' ? 'Serie gelöscht.' : 'Termin gelöscht.');

        return $this->backToCalendar($request, $this->page, ['panel' => null]);
    }

    /**
     * @return array{0: ?string, 1: ?\DateTimeInterface}
     */
    private function recurrence(\Symfony\Component\Form\FormInterface $form): array
    {
        if (!$form->has('repeat')) {
            return [null, null];
        }
        $frequency = (string) $form->get('repeat')->getData();
        if ($frequency === 'dates') {
            // the series runs over the days picked by hand
            $dates = array_values(array_filter((array) $form->get('repeatDates')->getData()));

            return $dates !== [] ? ['dates', max($dates), $dates] : [null, null];
        }
        $until = $form->get('repeatUntil')->getData();

        return $frequency !== '' && $until ? [$frequency, $until] : [null, null];
    }
}
