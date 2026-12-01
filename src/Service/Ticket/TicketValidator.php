<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Enum\TicketStatus;
use App\Repository\TicketRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Door control (UC12, BR-14): a ticket opens the door once, only for its own performance, around its time.
 *
 * The ticket row is locked while it is checked, so two scanners reading the same (copied) ticket at the
 * same instant cannot both accept it.
 */
final class TicketValidator
{
    /** Doors open this many minutes before the show; latecomers are accepted until it ends. */
    public const DOORS_OPEN_MINUTES = 120;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TicketRepository $tickets,
        private readonly ClockInterface $clock,
    ) {
    }

    public function validate(string $code): ValidationResult
    {
        $code = trim($code);
        if (!Uuid::isValid($code)) {
            return ValidationResult::refused('Code illisible. Scannez à nouveau ou saisissez le code imprimé sous le QR code.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $ticket = $this->tickets->findOneBy(['code' => Uuid::fromString($code)]);
            if (null === $ticket) {
                $connection->commit();

                return ValidationResult::refused('Billet inconnu.');
            }
            $this->entityManager->refresh($ticket, LockMode::PESSIMISTIC_WRITE);

            $now = $this->clock->now();
            $performance = $ticket->getPerformance();
            $result = match (true) {
                TicketStatus::Used === $ticket->getStatus() => ValidationResult::refused(\sprintf('Billet déjà utilisé le %s.', $ticket->getScannedAt()?->format('d/m à H:i')), $ticket),
                TicketStatus::Valid !== $ticket->getStatus() => ValidationResult::refused('Billet annulé et remboursé.', $ticket),
                $now < $performance->getStartsAt()->modify(\sprintf('-%d minutes', self::DOORS_OPEN_MINUTES)) => ValidationResult::refused('Ce billet est pour une autre date : '.$performance, $ticket),
                $now > $performance->getEndsAt() => ValidationResult::refused('Représentation terminée.', $ticket),
                default => null,
            };

            if (null === $result) {
                $ticket->markUsed($now);
                $this->entityManager->flush();
                $result = ValidationResult::accepted($ticket);
            }
            $connection->commit();

            return $result;
        } catch (Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
