<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TicketRepository;

final class TicketWorkflowService
{
    private TicketRepository $ticketRepository;
    private TicketAiService $aiService;
    private DuplicateDetector $duplicateDetector;

    public function __construct(
        ?TicketRepository $ticketRepository = null,
        ?TicketAiService $aiService = null,
        ?DuplicateDetector $duplicateDetector = null
    ) {
        $this->ticketRepository = $ticketRepository ?? new TicketRepository();
        $this->aiService = $aiService ?? new TicketAiService();
        $this->duplicateDetector = $duplicateDetector ?? new DuplicateDetector();
    }

    /**
     * @param array<string, string> $input
     * @return array<string, mixed>
     */
    public function process(array $input): array
    {
        $subject = trim($input['subject'] ?? '');
        $description = trim($input['description'] ?? '');

        $analysis = $this->aiService->analyze($input);

        $normalizedHash = $this->duplicateDetector->buildHash($subject, $description);
        $recentCandidates = $this->ticketRepository->findRecentCandidates(180);
        $duplicateMeta = $this->duplicateDetector->detect($subject, $description, $normalizedHash, $recentCandidates);

        $status = $duplicateMeta['duplicate_of'] !== null ? 'duplicate' : 'new';
        $suggestedResponse = $analysis['suggested_response'];

        if ($duplicateMeta['duplicate_of'] !== null) {
            $suggestedResponse .= "\n\nNote: This appears to duplicate ticket #" . $duplicateMeta['duplicate_of'] . '.';
        }

        $rawText = "Subject: {$subject}\n\nDescription:\n{$description}";

        $ticketId = $this->ticketRepository->create([
            'requester_name' => trim($input['requester_name'] ?? ''),
            'requester_email' => trim($input['requester_email'] ?? ''),
            'subject' => $subject,
            'description' => $description,
            'raw_text' => $rawText,
            'normalized_hash' => $normalizedHash,
            'category' => $analysis['category'],
            'severity' => $analysis['severity'],
            'routing_team' => $analysis['routing_team'],
            'suggested_response' => $suggestedResponse,
            'extracted_fields' => $analysis['extracted_fields'],
            'missing_fields' => $analysis['missing_fields'],
            'quality_score' => $analysis['quality_score'],
            'duplicate_of' => $duplicateMeta['duplicate_of'],
            'duplicate_score' => $duplicateMeta['duplicate_score'],
            'status' => $status,
        ]);

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new \RuntimeException('Unable to load ticket after creation.');
        }

        return $ticket;
    }
}

