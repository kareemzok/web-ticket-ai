<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\View;
use App\Repositories\TicketRepository;

final class HomeController
{
    private TicketRepository $ticketRepository;

    public function __construct(?TicketRepository $ticketRepository = null)
    {
        $this->ticketRepository = $ticketRepository ?? new TicketRepository();
    }

    public function index(): void
    {
        $tickets = $this->ticketRepository->findAll(100);

        View::render('home', [
            'tickets' => $tickets,
            'success' => Flash::get('success'),
            'error' => Flash::get('error'),
            'old' => Flash::get('old', []),
        ]);
    }
}

