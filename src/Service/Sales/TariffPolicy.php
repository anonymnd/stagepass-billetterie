<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use App\Exception\TariffNotAllowedException;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Who may use which tariff, where, and for how many tickets (BR-08, BR-09, FR-22).
 */
final class TariffPolicy
{
    public function __construct(private readonly RoleHierarchyInterface $roleHierarchy)
    {
    }

    /**
     * @param User $actor    the person making the sale: the customer online, the cashier at the box office
     * @param int  $quantity number of tickets at this tariff in the same order
     */
    public function assertAllowed(TariffType $tariff, Channel $channel, User $actor, int $quantity): void
    {
        if (!$tariff->isAvailableOn($channel)) {
            throw new TariffNotAllowedException(\sprintf('Le tarif « %s » n\'est pas proposé sur ce canal de vente.', $tariff->getLabel()));
        }

        $roles = $this->roleHierarchy->getReachableRoleNames($actor->getRoles());
        if (!$tariff->isAllowedFor($roles)) {
            throw new TariffNotAllowedException(\sprintf('Vous n\'êtes pas autorisé à vendre au tarif « %s ».', $tariff->getLabel()));
        }

        if ($quantity < $tariff->getMinQuantity()) {
            throw new TariffNotAllowedException(\sprintf('Le tarif « %s » demande au moins %d billets dans la même commande.', $tariff->getLabel(), $tariff->getMinQuantity()));
        }
    }

    public function isAllowed(TariffType $tariff, Channel $channel, User $actor): bool
    {
        return $tariff->isAvailableOn($channel)
            && $tariff->isAllowedFor($this->roleHierarchy->getReachableRoleNames($actor->getRoles()));
    }
}
