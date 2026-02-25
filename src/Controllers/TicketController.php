<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\View;
use App\Repositories\TicketRepository;
use App\Services\TicketWorkflowService;

final class TicketController
{
    private TicketWorkflowService $workflowService;
    private TicketRepository $ticketRepository;

    public function __construct(
        ?TicketWorkflowService $workflowService = null,
        ?TicketRepository $ticketRepository = null
    ) {
        $this->workflowService = $workflowService ?? new TicketWorkflowService();
        $this->ticketRepository = $ticketRepository ?? new TicketRepository();
    }

    public function store(): void
    {
        $payload = [
            'requester_name' => trim((string) ($_POST['requester_name'] ?? '')),
            'requester_email' => trim((string) ($_POST['requester_email'] ?? '')),
            'subject' => trim((string) ($_POST['subject'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
        ];

        if ($payload['subject'] === '' || $payload['description'] === '') {
            Flash::set('error', 'Subject and description are required.');
            Flash::set('old', $payload);
            $this->redirect('/');
        }

        $ticket = $this->workflowService->process($payload);
        Flash::set('success', 'Ticket #' . $ticket['id'] . ' was processed with AI workflow and routed.');
        $this->redirect('/tickets/' . $ticket['id']);
    }

    public function show(string $id): void
    {
        if (!ctype_digit($id)) {
            $this->notFound();
        }

        $ticket = $this->ticketRepository->findById((int) $id);
        if ($ticket === null) {
            $this->notFound();
        }

        View::render('ticket_detail', [
            'ticket' => $ticket,
            'success' => Flash::get('success'),
        ]);
    }

    private function redirect(string $path): never
    {
        $basePath = View::basePath();
        header('Location: ' . ($basePath !== '' ? $basePath : '') . $path);
        exit;
    }

    private function notFound(): never
    {
        http_response_code(404);
        echo '404 Ticket Not Found';
        exit;
    }
}

