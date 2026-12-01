<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Channel;
use App\Repository\TariffTypeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * A pricing category (full, reduced, group, invitation) and who may use it, where (FR-20, BR-08, BR-09).
 */
#[ORM\Entity(repositoryClass: TariffTypeRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_tariff_code', columns: ['code'])]
class TariffType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    private string $code;

    #[ORM\Column(length: 100)]
    private string $label;

    /** @var list<string> Channel values */
    #[ORM\Column(type: Types::JSON)]
    private array $channels;

    /** @var list<string> Roles allowed to sell or buy at this tariff */
    #[ORM\Column(type: Types::JSON)]
    private array $allowedRoles;

    /** Minimum number of tickets in the same order (10 for the group tariff). */
    #[ORM\Column]
    private int $minQuantity;

    /**
     * @param list<Channel> $channels
     * @param list<string>  $allowedRoles
     */
    public function __construct(string $code, string $label, array $channels, array $allowedRoles, int $minQuantity = 1)
    {
        if ([] === $channels) {
            throw new InvalidArgumentException('A tariff must be available on at least one channel.');
        }
        if ([] === $allowedRoles) {
            throw new InvalidArgumentException('A tariff must be allowed for at least one role.');
        }
        if ($minQuantity < 1) {
            throw new InvalidArgumentException('The minimum quantity is at least 1.');
        }

        $this->code = strtoupper($code);
        $this->label = $label;
        $this->channels = array_values(array_unique(array_map(static fn (Channel $c): string => $c->value, $channels)));
        $this->allowedRoles = array_values(array_unique($allowedRoles));
        $this->minQuantity = $minQuantity;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @return list<Channel>
     */
    public function getChannels(): array
    {
        return array_map(static fn (string $c): Channel => Channel::from($c), $this->channels);
    }

    /**
     * @return list<string>
     */
    public function getAllowedRoles(): array
    {
        return $this->allowedRoles;
    }

    public function getMinQuantity(): int
    {
        return $this->minQuantity;
    }

    public function isAvailableOn(Channel $channel): bool
    {
        return \in_array($channel->value, $this->channels, true);
    }

    /**
     * @param list<string> $roles the effective (already expanded) roles of the user
     */
    public function isAllowedFor(array $roles): bool
    {
        return [] !== array_intersect($this->allowedRoles, $roles);
    }

    public function __toString(): string
    {
        return $this->label;
    }
}
