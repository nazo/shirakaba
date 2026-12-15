<?php

namespace App\EventListener;

use App\Security\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Restricts tenant-owned entities to the authenticated user's tenant, after the firewall.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 5)]
final readonly class TenantFilterListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        $user = $this->security->getUser();
        if ($user instanceof User) {
            $this->entityManager->getFilters()->enable('tenant')->setParameter('tenant', $user->tenantId);
        }
    }
}
