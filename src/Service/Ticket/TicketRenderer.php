<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Enum\TicketStatus;
use DomainException;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Twig\Environment;

/**
 * Renders the valid tickets of an order as one PDF, one ticket per page, each with a QR code (FR-41, FR-42).
 *
 * The QR code holds only the ticket's random UUID (FR-40): nothing personal, and nothing guessable.
 * SVG QR codes need no GD extension; remote resources are disabled so a template can never fetch a URL.
 */
final class TicketRenderer
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function renderOrder(Order $order): string
    {
        $tickets = array_values($order->getTickets()->filter(static fn (Ticket $t): bool => TicketStatus::Valid === $t->getStatus())->toArray());
        if ([] === $tickets) {
            throw new DomainException('This order has no valid ticket to print.');
        }

        $html = $this->twig->render('tickets/pdf.html.twig', [
            'order' => $order,
            'tickets' => array_map(fn (Ticket $t): array => ['ticket' => $t, 'qr' => $this->qrCode($t)], $tickets),
        ]);

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans'); // ships with dompdf and covers French accents

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A5', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Data URI of the QR code SVG for one ticket. */
    public function qrCode(Ticket $ticket): string
    {
        $qrCode = new QrCode(
            data: $ticket->getCode()->toRfc4122(),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 220,
            margin: 8,
        );

        return (new SvgWriter())->write($qrCode)->getDataUri();
    }
}
