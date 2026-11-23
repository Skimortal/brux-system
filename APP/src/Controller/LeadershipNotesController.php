<?php

namespace App\Controller;

use App\Calendar\CalendarPage;
use App\Entity\User;
use App\Service\AppSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The notepad beside the todos that only the administrators (the management) see.
 */
final class LeadershipNotesController extends AbstractController
{
    use CalendarActionTrait;

    private const MAX_LENGTH = 20000;

    #[Route('/leitung/notizen', name: 'app_leadership_notes', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function save(Request $request, AppSettings $settings, CsrfTokenManagerInterface $csrf, ClockInterface $clock, CalendarPage $page): Response
    {
        $this->requireCsrf($request, $csrf, 'leadership-notes');
        $user = $this->getUser();
        $saved = $settings->setLeadershipNotes(
            mb_substr(str_replace("\r\n", "\n", $request->request->getString('notes')), 0, self::MAX_LENGTH),
            $user instanceof User ? trim($user->getFirstName() . ' ' . $user->getLastName()) : '',
            $clock->now(),
        );

        // the notepad saves in the background; without JavaScript it is an ordinary form
        if (str_contains((string) $request->headers->get('Accept'), 'application/json')) {
            return new JsonResponse(['saved' => $saved]);
        }

        return $this->backToCalendar($request, $page, ['side' => 'todos']);
    }
}
