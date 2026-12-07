<?php

namespace App\EventListener;

use App\Entity\Appointment;
use App\Entity\Production;
use App\Entity\ProductionEvent;
use App\Entity\ProductionFile;
use App\Entity\User;
use App\Security\ProductionAccess;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * A production group account (role "Produktion") reaches the same URLs as the office,
 * so this is the gate: every page is closed to it unless listed here, and the listed
 * ones only for its own productions. Unlisted means denied.
 */
final class ProductionGroupGuard
{
    /**
     * Pages a group may open. true: always (the forms there only offer its own
     * productions); 'production', 'performance', 'appointment', 'file': only when the
     * production behind that argument is its own.
     */
    public const ALLOWED = [
        'app_group' => true,
        'app_start' => true,
        'app_profile' => true,
        'app_production_new' => true,
        'app_production_show' => 'production',
        'app_production_schedule_pdf' => 'production',
        'app_production_schedule_send' => 'production',
        'app_production_file_upload' => 'production',
        'app_production_file_download' => 'file',
        'app_production_file_delete' => 'file',
        'app_performance_new' => true,
        'app_performance_update' => 'performance',
        'app_performance_contacts' => 'performance',
        'app_performance_reservations' => 'performance',
        'app_performance_delete' => 'performance',
        'app_appointment_create' => true,
        'app_appointment_update' => 'appointment',
        'app_appointment_duplicate' => 'appointment',
        'app_appointment_delete' => 'appointment',
    ];

    public function __construct(private readonly ProductionAccess $access)
    {
    }

    #[AsEventListener(event: KernelEvents::CONTROLLER_ARGUMENTS)]
    public function __invoke(ControllerArgumentsEvent $event): void
    {
        $group = $this->access->currentGroup();
        if ($group === null || !$event->isMainRequest()) {
            return;
        }
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!self::allows($this->access, $group, $route, $event->getArguments())) {
            throw new AccessDeniedException(sprintf('Route "%s" is not open to production groups.', $route));
        }
    }

    /** @param list<mixed> $arguments the controller's resolved arguments */
    public static function allows(ProductionAccess $access, User $group, string $route, array $arguments): bool
    {
        $rule = self::ALLOWED[$route] ?? false;
        if (\is_bool($rule)) {
            return $rule;
        }
        foreach ($arguments as $argument) {
            $ok = match (true) {
                $rule === 'production' && $argument instanceof Production => $access->canEditProduction($argument, $group),
                $rule === 'performance' && $argument instanceof ProductionEvent => $access->canEditPerformance($argument, $group),
                $rule === 'appointment' && $argument instanceof Appointment => $access->canEditAppointment($argument, $group),
                $rule === 'file' && $argument instanceof ProductionFile => $access->canEditProduction($argument->getProduction(), $group),
                default => null,
            };
            if ($ok !== null) {
                return $ok;
            }
        }

        // the argument to check was not there: closed
        return false;
    }
}
