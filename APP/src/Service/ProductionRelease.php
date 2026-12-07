<?php

namespace App\Service;

use App\Entity\Production;
use App\Entity\User;
use App\Enum\EmailTemplateKey;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Productions entered by a production group wait for the office: it is told by mail,
 * and releasing one sends it, with its performances, to the website.
 */
class ProductionRelease
{
    private const FROM = 'no-reply@brux.at';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WordPressPushService $push,
        private readonly MailerInterface $mailer,
        private readonly MailTemplateRenderer $templates,
        private readonly AppSettings $settings,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** A new production of a group: held back, and the office gets a mail. */
    public function holdBack(Production $production, User $group): void
    {
        $production->setOwner($group)->setAwaitingRelease(true);
    }

    public function notifyOffice(Production $production): void
    {
        $office = trim($this->settings->officeEmail());
        if ($office === '') {
            return;
        }
        try {
            $rendered = $this->templates->render(EmailTemplateKey::PRODUCTION_RELEASE, 'de', [
                'production' => (string) $production->getTitle(),
                'group' => self::groupName($production->getOwner()),
                'url' => $this->urls->generate('app_production_show', ['id' => $production->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);
            $email = (new Email())
                ->from(new Address(self::FROM, 'BRUX Haussystem'))
                ->to($office)
                ->subject($rendered->subject)
                ->html($rendered->html);
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            // the production is saved either way; the office also sees it in the list
            $this->logger->error('Release request mail failed', ['production' => $production->getId(), 'exception' => $e]);
        }
    }

    /** @return array{status: string, message?: string} the website push of the production */
    public function release(Production $production): array
    {
        // releasing means: onto the website, published
        $production->setAwaitingRelease(false)->setWebsiteStatus('publish');
        $this->em->flush();

        return $this->push->pushProduction($production);
    }

    public static function groupName(?User $group): string
    {
        return $group !== null ? $group->getFullname() : 'Eine Gruppe';
    }
}
