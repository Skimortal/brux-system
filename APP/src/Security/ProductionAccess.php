<?php

namespace App\Security;

use App\Entity\Appointment;
use App\Entity\Production;
use App\Entity\ProductionEvent;
use App\Entity\User;
use App\Enum\AppointmentTypeEnum;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * What a production group account (role "Produktion", e.g. Vorbrenner) may touch:
 * only the productions it entered itself, with their performances and production
 * appointments. Office accounts may touch everything.
 */
class ProductionAccess
{
    public function __construct(private readonly Security $security)
    {
    }

    /** The logged-in production group, or null for the office and everyone else. */
    public function currentGroup(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->isProductionGroup() ? $user : null;
    }

    public function canEditProduction(?Production $production, ?User $group = null): bool
    {
        $group ??= $this->currentGroup();
        if ($group === null) {
            return $this->security->isGranted('ROLE_USER');
        }

        return $production !== null && $production->isOwnedBy($group);
    }

    public function canEditPerformance(?ProductionEvent $performance, ?User $group = null): bool
    {
        return $performance !== null && $this->canEditProduction($performance->getProduction(), $group);
    }

    /** A group edits production appointments of its own productions, but not a performance's staffing appointment. */
    public function canEditAppointment(?Appointment $appointment, ?User $group = null): bool
    {
        $group ??= $this->currentGroup();
        if ($group === null) {
            return $this->security->isGranted('ROLE_USER');
        }

        return $appointment !== null
            && $appointment->getType() === AppointmentTypeEnum::PRODUCTION
            && $appointment->getProductionEvent() === null
            && $this->canEditProduction($appointment->getProduction(), $group);
    }
}
