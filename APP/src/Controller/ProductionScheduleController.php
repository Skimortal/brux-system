<?php

namespace App\Controller;

use App\Entity\Production;
use App\Service\ProductionSchedule;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * All dates of a production as a PDF, and sent to its contact person.
 */
#[Route('/produktionen/{id}/termine', requirements: ['id' => '\d+'])]
final class ProductionScheduleController extends AbstractController
{
    #[Route('.pdf', name: 'app_production_schedule_pdf', methods: ['GET'])]
    public function pdf(Production $production, ProductionSchedule $schedule): Response
    {
        return new Response($schedule->pdf($production), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $schedule->filename($production) . '"',
        ]);
    }

    #[Route('/senden', name: 'app_production_schedule_send', methods: ['POST'])]
    public function send(Production $production, Request $request, ProductionSchedule $schedule, LoggerInterface $logger): Response
    {
        if (!$this->isCsrfTokenValid('schedule-' . $production->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Ungültiges Formular. Bitte Seite neu laden.');
        }
        $to = null;
        foreach ($schedule->recipients($production) as $person) {
            if ($person->getId() === $request->request->getInt('to')) {
                $to = $person;
            }
        }
        if ($to === null) {
            $this->addFlash('danger', 'Bitte eine Ansprechperson mit E-Mail-Adresse wählen.');
        } else {
            try {
                $schedule->send($production, $to, trim(mb_substr($request->request->getString('message'), 0, 4000)));
                $this->addFlash('success', 'Terminübersicht an ' . $to->getName() . ' (' . $to->getEmail() . ') gesendet.');
            } catch (\Throwable $e) {
                $logger->error('Production schedule mail failed', ['production' => $production->getId(), 'exception' => $e]);
                $this->addFlash('danger', 'Senden fehlgeschlagen. Bitte später noch einmal versuchen.');
            }
        }

        return $this->redirect($this->generateUrl('app_production_show', ['id' => $production->getId()]) . '#termine', Response::HTTP_SEE_OTHER);
    }
}
