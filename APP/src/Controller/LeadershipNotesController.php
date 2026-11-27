<?php

namespace App\Controller;

use App\Entity\Production;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The notes on a production that only the administrators (the management) see,
 * e.g. a special deal on the fee.
 */
final class LeadershipNotesController extends AbstractController
{
    private const MAX_LENGTH = 20000;

    #[Route('/produktionen/{id}/leitung-notiz', name: 'app_production_leadership_notes', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function save(Production $production, Request $request, EntityManagerInterface $em, ClockInterface $clock): Response
    {
        if (!$this->isCsrfTokenValid('leadership-notes-' . $production->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Ungültiges Formular. Bitte Seite neu laden.');
        }
        $user = $this->getUser();
        $by = $user instanceof User ? trim($user->getFirstName() . ' ' . $user->getLastName()) : '';
        $saved = $clock->now()->format('d.m.Y H:i') . ($by !== '' ? ' · ' . $by : '');
        $production->setLeadershipNotes(mb_substr(str_replace("\r\n", "\n", $request->request->getString('notes')), 0, self::MAX_LENGTH), $saved);
        $em->flush();

        // the field saves in the background; without JavaScript it is an ordinary form
        if (str_contains((string) $request->headers->get('Accept'), 'application/json')) {
            return new JsonResponse(['saved' => $saved]);
        }
        $this->addFlash('success', 'Notiz gespeichert.');

        return $this->redirectToRoute('app_production_show', ['id' => $production->getId()], Response::HTTP_SEE_OTHER);
    }
}
