<?php

namespace App\Controller;

use App\Calendar\CalendarPage;
use App\Calendar\CalendarQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CalendarController extends AbstractController
{
    private const LAST_VIEW = 'calendar.last_view';

    #[Route('/', name: 'app_calendar', methods: ['GET'])]
    public function index(Request $request, CalendarPage $page, ClockInterface $clock): Response
    {
        // coming back to the calendar (menu, after creating a production …) opens the month and
        // view last looked at, so planning months ahead does not start over at today each time
        $session = $request->hasSession() ? $request->getSession() : null;
        $last = $session?->get(self::LAST_VIEW);
        if ($request->query->count() === 0 && \is_array($last) && $last !== []) {
            return $this->redirectToRoute('app_calendar', $last);
        }
        $query = CalendarQuery::fromRequest($request, $clock->now()->setTime(0, 0));
        // a page only loaded ahead on hover (Turbo prefetch) was not looked at
        if ($request->headers->get('X-Sec-Purpose') !== 'prefetch') {
            $session?->set(self::LAST_VIEW, array_intersect_key($query->params(), array_flip(['date', 'view', 'layout', 'hide'])));
        }

        return $page->render($query, $request);
    }

    #[Route('/dashboard', name: 'app_dashboard_legacy', methods: ['GET'])]
    public function legacyDashboard(): RedirectResponse
    {
        return $this->redirectToRoute('app_calendar', [], Response::HTTP_MOVED_PERMANENTLY);
    }
}
