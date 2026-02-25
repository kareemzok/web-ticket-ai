<?php
declare(strict_types=1);

namespace App\Services;

final class DuplicateDetector
{
    public function buildNormalizedText(string $subject, string $description): string
    {
        $text = strtolower(trim($subject . ' ' . $description));
        $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        return trim($text);
    }

    public function buildHash(string $subject, string $description): string
    {
        return sha1($this->buildNormalizedText($subject, $description));
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @return array{duplicate_of: int|null, duplicate_score: float|null}
     */
    public function detect(string $subject, string $description, string $normalizedHash, array $candidates): array
    {
        foreach ($candidates as $candidate) {
            if (($candidate['normalized_hash'] ?? '') === $normalizedHash) {
                return [
                    'duplicate_of' => (int) $candidate['id'],
                    'duplicate_score' => 1.0,
                ];
            }
        }

        $inputTokens = $this->tokenize($this->buildNormalizedText($subject, $description));
        $bestScore = 0.0;
        $bestId = null;

        foreach ($candidates as $candidate) {
            $candidateText = strtolower((string) ($candidate['raw_text'] ?? ''));
            if ($candidateText === '') {
                continue;
            }

            $score = $this->jaccardSimilarity($inputTokens, $this->tokenize($candidateText));
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestId = (int) $candidate['id'];
            }
        }

        if ($bestScore >= 0.82) {
            return [
                'duplicate_of' => $bestId,
                'duplicate_score' => round($bestScore, 2),
            ];
        }

        return [
            'duplicate_of' => null,
            'duplicate_score' => null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $text): array
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? $text;
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $tokens = [];

        foreach ($parts as $part) {
            if ($part === '' || strlen($part) < 3) {
                continue;
            }

            $tokens[] = $part;
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param array<int, string> $a
     * @param array<int, string> $b
     */
    private function jaccardSimilarity(array $a, array $b): float
    {
        if (count($a) === 0 || count($b) === 0) {
            return 0.0;
        }

        $intersection = array_intersect($a, $b);
        $union = array_unique(array_merge($a, $b));
        if (count($union) === 0) {
            return 0.0;
        }

        return count($intersection) / count($union);
    }
}

