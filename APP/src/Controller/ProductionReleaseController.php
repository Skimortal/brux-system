<?php

namespace App\Controller;

use App\Entity\Production;
use App\Service\ProductionRelease;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The office releases a production entered by a production group, so it goes to the website.
 */
final class ProductionReleaseController extends AbstractController
{
    #[Route('/produktionen/{id}/freigeben', name: 'app_production_release', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_USER')]
    public function release(Production $production, Request $request, ProductionRelease $release): Response
    {
        if (!$this->isCsrfTokenValid('release-' . $production->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Ungültiges Formular. Bitte Seite neu laden.');
        }
        if (!$production->isAwaitingRelease()) {
            return $this->redirectToRoute('app_production_show', ['id' => $production->getId()], Response::HTTP_SEE_OTHER);
        }
        $result = $release->release($production);
        match ($result['status']) {
            'error' => $this->addFlash('warning', 'Freigegeben, aber die Übertragung an die Website ist fehlgeschlagen: ' . ($result['message'] ?? '')),
            'skipped' => $this->addFlash('success', 'Freigegeben. ' . ($result['message'] ?? '')),
            default => $this->addFlash('success', 'Freigegeben und an die Website übertragen.'),
        };

        return $this->redirectToRoute('app_production_show', ['id' => $production->getId()], Response::HTTP_SEE_OTHER);
    }
}
