<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\Channel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Object-level access to an order (specification 12.2: voters for object-level checks).
 *
 * - VIEW: the buyer, the cashier who sold it, or an administrator.
 * - PAY:  the buyer online, the selling cashier at the box office. Administrators do not pay for others.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const PAY = 'ORDER_PAY';

    public function __construct(private readonly AccessDecisionManagerInterface $decisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isBuyer = $subject->getCustomer() === $user;
        $isSeller = $subject->getSeller() === $user;

        return match ($attribute) {
            self::VIEW => $isBuyer || $isSeller || $this->decisionManager->decide($token, [User::ROLE_ADMIN]),
            self::PAY => Channel::Online === $subject->getChannel() ? $isBuyer : $isSeller,
            default => false,
        };
    }
}
