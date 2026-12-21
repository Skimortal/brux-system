<?php

namespace App\Controller;

use App\Calendar\CalendarBuilder;
use App\Calendar\CalendarPage;
use App\Calendar\CalendarQuery;
use App\Entity\Production;
use App\Entity\ProductionPrice;
use App\Form\ProductionType;
use App\Repository\ProductionRepository;
use App\Service\FieldOwnership;
use App\Service\ProductionRelease;
use App\Service\ProductionSplitter;
use App\Service\ProductionSchedule;
use App\Security\ProductionAccess;
use App\Service\WebsiteContent;
use App\Service\WordPressPushService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/produktionen')]
final class ProductionController extends AbstractController
{
    use CrudTrait;

    #[Route('', name: 'app_production_index', methods: ['GET'])]
    public function index(Request $request, ProductionRepository $productions): Response
    {
        $showAll = $request->query->getBoolean('alle');
        $term = trim($request->query->getString('q'));

        return $this->render('production/index.html.twig', [
            'rows' => $productions->findOverview($showAll, $term),
            'show_all' => $showAll,
            'term' => $term,
        ]);
    }

    #[Route('/neu', name: 'app_production_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, WordPressPushService $push, CalendarBuilder $calendar, SluggerInterface $slugger, FieldOwnership $ownership, CalendarPage $page, WebsiteContent $content, ProductionSchedule $schedule, ProductionRelease $release, ProductionAccess $access): Response
    {
        $production = (new Production())->setGeneralInfo(WebsiteContent::DEFAULT_GENERAL_INFO);
        // every production on the website offers these two; the Kulturpass has a fixed limit of
        // 5 seats, the Freikarte (only visible internally) always fits in 70
        foreach (['Kulturpass “Hunger auf Kunst und Kultur”' => 5, 'Freikarte' => 70] as $category => $seats) {
            $production->addPriceList((new ProductionPrice())->setPriceIndex(\count($production->getPriceList()))->setCategoryLabel($category)->setPriceLabel('0')->setParentReserved($seats));
        }

        return $this->edit($production, $request, $em, $push, $calendar, $slugger, $ownership, $page, $content, $schedule, $release, $access);
    }

    #[Route('/{id}', name: 'app_production_show', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Production $production, Request $request, EntityManagerInterface $em, WordPressPushService $push, CalendarBuilder $calendar, SluggerInterface $slugger, FieldOwnership $ownership, CalendarPage $page, WebsiteContent $content, ProductionSchedule $schedule, ProductionRelease $release, ProductionAccess $access): Response
    {
        // posts from WordPress are split into their sections the first time they are edited here
        $content->fillSections($production);
        $form = $this->createForm(ProductionType::class, $production);
        $wasPublished = $production->getWebsiteStatus() === 'publish';
        $wasKeptOnWebsite = $production->isContentOnWebsite();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->keepSingleMainContact($production);
            // Texts typed in this form still go out with this save; from the next one on they are
            // finished in the WordPress editor: once published, or when ticked by hand.
            $keepOnWebsite = $production->isContentOnWebsite() || (!$wasPublished && $production->getWebsiteStatus() === 'publish');
            $production->setContentOnWebsite($wasKeptOnWebsite && $production->isContentOnWebsite());
            if ($form->has('imageFile') && ($image = $form->get('imageFile')->getData()) !== null) {
                $production->setPostThumbnailUrl($this->storeImage($image, $request, $slugger));
            }
            $index = 0;
            foreach ($production->getPriceList() as $price) {
                $price->setPriceIndex($index++)->setProduction($production);
            }
            foreach ($production->getEvents() as $performance) {
                $performance->alignPricesWithProduction();
            }
            // texts kept in WordPress stay as they came from there
            if (!$production->isContentOnWebsite() || !$production->isFromWordPress()) {
                $production->setContentHtml($content->render($production));
            }
            // entered by a production group: it belongs to the group and waits for the office
            $isNew = $production->getId() === null;
            if ($isNew && ($group = $access->currentGroup()) !== null) {
                $release->holdBack($production, $group);
            }
            $em->persist($production);
            $em->flush();
            if ($isNew && $production->isAwaitingRelease()) {
                $release->notifyOffice($production);
            }
            $result = $push->pushProduction($production);
            if ($keepOnWebsite !== $production->isContentOnWebsite()) {
                $production->setContentOnWebsite($keepOnWebsite);
                $em->flush();
            }
            if ($result['status'] === 'error') {
                $this->addFlash('warning', 'Gespeichert, aber die Übertragung an die Website ist fehlgeschlagen: ' . ($result['message'] ?? ''));
            } else {
                $this->addFlash('success', match (true) {
                    $production->isAwaitingRelease() => 'Produktion gespeichert. Sie geht an die Website, sobald das BRUX-Büro sie freigegeben hat.',
                    $production->isTentative() => 'Produktion gespeichert. Vielleicht: sie geht erst an die Website, wenn sie fix ist.',
                    default => 'Produktion gespeichert.',
                });
            }

            // created from the calendar: continue with the first performance on that day
            $start = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $request->query->getString('vorstellung'));
            if ($start !== false && $page->canAddPerformance($production)) {
                return $this->redirectToRoute('app_production_show', ['id' => $production->getId(), 'monat' => $start->format('Y-m'), 'panel' => 'pe-new', 'production' => $production->getId(), 'start' => $start->format('Y-m-d\TH:i')], 303);
            }

            return $this->afterSave($request, $access->currentGroup() !== null ? 'app_group' : 'app_production_index', [], 'app_production_show', $production->getId());
        }

        $performances = $production->getEvents()->toArray();
        usort($performances, static fn ($a, $b) => [$a->getDate(), $a->getTimeFrom()] <=> [$b->getDate(), $b->getTimeFrom()]);

        // month calendar: requested month, else the month of the next (or last) performance
        $month = \DateTimeImmutable::createFromFormat('!Y-m', $request->query->getString('monat')) ?: null;
        if ($month === null) {
            $today = new \DateTimeImmutable('today');
            $upcoming = array_values(array_filter($performances, static fn ($p) => $p->getDate() !== null && $p->getDate() >= $today));
            $reference = $upcoming[0] ?? (end($performances) ?: null);
            $month = $reference?->getDate() !== null ? \DateTimeImmutable::createFromInterface($reference->getDate()) : $today;
        }
        $month = $month->modify('first day of this month')->setTime(0, 0);

        // a performance of this production opens in the side panel of this page
        $panel = $production->getId() !== null ? $this->productionPanel($production, $request, $page) : null;

        return $this->render('production/show.html.twig', [
            'production' => $production,
            'form' => $form,
            'performances' => $performances,
            'today' => new \DateTimeImmutable('today'),
            'cal' => $production->getId() !== null ? $calendar->buildForProduction($production, $month) : null,
            'month' => $month,
            'can_add_performance' => $production->getId() !== null && $page->canAddPerformance($production),
            'panel' => $panel,
            'query' => CalendarQuery::fromRequest(new Request(['date' => ($panel['performance'] ?? null)?->getDate()?->format('Y-m-d') ?? $month->format('Y-m-d')]), $month),
            'return_url' => $request->getRequestUri(),
            'can_create_performances' => $ownership->canCreatePerformances(),
            'now' => new \DateTimeImmutable(),
            'schedule' => $production->getId() !== null ? $schedule->entries($production) : [],
            'schedule_recipients' => $production->getId() !== null ? $schedule->recipients($production) : [],
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/loeschen', name: 'app_production_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Production $production, Request $request, EntityManagerInterface $em, WordPressPushService $push): Response
    {
        if (!$this->isCsrfTokenValid('delete-production-' . $production->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        // otherwise the next import would bring it back
        $result = $push->deleteProduction($production);
        if ($result['status'] === 'error') {
            $this->addFlash('danger', 'Nicht gelöscht, die Website hat abgelehnt: ' . ($result['message'] ?? ''));

            return $this->redirectToRoute('app_production_show', ['id' => $production->getId()], 303);
        }

        return $this->deleteEntity($request, $em, $production, 'delete-production-' . $production->getId(), 'app_production_index', 'Produktion');
    }

    /** Gives the ticked performances productions of their own, as drafts (see ProductionSplitter). */
    #[Route('/{id}/aufteilen', name: 'app_production_split', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function split(Production $production, Request $request, FieldOwnership $ownership, ProductionSplitter $splitter, CalendarPage $page): Response
    {
        if (!$this->isCsrfTokenValid('split-production-' . $production->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $ids = array_map('intval', $request->request->all('performances'));
        $performances = array_values(array_filter(
            $production->getEvents()->toArray(),
            static fn ($performance) => \in_array($performance->getId(), $ids, true),
        ));
        if ($performances === []) {
            $this->addFlash('warning', 'Keine Vorstellung ausgewählt.');

            return $this->redirectToRoute('app_production_show', ['id' => $production->getId()], 303);
        }
        foreach ($performances as $performance) {
            if ($ownership->isLocked($performance, 'date')) {
                throw $this->createAccessDeniedException('Vorstellungen dieser Produktion werden in WordPress verwaltet.');
            }
        }

        $result = $splitter->split($production, $performances);
        if ($result['created'] !== []) {
            $titles = array_map(static fn (Production $copy) => '„' . $copy->getTitle() . '“', $result['created']);
            $this->addFlash('success', \count($titles) . ' eigene Produktion' . (\count($titles) === 1 ? '' : 'en') . ' als Entwurf angelegt: ' . implode(', ', $titles) . '. Unter Produktionen findest du sie zum Bearbeiten.');
        }
        foreach ($result['warnings'] as $warning) {
            $this->addFlash('warning', $warning);
        }
        if ($result['stopped'] !== null) {
            $this->addFlash('danger', 'Aufteilen angehalten. ' . $result['stopped']);
        }

        // from the calendar: back there, with the performance's panel open again
        $return = (string) parse_url($request->request->getString('_return'), \PHP_URL_PATH);
        if ($return !== '' && !str_starts_with($return, '/produktionen')) {
            return $this->redirect($page->returnUrl($request, ['panel' => 'pe-' . $performances[0]->getId()]), 303);
        }

        // one new production: straight to it, to give it its own title and text
        $target = \count($result['created']) === 1 && $result['stopped'] === null ? $result['created'][0] : $production;

        return $this->redirectToRoute('app_production_show', ['id' => $target->getId()], 303);
    }

    /** Only one contact person can be the main contact; the last one ticked wins. */
    private function keepSingleMainContact(Production $production): void
    {
        $main = null;
        foreach ($production->getContactPersons() as $person) {
            if ($person->isHauptansprechperson()) {
                $main?->setHauptansprechperson(false);
                $main = $person;
            }
        }
    }

    /**
     * Stores an uploaded production image and returns its absolute URL, so the
     * website can load it once this system pushes the production.
     */
    private function storeImage(UploadedFile $image, Request $request, SluggerInterface $slugger): string
    {
        $name = $slugger->slug(pathinfo($image->getClientOriginalName(), \PATHINFO_FILENAME))->lower()
            . '-' . uniqid() . '.' . ($image->guessExtension() ?: 'jpg');
        $image->move($this->getParameter('production_images_dir'), $name);

        return $request->getSchemeAndHttpHost() . '/uploads/productions/' . $name;
    }

    /**
     * @return array<string, mixed>|null
     */
    /**
     * A performance or production appointment of this production, opened in the side panel of
     * this page (production groups work only here, not in the office calendar).
     */
    private function productionPanel(Production $production, Request $request, CalendarPage $page): ?array
    {
        $id = $request->query->getString('panel');
        if (!preg_match('/^(pe|a)-(\d+|new)$/', $id)) {
            return null;
        }
        $panel = $page->panel($id, $request);
        if (str_ends_with($id, '-new')) {
            return $panel;
        }

        return ($panel['performance'] ?? $panel['appointment'] ?? null)?->getProduction() === $production ? $panel : null;
    }
}
