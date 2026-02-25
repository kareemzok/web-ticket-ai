<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

final class OpenAiTicketAnalyzer
{
    /**
     * @param array<string, string> $input
     * @return array<string, mixed>|null
     */
    public function analyze(array $input): ?array
    {
        $apiKey = trim((string) Env::get('OPENAI_API_KEY', ''));
        if ($apiKey === '' || !function_exists('curl_init')) {
            return null;
        }

        $endpoint = rtrim((string) Env::get('OPENAI_API_BASE', 'https://api.openai.com/v1'), '/') . '/chat/completions';
        $model = trim((string) Env::get('OPENAI_MODEL', 'gpt-4.1-mini'));
        $timeout = max(5, (int) Env::get('OPENAI_TIMEOUT', '20'));

        $payload = [
            'model' => $model !== '' ? $model : 'gpt-4.1-mini',
            'temperature' => 0.1,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $this->systemPrompt(),
                ],
                [
                    'role' => 'user',
                    'content' => $this->userPrompt($input),
                ],
            ],
        ];

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];

        $organization = trim((string) Env::get('OPENAI_ORGANIZATION', ''));
        if ($organization !== '') {
            $headers[] = 'OpenAI-Organization: ' . $organization;
        }

        $project = trim((string) Env::get('OPENAI_PROJECT', ''));
        if ($project !== '') {
            $headers[] = 'OpenAI-Project: ' . $project;
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($body)) {
            return null;
        }

        $curl = curl_init($endpoint);
        if ($curl === false) {
            return null;
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
        ]);

        $responseBody = curl_exec($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if (!is_string($responseBody) || $responseBody === '' || $statusCode < 200 || $statusCode >= 300) {
            return null;
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            return null;
        }

        $content = $decoded['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            return null;
        }

        $analysis = json_decode($content, true);
        return is_array($analysis) ? $analysis : null;
    }

    private function systemPrompt(): string
    {
        return implode("\n", [
            'You triage support tickets and must return JSON only.',
            'Do not include markdown, code fences, or extra keys.',
            'Return exactly this JSON shape:',
            '{',
            '  "category": "Billing|Access|Bug|Feature Request|Infrastructure|Security|Account|Other",',
            '  "severity": "Critical|High|Medium|Low",',
            '  "quality_score": 0-100 integer,',
            '  "extracted_fields": { "key": "value" },',
            '  "missing_fields": ["field_name"],',
            '  "suggested_response": "string"',
            '}',
            'Required fields by category:',
            '- Billing: invoice_id, environment, requester_email',
            '- Access: user_id, affected_system, requester_email',
            '- Bug: steps_to_reproduce, expected_behavior, actual_behavior, environment',
            '- Feature Request: business_impact, requester_email',
            '- Infrastructure: environment, incident_time, affected_system',
            '- Security: affected_system, incident_time, requester_email',
            '- Account: user_id, requester_email',
            '- Other: requester_email',
            'Rules:',
            '- extracted_fields values must be plain strings.',
            '- missing_fields must only contain fields that are still missing after considering extracted_fields.',
            '- quality_score should reflect clarity and completeness of the ticket.',
        ]);
    }

    /**
     * @param array<string, string> $input
     */
    private function userPrompt(array $input): string
    {
        $requesterName = trim($input['requester_name'] ?? '');
        $requesterEmail = trim($input['requester_email'] ?? '');
        $subject = trim($input['subject'] ?? '');
        $description = trim($input['description'] ?? '');

        return implode("\n", [
            'Analyze this support ticket.',
            'Requester Name: ' . ($requesterName !== '' ? $requesterName : 'N/A'),
            'Requester Email: ' . ($requesterEmail !== '' ? $requesterEmail : 'N/A'),
            'Subject: ' . ($subject !== '' ? $subject : 'N/A'),
            'Description:',
            $description !== '' ? $description : 'N/A',
        ]);
    }
}
