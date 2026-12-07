<?php

namespace App\Controller;

use App\Calendar\CalendarBuilder;
use App\Calendar\CalendarQuery;
use App\Calendar\EntryGroup;
use App\Entity\User;
use App\Repository\AppointmentRepository;
use App\Repository\ProductionEventRepository;
use App\Repository\ProductionRepository;
use App\Security\ProductionAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Home of a production group account (e.g. Vorbrenner): the house calendar read-only, to find
 * free days, and its own productions to edit.
 */
final class GroupController extends AbstractController
{
    #[Route('/gruppe', name: 'app_group', methods: ['GET'])]
    #[IsGranted('ROLE_PRODUCTION')]
    public function index(Request $request, ClockInterface $clock, CalendarBuilder $builder, ProductionRepository $productions, ProductionEventRepository $performances, AppointmentRepository $appointments, ProductionAccess $access): Response
    {
        /** @var User $group */
        $group = $this->getUser();
        $now = $clock->now();
        $query = CalendarQuery::fromRequest($request, $now->setTime(0, 0));
        // key loans name the people holding keys; they are the office's business
        $query = new CalendarQuery($query->date, $query->view, $query->layout, array_values(array_unique([...$query->hidden, EntryGroup::KEYS], \SORT_REGULAR)), $query->panel, $query->side);

        return $this->render('group/index.html.twig', [
            'query' => $query,
            'cal' => $builder->build($query),
            'panel' => $query->panel !== null ? $this->panel((string) $query->panel, $productions, $performances, $appointments, $access, $group) : null,
            'productions' => $productions->findBy(['owner' => $group], ['title' => 'ASC']),
            'return_url' => $request->getRequestUri(),
            'now' => $now,
        ]);
    }

    /**
     * Read-only details of a calendar entry; for its own productions a way to edit them.
     *
     * @return array<string, mixed>|null
     */
    private function panel(string $panel, ProductionRepository $productions, ProductionEventRepository $performances, AppointmentRepository $appointments, ProductionAccess $access, User $group): ?array
    {
        [$kind, $id] = array_pad(explode('-', $panel), 2, null);
        $production = null;
        $performance = null;
        $appointment = null;
        switch ($kind) {
            case 'pe':
                $performance = $performances->find((int) $id) ?? throw $this->createNotFoundException();
                $production = $performance->getProduction();
                break;
            case 'a':
                $appointment = $appointments->find((int) $id) ?? throw $this->createNotFoundException();
                $performance = $appointment->getProductionEvent();
                $production = $appointment->getProduction();
                break;
            case 'p':
                $production = $productions->find((int) $id) ?? throw $this->createNotFoundException();
                break;
            default:
                return null;
        }

        return [
            'production' => $production,
            'performance' => $performance,
            'appointment' => $appointment,
            'own' => $access->canEditProduction($production, $group),
        ];
    }
}
