<?php

namespace App\Tests\Unit;

use App\Entity\Appointment;
use App\Entity\Production;
use App\Entity\ProductionEvent;
use App\Entity\ProductionFile;
use App\Entity\User;
use App\Enum\AppointmentTypeEnum;
use App\EventListener\ProductionGroupGuard;
use App\Security\ProductionAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class ProductionGroupTest extends TestCase
{
    public function testGroupAccountIsNoStaff(): void
    {
        $group = (new User())->setRoles(['ROLE_PRODUCTION']);
        self::assertTrue($group->isProductionGroup());
        self::assertTrue($group->isRestricted());
        self::assertFalse($group->isReadOnly(), 'it edits its own productions');
        self::assertSame(['ROLE_PRODUCTION'], $group->getRoles(), 'no ROLE_USER, so the office pages stay closed');
        self::assertSame('app_group', $group->getHomeRoute());
    }

    public function testGroupEditsOnlyItsOwnProductions(): void
    {
        [$access, $group] = $this->access();
        $own = (new Production())->setOwner($group);
        $foreign = (new Production())->setOwner((new User())->setRoles(['ROLE_PRODUCTION']));
        $office = new Production();

        self::assertTrue($access->canEditProduction($own, $group));
        self::assertFalse($access->canEditProduction($foreign, $group));
        self::assertFalse($access->canEditProduction($office, $group));
        self::assertFalse($access->canEditProduction(null, $group));

        $performance = (new ProductionEvent())->setProduction($own);
        self::assertTrue($access->canEditPerformance($performance, $group));
        self::assertFalse($access->canEditPerformance((new ProductionEvent())->setProduction($office), $group));
    }

    public function testGroupEditsProductionAppointmentsButNoStaffing(): void
    {
        [$access, $group] = $this->access();
        $own = (new Production())->setOwner($group);

        $rehearsal = (new Appointment())->setType(AppointmentTypeEnum::PRODUCTION)->setProduction($own);
        self::assertTrue($access->canEditAppointment($rehearsal, $group));

        $staffing = (new Appointment())->setType(AppointmentTypeEnum::PRODUCTION)->setProduction($own)->setProductionEvent(new ProductionEvent());
        self::assertFalse($access->canEditAppointment($staffing, $group), "a performance's staffing stays with the office");

        $cleaning = (new Appointment())->setType(AppointmentTypeEnum::CLEANING)->setProduction($own);
        self::assertFalse($access->canEditAppointment($cleaning, $group));
    }

    public function testGuardClosesEverythingNotListed(): void
    {
        [$access, $group] = $this->access();
        $own = (new Production())->setOwner($group);
        $foreign = new Production();

        self::assertTrue(ProductionGroupGuard::allows($access, $group, 'app_group', []));
        self::assertTrue(ProductionGroupGuard::allows($access, $group, 'app_production_new', []));
        self::assertTrue(ProductionGroupGuard::allows($access, $group, 'app_production_show', [$own]));
        self::assertFalse(ProductionGroupGuard::allows($access, $group, 'app_production_show', [$foreign]));
        self::assertFalse(ProductionGroupGuard::allows($access, $group, 'app_production_show', []), 'no production to check: closed');

        foreach (['app_calendar', 'app_production_index', 'app_production_delete', 'app_production_release', 'app_performance_staffing', 'app_performance_move', 'app_open_call', 'app_contact_index', 'app_key_index', 'app_settings', 'app_todo_create', 'app_cleaning_report'] as $route) {
            self::assertFalse(ProductionGroupGuard::allows($access, $group, $route, [$own]), $route);
        }

        $file = (new ProductionFile())->setProduction($own);
        self::assertTrue(ProductionGroupGuard::allows($access, $group, 'app_production_file_download', [$file]));
        self::assertFalse(ProductionGroupGuard::allows($access, $group, 'app_production_file_download', [(new ProductionFile())->setProduction($foreign)]));

        $foreignPerformance = (new ProductionEvent())->setProduction($foreign);
        self::assertFalse(ProductionGroupGuard::allows($access, $group, 'app_performance_update', [$foreignPerformance]));
        self::assertFalse(ProductionGroupGuard::allows($access, $group, 'app_performance_delete', [$foreignPerformance]));
    }

    /** @return array{ProductionAccess, User} */
    private function access(): array
    {
        $group = (new User())->setRoles(['ROLE_PRODUCTION']);
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($group);
        $security->method('isGranted')->willReturn(false);

        return [new ProductionAccess($security), $group];
    }
}
