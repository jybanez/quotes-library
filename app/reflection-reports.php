<?php
declare(strict_types=1);

function reportReflection(int $quoteId, int $reporterId, array $data): void
{
    $id = input($data, 'reflection_id', 32, true);
    if (!preg_match('/\A[0-9a-f]{32}\z/D', $id)) {
        throw new InputError('Choose a valid reflection.');
    }
    $reflection = query('SELECT user_id, body, created_at FROM quote_reflections
        WHERE quote_id = ? AND public_id = UNHEX(?) FOR SHARE', [$quoteId, $id])->fetch();
    if (!$reflection) {
        throw new InputError('This reflection is no longer available.', 404);
    }
    if ((int) $reflection['user_id'] === $reporterId) {
        throw new InputError('You can delete your own reflection.', 403);
    }
    if (!hash_equals(reflectionVersion($reflection['created_at'], $reflection['body']), input($data, 'version', 64, true))) {
        throw new InputError('This reflection changed. Reload the page before reporting it.', 409);
    }
    try {
        query('INSERT INTO reflection_reports (reflection_id, quote_id, reporter_id, reported_body)
            VALUES (UNHEX(?), ?, ?, ?)', [$id, $quoteId, $reporterId, $reflection['body']]);
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
            throw $error;
        }
    }
}

function pendingReflectionReports(): array
{
    $reports = query("SELECT report.id, report.quote_id, report.reported_body, reflection.body AS current_body,
        reflection.created_at AS reflection_created_at
        FROM reflection_reports report LEFT JOIN quote_reflections reflection ON reflection.public_id = report.reflection_id
        WHERE report.status = 'pending' ORDER BY report.id LIMIT 50")->fetchAll();
    foreach ($reports as &$report) {
        $report['version'] = $report['current_body'] === null ? null
            : reflectionVersion($report['reflection_created_at'], $report['current_body']);
        unset($report['reflection_created_at']);
    }
    unset($report);
    return ['reports' => $reports];
}

function reviewReflectionReport(int $reviewerId, array $data): void
{
    $id = positiveId($data['id'] ?? null);
    $decision = input($data, 'decision', 10, true);
    if (!in_array($decision, ['dismiss', 'remove'], true)) {
        throw new InputError('Choose a report decision.');
    }
    transaction(function () use ($id, $decision, $reviewerId, $data): void {
        $target = query('SELECT HEX(reflection_id) FROM reflection_reports WHERE id = ?', [$id])->fetchColumn();
        if (!$target) {
            throw new InputError('Report not found.', 404);
        }
        $reflection = $decision === 'remove'
            ? query('SELECT body, created_at FROM quote_reflections WHERE public_id = UNHEX(?) FOR UPDATE', [$target])->fetch() : null;
        $status = query('SELECT status FROM reflection_reports WHERE id = ? FOR UPDATE', [$id])->fetchColumn();
        if ($status !== 'pending') {
            throw new InputError('This report has already been reviewed. Refresh the queue.', 409);
        }
        if ($decision === 'dismiss') {
            query("UPDATE reflection_reports SET status = 'dismissed', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(6)
                WHERE id = ?", [$reviewerId, $id]);
            return;
        }
        if (!$reflection || !hash_equals(reflectionVersion($reflection['created_at'], $reflection['body']),
            input($data, 'version', 64, true))) {
            throw new InputError('The reflection changed or was deleted. Refresh the queue before reviewing it.', 409);
        }
        query('DELETE FROM quote_reflections WHERE public_id = UNHEX(?)', [$target]);
        query("UPDATE reflection_reports SET status = 'removed', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(6)
            WHERE reflection_id = UNHEX(?) AND status = 'pending'", [$reviewerId, $target]);
    });
}
