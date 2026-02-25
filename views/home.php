<?php
declare(strict_types=1);

use App\Core\View;

$old = is_array($old ?? null) ? $old : [];
$basePath = View::basePath();
?>
<section class="panel">
    <h2>Create Support Ticket</h2>
    <p>Submit a new ticket. The workflow will classify, extract fields, suggest a response, and route automatically.</p>

    <?php if (($error ?? '') !== ''): ?>
        <div class="alert alert-error"><?= View::escape((string) $error) ?></div>
    <?php endif; ?>

    <?php if (($success ?? '') !== ''): ?>
        <div class="alert alert-success"><?= View::escape((string) $success) ?></div>
    <?php endif; ?>

    <form action="<?= View::escape($basePath) ?>/tickets" method="post" class="ticket-form">
        <label>
            Requester Name
            <input type="text" name="requester_name" maxlength="120" value="<?= View::escape((string) ($old['requester_name'] ?? '')) ?>">
        </label>

        <label>
            Requester Email
            <input type="email" name="requester_email" maxlength="180" value="<?= View::escape((string) ($old['requester_email'] ?? '')) ?>">
        </label>

        <label>
            Subject <span class="required">*</span>
            <input type="text" name="subject" maxlength="255" required value="<?= View::escape((string) ($old['subject'] ?? '')) ?>">
        </label>

        <label>
            Description <span class="required">*</span>
            <textarea name="description" id="ticket-description" rows="7" required><?= View::escape((string) ($old['description'] ?? '')) ?></textarea>
            <small id="description-count">0 characters</small>
        </label>

        <button type="submit">Submit Ticket</button>
    </form>
</section>

<section class="panel">
    <h2>Recent Tickets</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Subject</th>
                <th>Category</th>
                <th>Severity</th>
                <th>Team</th>
                <th>Status</th>
                <th>Quality</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php if (count($tickets) === 0): ?>
                <tr>
                    <td colspan="8">No tickets yet.</td>
                </tr>
            <?php endif; ?>

            <?php foreach ($tickets as $ticket): ?>
                <tr>
                    <td><a href="<?= View::escape($basePath) ?>/tickets/<?= View::escape((string) $ticket['id']) ?>">#<?= View::escape((string) $ticket['id']) ?></a></td>
                    <td><?= View::escape((string) $ticket['subject']) ?></td>
                    <td><?= View::escape((string) $ticket['category']) ?></td>
                    <td><span class="badge badge-<?= strtolower((string) $ticket['severity']) ?>"><?= View::escape((string) $ticket['severity']) ?></span></td>
                    <td><?= View::escape((string) $ticket['routing_team']) ?></td>
                    <td>
                        <?= View::escape((string) $ticket['status']) ?>
                        <?php if ($ticket['duplicate_of'] !== null): ?>
                            <span class="duplicate-note">(of #<?= View::escape((string) $ticket['duplicate_of']) ?>)</span>
                        <?php endif; ?>
                    </td>
                    <td><?= View::escape((string) $ticket['quality_score']) ?>/100</td>
                    <td><?= View::escape((string) $ticket['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

