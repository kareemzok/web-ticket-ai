<?php
declare(strict_types=1);

use App\Core\View;

$basePath = View::basePath();
$extractedFields = is_array($ticket['extracted_fields'] ?? null) ? $ticket['extracted_fields'] : [];
$missingFields = is_array($ticket['missing_fields'] ?? null) ? $ticket['missing_fields'] : [];
?>
<section class="panel">
    <div class="detail-head">
        <h2>Ticket #<?= View::escape((string) $ticket['id']) ?></h2>
        <a href="<?= View::escape($basePath) ?>/">Back to dashboard</a>
    </div>

    <?php if (($success ?? '') !== ''): ?>
        <div class="alert alert-success"><?= View::escape((string) $success) ?></div>
    <?php endif; ?>

    <div class="grid">
        <div>
            <h3>Input</h3>
            <p><strong>Requester:</strong> <?= View::escape((string) ($ticket['requester_name'] ?: 'n/a')) ?></p>
            <p><strong>Email:</strong> <?= View::escape((string) ($ticket['requester_email'] ?: 'n/a')) ?></p>
            <p><strong>Subject:</strong> <?= View::escape((string) $ticket['subject']) ?></p>
            <p><strong>Description:</strong></p>
            <pre><?= View::escape((string) $ticket['description']) ?></pre>
        </div>

        <div>
            <h3>AI Workflow Output</h3>
            <p><strong>Category:</strong> <?= View::escape((string) $ticket['category']) ?></p>
            <p><strong>Severity:</strong> <span class="badge badge-<?= strtolower((string) $ticket['severity']) ?>"><?= View::escape((string) $ticket['severity']) ?></span></p>
            <p><strong>Routing Team:</strong> <?= View::escape((string) $ticket['routing_team']) ?></p>
            <p><strong>Status:</strong> <?= View::escape((string) $ticket['status']) ?></p>
            <p><strong>Quality Score:</strong> <?= View::escape((string) $ticket['quality_score']) ?>/100</p>
            <p><strong>Duplicate Of:</strong> <?= View::escape((string) ($ticket['duplicate_of'] ?? 'none')) ?></p>
            <p><strong>Duplicate Score:</strong> <?= View::escape((string) ($ticket['duplicate_score'] ?? 'n/a')) ?></p>
        </div>
    </div>

    <h3>Extracted Fields</h3>
    <?php if (count($extractedFields) === 0): ?>
        <p>No fields extracted.</p>
    <?php else: ?>
        <dl class="field-list">
            <?php foreach ($extractedFields as $key => $value): ?>
                <dt><?= View::escape((string) $key) ?></dt>
                <dd><?= View::escape((string) $value) ?></dd>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

    <h3>Missing Required Fields</h3>
    <?php if (count($missingFields) === 0): ?>
        <p>None.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($missingFields as $missingField): ?>
                <li><?= View::escape((string) $missingField) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h3>Proposed Response Draft</h3>
    <pre><?= View::escape((string) $ticket['suggested_response']) ?></pre>
</section>

