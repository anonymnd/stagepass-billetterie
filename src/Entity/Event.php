<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EventCategory;
use App\Repository\EventRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An artistic production (concert, play, conference) that can be performed several times.
 */
#[ORM\Entity(repositoryClass: EventRepository::class)]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private string $title;

    #[ORM\Column(length: 20, enumType: EventCategory::class)]
    private EventCategory $category;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column]
    #[Assert\Positive]
    private int $durationMinutes;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(requireTld: true)]
    private ?string $posterUrl = null;

    /** @var Collection<int, Performance> */
    #[ORM\OneToMany(targetEntity: Performance::class, mappedBy: 'event', cascade: ['persist'])]
    #[ORM\OrderBy(['startsAt' => 'ASC'])]
    private Collection $performances;

    public function __construct(string $title, EventCategory $category, string $description, int $durationMinutes)
    {
        if ($durationMinutes < 1) {
            throw new InvalidArgumentException('An event lasts at least one minute.');
        }

        $this->title = $title;
        $this->category = $category;
        $this->description = $description;
        $this->durationMinutes = $durationMinutes;
        $this->performances = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getCategory(): EventCategory
    {
        return $this->category;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setCategory(EventCategory $category): void
    {
        $this->category = $category;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function setDurationMinutes(int $durationMinutes): void
    {
        if ($durationMinutes < 1) {
            throw new InvalidArgumentException('An event lasts at least one minute.');
        }
        $this->durationMinutes = $durationMinutes;
    }

    public function getPosterUrl(): ?string
    {
        return $this->posterUrl;
    }

    public function setPosterUrl(?string $posterUrl): void
    {
        $this->posterUrl = $posterUrl;
    }

    /**
     * Schedules a new performance of this event (FR-11).
     */
    public function schedule(
        SeatingLayout $layout,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $salesOpenAt,
        ?DateTimeImmutable $salesCloseAt = null,
    ): Performance {
        $performance = new Performance($this, $layout, $startsAt, $salesOpenAt, $salesCloseAt ?? $startsAt);
        $this->performances->add($performance);

        return $performance;
    }

    /**
     * @return Collection<int, Performance>
     */
    public function getPerformances(): Collection
    {
        return $this->performances;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
