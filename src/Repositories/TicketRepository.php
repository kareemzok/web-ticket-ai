<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TicketRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $sql = 'INSERT INTO tickets
            (requester_name, requester_email, subject, description, raw_text, normalized_hash, category, severity, routing_team, suggested_response, extracted_fields, missing_fields, quality_score, duplicate_of, duplicate_score, status)
            VALUES
            (:requester_name, :requester_email, :subject, :description, :raw_text, :normalized_hash, :category, :severity, :routing_team, :suggested_response, :extracted_fields, :missing_fields, :quality_score, :duplicate_of, :duplicate_score, :status)';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':requester_name' => $data['requester_name'] ?? null,
            ':requester_email' => $data['requester_email'] ?? null,
            ':subject' => $data['subject'],
            ':description' => $data['description'],
            ':raw_text' => $data['raw_text'],
            ':normalized_hash' => $data['normalized_hash'],
            ':category' => $data['category'],
            ':severity' => $data['severity'],
            ':routing_team' => $data['routing_team'],
            ':suggested_response' => $data['suggested_response'],
            ':extracted_fields' => json_encode($data['extracted_fields'] ?? [], JSON_UNESCAPED_UNICODE),
            ':missing_fields' => json_encode($data['missing_fields'] ?? [], JSON_UNESCAPED_UNICODE),
            ':quality_score' => (int) ($data['quality_score'] ?? 0),
            ':duplicate_of' => $data['duplicate_of'] ?? null,
            ':duplicate_score' => $data['duplicate_score'] ?? null,
            ':status' => $data['status'] ?? 'new',
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAll(int $limit = 100): array
    {
        $stmt = $this->db->prepare('SELECT * FROM tickets ORDER BY created_at DESC LIMIT :limit');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map([$this, 'mapRow'], $rows ?: []);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM tickets WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        return $this->mapRow($row);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findRecentCandidates(int $limit = 150): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, subject, description, raw_text, normalized_hash, created_at
             FROM tickets
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
             ORDER BY created_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        if (!is_array($rows)) {
            return [];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapRow(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['quality_score'] = (int) ($row['quality_score'] ?? 0);
        $row['duplicate_of'] = $row['duplicate_of'] !== null ? (int) $row['duplicate_of'] : null;
        $row['duplicate_score'] = $row['duplicate_score'] !== null ? (float) $row['duplicate_score'] : null;
        $row['extracted_fields'] = $this->decodeJsonField($row['extracted_fields'] ?? null);
        $row['missing_fields'] = $this->decodeJsonField($row['missing_fields'] ?? null);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonField(mixed $field): array
    {
        if (!is_string($field) || trim($field) === '') {
            return [];
        }

        $decoded = json_decode($field, true);
        return is_array($decoded) ? $decoded : [];
    }
}

