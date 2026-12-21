<?php

namespace App\Entity;

use App\Repository\ProductionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProductionRepository::class)]
class Production extends Base
{
    use WordPressSyncTrait;

    public const GRANDSTAND_LABELS = [
        'with_grandstand' => 'mit Tribüne',
        'without_grandstand' => 'ohne Tribüne',
        'stage' => 'Bühne',
    ];

    /** Publication state of the production's page on the website (WordPress post_status). */
    public const WEBSITE_STATUS_LABELS = [
        'publish' => 'veröffentlicht',
        'draft' => 'Entwurf',
    ];

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $externalId = null;

    /** The production group account that entered it (role "Produktion"); null for the office's own. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $owner = null;

    /** Entered by a production group and not yet released by the office: stays off the website. */
    #[ORM\Column(options: ['default' => false])]
    private bool $awaitingRelease = false;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $permalink = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $postThumbnailUrl = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $contentHtml = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $excerptHtml = null;

    // sections of the website post, see WebsiteContent
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subtitle = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $generalInfo = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $shortDescription = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $pressQuotes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $credits = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $additionalInfo = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $needsLightingTechnician = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $needsSoundTechnician = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $needsSetupTechnician = false;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $grandstand = null;

    /** When the group is in the house (rehearsals, setup, run), shown in the calendar on demand. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $stayFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $stayUntil = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Room $stayRoom = null;

    #[ORM\Column(length: 20, options: ['default' => 'draft'])]
    private string $websiteStatus = 'draft';

    /**
     * The texts are edited in the WordPress editor: they are no longer sent there, but taken
     * from there on import, so videos, galleries and formatting made there survive.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $contentOnWebsite = false;

    /** Notes only the administrators (the management) see, e.g. a special deal on the fee. Never sent anywhere. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $leadershipNotes = null;

    /** Who saved the management notes when, e.g. "27.11.2026 14:03 · Lukas Ladner". */
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $leadershipNotesSaved = null;

    /** Notes for the house technicians, kept here only (never sent to the website). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $techNotesRoom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $techNotesLight = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $techNotesSound = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $techNotesOther = null;

    /** @var Collection<int, ProductionFile> */
    #[ORM\OneToMany(targetEntity: ProductionFile::class, mappedBy: 'production', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $files;

    /** Only pencilled in: its dates are held, but nothing goes to the website while it is set. */
    #[ORM\Column(options: ['default' => false])]
    private bool $tentative = false;

    #[ORM\OneToMany(targetEntity: ProductionTechnician::class, mappedBy: 'production', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $technicians;

    #[ORM\OneToMany(targetEntity: ProductionContactPerson::class, mappedBy: 'production', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $contactPersons;

    #[ORM\OneToMany(targetEntity: ProductionEvent::class, mappedBy: 'production', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $events;

    #[ORM\ManyToMany(targetEntity: ProductionCategory::class)]
    #[ORM\JoinTable(name: 'production_production_category')]
    private Collection $categories;

    #[ORM\OneToMany(targetEntity: ProductionPrice::class, mappedBy: 'production', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $priceList;

    public function __construct()
    {
        $this->files = new ArrayCollection();
        $this->technicians = new ArrayCollection();
        $this->contactPersons = new ArrayCollection();
        $this->events = new ArrayCollection();
        $this->categories = new ArrayCollection();
        $this->priceList = new ArrayCollection();
    }

    public function getExternalId(): ?int
    {
        return $this->externalId;
    }

    public function setExternalId(?int $externalId): static
    {
        $this->externalId = $externalId;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getPermalink(): ?string
    {
        return $this->permalink;
    }

    public function setPermalink(?string $permalink): static
    {
        $this->permalink = $permalink;

        return $this;
    }

    public function getPostThumbnailUrl(): ?string
    {
        return $this->postThumbnailUrl;
    }

    public function setPostThumbnailUrl(?string $postThumbnailUrl): static
    {
        $this->postThumbnailUrl = $postThumbnailUrl;

        return $this;
    }

    public function getContentHtml(): ?string
    {
        return $this->contentHtml;
    }

    public function setContentHtml(?string $contentHtml): static
    {
        $this->contentHtml = $contentHtml;

        return $this;
    }

    public function getExcerptHtml(): ?string
    {
        return $this->excerptHtml;
    }

    public function setExcerptHtml(?string $excerptHtml): static
    {
        $this->excerptHtml = $excerptHtml;

        return $this;
    }

    public function isNeedsLightingTechnician(): bool
    {
        return $this->needsLightingTechnician;
    }

    public function setNeedsLightingTechnician(bool $needsLightingTechnician): static
    {
        $this->needsLightingTechnician = $needsLightingTechnician;

        return $this;
    }

    public function isNeedsSoundTechnician(): bool
    {
        return $this->needsSoundTechnician;
    }

    public function setNeedsSoundTechnician(bool $needsSoundTechnician): static
    {
        $this->needsSoundTechnician = $needsSoundTechnician;

        return $this;
    }

    public function isNeedsSetupTechnician(): bool
    {
        return $this->needsSetupTechnician;
    }

    public function setNeedsSetupTechnician(bool $needsSetupTechnician): static
    {
        $this->needsSetupTechnician = $needsSetupTechnician;

        return $this;
    }

    public function getGrandstand(): ?string
    {
        return $this->grandstand;
    }

    public function setGrandstand(?string $grandstand): static
    {
        $this->grandstand = $grandstand;

        return $this;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function setSubtitle(?string $subtitle): static
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function getGeneralInfo(): ?string
    {
        return $this->generalInfo;
    }

    public function setGeneralInfo(?string $generalInfo): static
    {
        $this->generalInfo = $generalInfo;

        return $this;
    }

    public function getIntro(): ?string
    {
        return $this->intro;
    }

    public function setIntro(?string $intro): static
    {
        $this->intro = $intro;

        return $this;
    }

    public function getShortDescription(): ?string
    {
        return $this->shortDescription;
    }

    public function setShortDescription(?string $shortDescription): static
    {
        $this->shortDescription = $shortDescription;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPressQuotes(): ?string
    {
        return $this->pressQuotes;
    }

    public function setPressQuotes(?string $pressQuotes): static
    {
        $this->pressQuotes = $pressQuotes;

        return $this;
    }

    public function getCredits(): ?string
    {
        return $this->credits;
    }

    public function setCredits(?string $credits): static
    {
        $this->credits = $credits;

        return $this;
    }

    public function getAdditionalInfo(): ?string
    {
        return $this->additionalInfo;
    }

    public function setAdditionalInfo(?string $additionalInfo): static
    {
        $this->additionalInfo = $additionalInfo;

        return $this;
    }

    /**
     * @return Collection<int, ProductionCategory>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }

    public function addCategory(ProductionCategory $category): static
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
        }

        return $this;
    }

    public function removeCategory(ProductionCategory $category): static
    {
        $this->categories->removeElement($category);

        return $this;
    }

    /** The first category with a colour, for the calendar. */
    public function getCalendarColor(): ?string
    {
        foreach ($this->categories as $category) {
            if ($category->getColor() !== null) {
                return $category->getColor();
            }
        }

        return null;
    }

    /** The event series this production belongs to: its categories shown in the calendar, by name. */
    public function getCalendarSeries(): ?string
    {
        $names = [];
        foreach ($this->categories as $category) {
            // a title that already starts with the series ("VORBRENNER: …") needs no prefix
            if ($category->isShownInCalendar() && $category->getName() !== null
                && mb_stripos(trim((string) $this->title), $category->getName()) !== 0) {
                $names[] = $category->getName();
            }
        }
        sort($names, \SORT_NATURAL | \SORT_FLAG_CASE);

        return $names !== [] ? implode(', ', $names) : null;
    }

    public function getStayFrom(): ?\DateTimeImmutable
    {
        return $this->stayFrom;
    }

    public function setStayFrom(?\DateTimeImmutable $stayFrom): static
    {
        $this->stayFrom = $stayFrom;

        return $this;
    }

    public function getStayUntil(): ?\DateTimeImmutable
    {
        return $this->stayUntil;
    }

    public function setStayUntil(?\DateTimeImmutable $stayUntil): static
    {
        $this->stayUntil = $stayUntil;

        return $this;
    }

    public function getStayRoom(): ?Room
    {
        return $this->stayRoom;
    }

    public function setStayRoom(?Room $stayRoom): static
    {
        $this->stayRoom = $stayRoom;

        return $this;
    }

    public function getWebsiteStatus(): string
    {
        return $this->websiteStatus;
    }

    public function setWebsiteStatus(string $websiteStatus): static
    {
        $this->websiteStatus = $websiteStatus;

        return $this;
    }

    public function isContentOnWebsite(): bool
    {
        return $this->contentOnWebsite;
    }

    public function setContentOnWebsite(bool $contentOnWebsite): static
    {
        $this->contentOnWebsite = $contentOnWebsite;

        return $this;
    }

    public function getLeadershipNotes(): ?string
    {
        return $this->leadershipNotes;
    }

    public function getLeadershipNotesSaved(): ?string
    {
        return $this->leadershipNotesSaved;
    }

    public function setLeadershipNotes(?string $notes, ?string $saved): static
    {
        $this->leadershipNotes = $notes !== null && trim($notes) !== '' ? $notes : null;
        $this->leadershipNotesSaved = $saved;

        return $this;
    }

    public function getTechNotesRoom(): ?string
    {
        return $this->techNotesRoom;
    }

    public function setTechNotesRoom(?string $notes): static
    {
        $this->techNotesRoom = $notes;

        return $this;
    }

    public function getTechNotesLight(): ?string
    {
        return $this->techNotesLight;
    }

    public function setTechNotesLight(?string $notes): static
    {
        $this->techNotesLight = $notes;

        return $this;
    }

    public function getTechNotesSound(): ?string
    {
        return $this->techNotesSound;
    }

    public function setTechNotesSound(?string $notes): static
    {
        $this->techNotesSound = $notes;

        return $this;
    }

    public function getTechNotesOther(): ?string
    {
        return $this->techNotesOther;
    }

    public function setTechNotesOther(?string $notes): static
    {
        $this->techNotesOther = $notes;

        return $this;
    }

    /**
     * Filled technician notes by heading, for display.
     *
     * @return array<string, string>
     */
    public function getTechNotes(): array
    {
        return array_filter([
            'Raumgestaltung' => trim((string) $this->techNotesRoom),
            'Lichtsetup' => trim((string) $this->techNotesLight),
            'Ton' => trim((string) $this->techNotesSound),
            'Weiteres' => trim((string) $this->techNotesOther),
        ], static fn (string $note) => $note !== '');
    }

    /**
     * @return Collection<int, ProductionFile>
     */
    public function getFiles(): Collection
    {
        return $this->files;
    }

    /**
     * Whether a performance is a premiere: the ones marked as such (here or as a category on
     * the website), else the first public one that is not cancelled (a closed school
     * performance before it is no premiere).
     */
    public function isPremiere(ProductionEvent $performance): bool
    {
        $marked = [];
        $first = null;
        foreach ($this->events as $event) {
            $isMarked = $event->isPremiere();
            foreach ($event->getCategories() as $category) {
                $isMarked = $isMarked || str_contains((string) $category->getSlug(), 'premiere');
            }
            if ($isMarked) {
                $marked[] = $event;
            }
            if (!$event->isCancelled() && !$event->isClosed() && $event->getStartsAt() !== null && ($first === null || $event->getStartsAt() < $first->getStartsAt())) {
                $first = $event;
            }
        }

        return $marked !== [] ? \in_array($performance, $marked, true) : $performance === $first;
    }

    public function isTentative(): bool
    {
        return $this->tentative;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->owner !== null && $this->owner === $user;
    }

    public function isAwaitingRelease(): bool
    {
        return $this->awaitingRelease;
    }

    public function setAwaitingRelease(bool $awaitingRelease): static
    {
        $this->awaitingRelease = $awaitingRelease;

        return $this;
    }

    public function setTentative(bool $tentative): static
    {
        $this->tentative = $tentative;

        return $this;
    }

    /**
     * @return Collection<int, ProductionTechnician>
     */
    public function getTechnicians(): Collection
    {
        return $this->technicians;
    }

    public function addTechnician(ProductionTechnician $technician): static
    {
        if (!$this->technicians->contains($technician)) {
            $this->technicians->add($technician);
            $technician->setProduction($this);
        }

        return $this;
    }

    public function removeTechnician(ProductionTechnician $technician): static
    {
        if ($this->technicians->removeElement($technician)) {
            if ($technician->getProduction() === $this) {
                $technician->setProduction(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ProductionEvent>
     */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    public function addEvent(ProductionEvent $event): static
    {
        if (!$this->events->contains($event)) {
            $this->events->add($event);
            $event->setProduction($this);
        }

        return $this;
    }

    public function removeEvent(ProductionEvent $event): static
    {
        if ($this->events->removeElement($event)) {
            if ($event->getProduction() === $this) {
                $event->setProduction(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ProductionContactPerson>
     */
    public function getContactPersons(): Collection
    {
        return $this->contactPersons;
    }

    public function addContactPerson(ProductionContactPerson $contactPerson): static
    {
        if (!$this->contactPersons->contains($contactPerson)) {
            $this->contactPersons->add($contactPerson);
            $contactPerson->setProduction($this);
        }

        return $this;
    }

    public function removeContactPerson(ProductionContactPerson $contactPerson): static
    {
        if ($this->contactPersons->removeElement($contactPerson)) {
            if ($contactPerson->getProduction() === $this) {
                $contactPerson->setProduction(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ProductionPrice>
     */
    public function getPriceList(): Collection
    {
        return $this->priceList;
    }

    public function addPriceList(ProductionPrice $priceList): static
    {
        if (!$this->priceList->contains($priceList)) {
            $this->priceList->add($priceList);
            $priceList->setProduction($this);
        }

        return $this;
    }

    public function removePriceList(ProductionPrice $priceList): static
    {
        if ($this->priceList->removeElement($priceList)) {
            if ($priceList->getProduction() === $this) {
                $priceList->setProduction(null);
            }
        }

        return $this;
    }

    /** Whether the production originates from the WordPress site. */
    public function isFromWordPress(): bool
    {
        return $this->externalId !== null;
    }

    /**
     * @return ProductionContactPerson|null the main contact person, if any
     */
    public function getMainContactPerson(): ?ProductionContactPerson
    {
        foreach ($this->contactPersons as $person) {
            if ($person->isHauptansprechperson()) {
                return $person;
            }
        }

        return null;
    }

    /** @return string[] labels of the technical requirements */
    public function getRequirementLabels(): array
    {
        $labels = [];
        if ($this->needsLightingTechnician) {
            $labels[] = 'Licht';
        }
        if ($this->needsSoundTechnician) {
            $labels[] = 'Ton';
        }
        if ($this->needsSetupTechnician) {
            $labels[] = 'Aufbau';
        }
        $grandstand = self::GRANDSTAND_LABELS[$this->grandstand] ?? null;
        if ($grandstand !== null) {
            $labels[] = $grandstand;
        }

        return $labels;
    }

    public function getDisplayName(): string
    {
        return $this->title ?? '';
    }

    /**
     * A new production with this one's texts, image, categories, prices, technicians and
     * contact persons, but no performances, files or link to a WordPress post: it goes to
     * the website as a draft once pushed. Held-back and group-owned stay so.
     *
     * @return array{0: self, 1: \SplObjectStorage<ProductionContactPerson, ProductionContactPerson>} the copy and its contact persons by original
     */
    public function copyAsDraft(): array
    {
        $copy = clone $this;
        $copy->id = null;
        $copy->createdAt = null;
        $copy->updatedAt = null;
        $copy->externalId = null;
        $copy->permalink = null;
        $copy->websiteStatus = 'draft';
        $copy->contentOnWebsite = false;
        $copy->syncedAt = null;
        $copy->lastPushAt = null;
        $copy->lastPushError = null;
        $copy->files = new ArrayCollection();
        $copy->events = new ArrayCollection();
        $copy->categories = new ArrayCollection($this->categories->toArray());

        $copy->priceList = new ArrayCollection();
        foreach ($this->priceList as $price) {
            $copy->addPriceList((new ProductionPrice())
                ->setPriceIndex($price->getPriceIndex())
                ->setPriceLabel($price->getPriceLabel())
                ->setCategoryLabel($price->getCategoryLabel())
                ->setParentReserved($price->getParentReserved()));
        }

        $copy->technicians = new ArrayCollection();
        foreach ($this->technicians as $technician) {
            $copy->addTechnician((new ProductionTechnician())
                ->setName((string) $technician->getName())
                ->setEmail($technician->getEmail())
                ->setPhone($technician->getPhone()));
        }

        $copy->contactPersons = new ArrayCollection();
        $contacts = new \SplObjectStorage();
        foreach ($this->contactPersons as $person) {
            $twin = (new ProductionContactPerson())
                ->setName((string) $person->getName())
                ->setHauptansprechperson($person->isHauptansprechperson());
            $twin->setEmail($person->getEmail());
            $twin->setPhone($person->getPhone());
            $copy->addContactPerson($twin);
            $contacts[$person] = $twin;
        }

        return [$copy, $contacts];
    }

    public function __toString(): string
    {
        return $this->getDisplayName();
    }
}
