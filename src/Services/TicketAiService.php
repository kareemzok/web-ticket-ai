<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

final class TicketAiService
{
    private OpenAiTicketAnalyzer $openAiAnalyzer;

    public function __construct(?OpenAiTicketAnalyzer $openAiAnalyzer = null)
    {
        $this->openAiAnalyzer = $openAiAnalyzer ?? new OpenAiTicketAnalyzer();
    }

    /**
     * @param array<string, string> $input
     * @return array<string, mixed>
     */
    public function analyze(array $input): array
    {
        $subject = trim($input['subject'] ?? '');
        $description = trim($input['description'] ?? '');
        $requesterName = trim($input['requester_name'] ?? '');
        $requesterEmail = trim($input['requester_email'] ?? '');

        $text = trim($subject . "\n" . $description);

        $contextFields = [
            'requester_name' => $requesterName,
            'requester_email' => $requesterEmail,
        ];

        $heuristicFields = $this->extractFields($text, $contextFields);

        $openAiAnalysis = null;
        if ($this->shouldUseOpenAi()) {
            $openAiAnalysis = $this->openAiAnalyzer->analyze($input);
        }

        if (is_array($openAiAnalysis)) {
            $category = $this->normalizeCategory($openAiAnalysis['category'] ?? null, $text);
            $severity = $this->normalizeSeverity($openAiAnalysis['severity'] ?? null, $text, $category);
            $routingTeam = $this->routeTeam($category);

            $aiFields = $this->normalizeExtractedFields($openAiAnalysis['extracted_fields'] ?? null);
            $extractedFields = array_merge($heuristicFields, $aiFields);

            $requiredFields = $this->requiredFieldsForCategory($category);
            $missingFields = $this->normalizeMissingFields(
                $openAiAnalysis['missing_fields'] ?? null,
                $requiredFields,
                $extractedFields
            );

            $qualityScore = $this->normalizeQualityScore(
                $openAiAnalysis['quality_score'] ?? null,
                $description,
                $missingFields
            );

            $responseDraft = $this->normalizeSuggestedResponse(
                $openAiAnalysis['suggested_response'] ?? null,
                $requesterName,
                $category,
                $severity,
                $routingTeam,
                $missingFields
            );
        } else {
            $category = $this->detectCategory($text);
            $severity = $this->detectSeverity($text, $category);
            $routingTeam = $this->routeTeam($category);
            $extractedFields = $heuristicFields;
            $requiredFields = $this->requiredFieldsForCategory($category);
            $missingFields = $this->missingFields($requiredFields, $extractedFields);
            $qualityScore = $this->scoreQuality($description, $missingFields);
            $responseDraft = $this->buildResponseDraft(
                $requesterName,
                $category,
                $severity,
                $routingTeam,
                $missingFields
            );
        }

        return [
            'category' => $category,
            'severity' => $severity,
            'routing_team' => $routingTeam,
            'extracted_fields' => $extractedFields,
            'missing_fields' => $missingFields,
            'quality_score' => $qualityScore,
            'suggested_response' => $responseDraft,
        ];
    }

    private function shouldUseOpenAi(): bool
    {
        if (!Env::getBool('OPENAI_TICKET_ENABLED', false)) {
            return false;
        }

        return trim((string) Env::get('OPENAI_API_KEY', '')) !== '';
    }

    private function normalizeCategory(mixed $value, string $fallbackText): string
    {
        if (is_string($value)) {
            $normalized = trim($value);
            $allowed = [
                'Billing',
                'Access',
                'Bug',
                'Feature Request',
                'Infrastructure',
                'Security',
                'Account',
                'Other',
            ];
            foreach ($allowed as $item) {
                if (strcasecmp($normalized, $item) === 0) {
                    return $item;
                }
            }
        }

        return $this->detectCategory($fallbackText);
    }

    private function normalizeSeverity(mixed $value, string $fallbackText, string $category): string
    {
        if (is_string($value)) {
            $normalized = trim($value);
            $allowed = ['Critical', 'High', 'Medium', 'Low'];
            foreach ($allowed as $item) {
                if (strcasecmp($normalized, $item) === 0) {
                    return $item;
                }
            }
        }

        return $this->detectSeverity($fallbackText, $category);
    }

    /**
     * @return array<string, string>
     */
    private function normalizeExtractedFields(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $normalized = [];
        foreach ($value as $key => $fieldValue) {
            if (!is_string($key)) {
                continue;
            }

            $fieldKey = trim($key);
            if ($fieldKey === '') {
                continue;
            }

            if (is_scalar($fieldValue) || (is_object($fieldValue) && method_exists($fieldValue, '__toString'))) {
                $stringValue = trim((string) $fieldValue);
                if ($stringValue !== '') {
                    $normalized[$fieldKey] = $stringValue;
                }
            }
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $requiredFields
     * @param array<string, string> $extractedFields
     * @return array<int, string>
     */
    private function normalizeMissingFields(mixed $value, array $requiredFields, array $extractedFields): array
    {
        $actualMissing = $this->missingFields($requiredFields, $extractedFields);
        if (!is_array($value)) {
            return $actualMissing;
        }

        $allowed = array_fill_keys($actualMissing, true);
        $normalized = [];

        foreach ($value as $item) {
            if (!is_string($item)) {
                continue;
            }

            $fieldName = trim($item);
            if ($fieldName === '' || !isset($allowed[$fieldName])) {
                continue;
            }

            if (!in_array($fieldName, $normalized, true)) {
                $normalized[] = $fieldName;
            }
        }

        if (count($normalized) === 0 && count($actualMissing) > 0) {
            return $actualMissing;
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $missingFields
     */
    private function normalizeQualityScore(mixed $value, string $description, array $missingFields): int
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $score = (int) round((float) $value);
            return max(0, min(100, $score));
        }

        return $this->scoreQuality($description, $missingFields);
    }

    /**
     * @param array<int, string> $missingFields
     */
    private function normalizeSuggestedResponse(
        mixed $value,
        string $requesterName,
        string $category,
        string $severity,
        string $routingTeam,
        array $missingFields
    ): string {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return $this->buildResponseDraft($requesterName, $category, $severity, $routingTeam, $missingFields);
    }

    private function detectCategory(string $text): string
    {
        $keywordMap = [
            'Billing' => ['invoice', 'refund', 'charge', 'payment', 'subscription', 'billing', 'plan'],
            'Access' => ['login', 'sign in', 'password', 'permission', 'access', 'locked'],
            'Bug' => ['error', 'bug', 'exception', 'crash', 'broken', 'fails', 'failure'],
            'Feature Request' => ['feature', 'enhancement', 'improvement', 'would like', 'request'],
            'Infrastructure' => ['latency', 'slow', 'down', 'outage', 'server', 'deploy', 'database'],
            'Security' => ['breach', 'vulnerability', 'phishing', 'malware', 'security', 'attack', 'compromised'],
            'Account' => ['account', 'profile', 'email change', 'verify', 'deactivate', 'reactivate'],
        ];

        $scores = [];
        $normalized = strtolower($text);
        foreach ($keywordMap as $category => $keywords) {
            $score = 0;
            foreach ($keywords as $keyword) {
                $pattern = '/' . preg_quote($keyword, '/') . '/i';
                $score += preg_match_all($pattern, $normalized);
            }
            $scores[$category] = $score;
        }

        arsort($scores);
        $topCategory = array_key_first($scores);
        if ($topCategory === null || ($scores[$topCategory] ?? 0) === 0) {
            return 'Other';
        }

        return $topCategory;
    }

    private function detectSeverity(string $text, string $category): string
    {
        $normalized = strtolower($text);

        $criticalKeywords = ['outage', 'production down', 'breach', 'data leak', 'all users', 'system down', 'cannot checkout'];
        foreach ($criticalKeywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return 'Critical';
            }
        }

        if ($category === 'Security' && (str_contains($normalized, 'compromised') || str_contains($normalized, 'breach'))) {
            return 'Critical';
        }

        $highKeywords = ['urgent', 'asap', 'blocked', 'cannot login', 'cannot access', 'payment failed', 'prod'];
        foreach ($highKeywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return 'High';
            }
        }

        $lowKeywords = ['minor', 'cosmetic', 'question', 'how to', 'clarification'];
        foreach ($lowKeywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return 'Low';
            }
        }

        return 'Medium';
    }

    private function routeTeam(string $category): string
    {
        return match ($category) {
            'Billing' => 'Finance Support',
            'Access' => 'Identity & Access Team',
            'Bug' => 'Application Engineering',
            'Feature Request' => 'Product Management',
            'Infrastructure' => 'SRE Team',
            'Security' => 'Security Operations',
            'Account' => 'Customer Success',
            default => 'General Support',
        };
    }

    /**
     * @param array<string, string> $context
     * @return array<string, string>
     */
    private function extractFields(string $text, array $context): array
    {
        $fields = [];
        $normalizedText = trim($text);

        if (($context['requester_name'] ?? '') !== '') {
            $fields['requester_name'] = $context['requester_name'];
        }
        if (($context['requester_email'] ?? '') !== '') {
            $fields['requester_email'] = $context['requester_email'];
        }

        if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $normalizedText, $match)) {
            $fields['detected_email'] = $match[0];
        }

        if (preg_match('/(?:invoice|inv)[\s:#-]*([a-z0-9-]{4,})/i', $normalizedText, $match)) {
            $fields['invoice_id'] = strtoupper($match[1]);
        }

        if (preg_match('/(?:user|uid|customer)[\s:#-]*([a-z0-9-]{3,})/i', $normalizedText, $match)) {
            $fields['user_id'] = strtoupper($match[1]);
        }

        if (preg_match('/https?:\/\/[^\s]+/i', $normalizedText, $match)) {
            $fields['url'] = $match[0];
        }

        $labelMap = [
            'environment' => 'environment',
            'system' => 'affected_system',
            'affected system' => 'affected_system',
            'browser' => 'browser',
            'os' => 'os',
            'steps to reproduce' => 'steps_to_reproduce',
            'steps' => 'steps_to_reproduce',
            'expected behavior' => 'expected_behavior',
            'actual behavior' => 'actual_behavior',
            'business impact' => 'business_impact',
            'impact' => 'business_impact',
        ];

        foreach ($labelMap as $label => $key) {
            $lineValue = $this->extractLineByLabel($normalizedText, (string) $label);
            if ($lineValue !== null) {
                $fields[$key] = $lineValue;
            }
        }

        if (preg_match('/\b(prod|production|staging|qa|dev|development)\b/i', $normalizedText, $match)) {
            $fields['environment'] = strtolower($match[1]);
        }

        if (preg_match('/\b(\d{4}-\d{2}-\d{2}(?:[ t]\d{2}:\d{2}(?::\d{2})?)?)\b/i', $normalizedText, $match)) {
            $fields['incident_time'] = $match[1];
        }

        return $fields;
    }

    private function extractLineByLabel(string $text, string $label): ?string
    {
        $pattern = '/(?:^|\n)\s*' . preg_quote($label, '/') . '\s*[:\-]\s*(.+)$/im';
        if (!preg_match($pattern, $text, $match)) {
            return null;
        }

        return trim($match[1]);
    }

    /**
     * @return array<int, string>
     */
    private function requiredFieldsForCategory(string $category): array
    {
        return match ($category) {
            'Billing' => ['invoice_id', 'environment', 'requester_email'],
            'Access' => ['user_id', 'affected_system', 'requester_email'],
            'Bug' => ['steps_to_reproduce', 'expected_behavior', 'actual_behavior', 'environment'],
            'Feature Request' => ['business_impact', 'requester_email'],
            'Infrastructure' => ['environment', 'incident_time', 'affected_system'],
            'Security' => ['affected_system', 'incident_time', 'requester_email'],
            'Account' => ['user_id', 'requester_email'],
            default => ['requester_email'],
        };
    }

    /**
     * @param array<int, string> $required
     * @param array<string, string> $extracted
     * @return array<int, string>
     */
    private function missingFields(array $required, array $extracted): array
    {
        $missing = [];
        foreach ($required as $requiredField) {
            if (!isset($extracted[$requiredField]) || trim((string) $extracted[$requiredField]) === '') {
                $missing[] = $requiredField;
            }
        }

        return $missing;
    }

    /**
     * @param array<int, string> $missingFields
     */
    private function scoreQuality(string $description, array $missingFields): int
    {
        $score = 100;
        $descriptionLength = strlen(trim($description));

        if ($descriptionLength < 50) {
            $score -= 30;
        } elseif ($descriptionLength < 120) {
            $score -= 10;
        }

        $score -= min(40, count($missingFields) * 8);

        if (!preg_match('/[.!?]/', $description)) {
            $score -= 5;
        }

        if (preg_match('/\b(step|expected|actual|when|after)\b/i', $description)) {
            $score += 5;
        }

        return max(0, min(100, $score));
    }

    /**
     * @param array<int, string> $missingFields
     */
    private function buildResponseDraft(
        string $requesterName,
        string $category,
        string $severity,
        string $routingTeam,
        array $missingFields
    ): string {
        $displayName = $requesterName !== '' ? $requesterName : 'there';

        $severityLine = match ($severity) {
            'Critical' => 'We have flagged this as critical and initiated immediate triage.',
            'High' => 'We have marked this as high priority and started investigation.',
            'Low' => 'This appears low severity and will be handled in normal queue.',
            default => 'We have started triage and will update you shortly.',
        };

        $missingLine = '';
        if (count($missingFields) > 0) {
            $missingLine = 'To speed up resolution, please provide: ' . implode(', ', $missingFields) . '.';
        }

        return trim(
            "Hi {$displayName},\n\n" .
            "Thanks for contacting support. We classified your request under {$category} with {$severity} severity.\n" .
            "{$severityLine}\n" .
            "Your ticket has been routed to: {$routingTeam}.\n" .
            ($missingLine !== '' ? $missingLine . "\n" : '') .
            "\nRegards,\nSupport Team"
        );
    }
}
