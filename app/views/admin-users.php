<?php
declare(strict_types=1);
['selected' => $selected, 'rows' => $rows, 'events' => $events, 'term' => $term,
    'page' => $page, 'url' => $url, 'error' => $error, 'notice' => $notice, 'paddleLinks' => $paddleLinks] = $adminPage;
?>
<section class="intro"><h1>Users &amp; Roles</h1></section>
<?php if ($notice): ?><p role="status"><?= e($notice) ?></p><?php endif ?>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($selected): ?>
    <template data-admin-editor data-title="<?= e($selected['full_name'] ?: $selected['email']) ?>" data-save-label="Save access">
        <?php if ($selected['full_name']): ?><p><?= e($selected['email']) ?></p><?php endif ?>
        <?php if ((int) $selected['id'] === (int) $user['id']): ?>
            <p>Administrator · Active. Another administrator can manage your access.</p>
        <?php else: ?>
            <form method="post" class="office-form" action="<?= e($url(['user' => $selected['id']])) ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="access_version" value="<?= (int) $selected['access_version'] ?>">
                <label>Role<select name="role">
                    <?php foreach (QUOTES_ACCOUNT_ROLES as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $value === $selected['role'] ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Account status<select name="active">
                    <option value="1" <?= $selected['active'] ? 'selected' : '' ?>>Active</option>
                    <option value="0" <?= !$selected['active'] ? 'selected' : '' ?>>Inactive</option>
                </select></label>
                <label class="admin-check"><input type="checkbox" name="rights_authority" value="1" <?= $selected['rights_authority'] ? 'checked' : '' ?>> Grant territory rights authority to this reviewer</label>
            </form>
        <?php endif ?>
        <?php if ($paddleLinks !== null): ?>
            <section aria-label="Paddle customer links">
                <h3>Paddle</h3>
                <div class="admin-paddle-environments">
                    <?php foreach ($paddleLinks as $environment => $customer): ?>
                        <form method="post" class="office-form" data-admin-paddle-form
                            action="<?= e($url(['user' => $selected['id']])) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                            <input type="hidden" name="intent" value="link-paddle-customer">
                            <input type="hidden" name="environment" value="<?= e($environment) ?>">
                            <h4><?= e(ucfirst($environment)) ?></h4>
                            <p><?= $customer === null ? 'Unlinked' : 'Linked' ?></p>
                            <?php if ($environment === $paddleCustomerMode): ?>
                            <label>Customer ID<?= $customer === null ? ' (optional)' : '' ?>
                                <input name="paddle_customer_id" value="<?= e($customer ?? '') ?>"
                                    autocomplete="off" spellcheck="false" maxlength="30" pattern="ctm_[a-z0-9]{26}"
                                    <?= $customer !== null ? 'readonly' : '' ?>>
                            </label>
                            <button type="submit"><?= $customer === null ? 'Check and link' : 'Check and sync' ?></button>
                            <p class="form-error" role="alert" data-admin-paddle-error hidden></p>
                            <?php elseif ($customer !== null): ?>
                                <p><?= e($customer) ?></p>
                            <?php endif ?>
                        </form>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endif ?>
        <?php if ($events): ?>
            <h3>Recent access changes</h3>
            <ul>
                <?php foreach ($events as $event): ?>
                    <li><?= e($event['created_at']) ?> UTC · <?= e($event['actor_email']) ?> ·
                        <?= e(adminAccessSummary($event['previous_access'])) ?> → <?= e(adminAccessSummary($event['new_access'])) ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </template>
<?php endif ?>
<section class="panel">
    <h2>Accounts</h2>
    <form class="office-form admin-search" method="get" action="/dashboard/">
        <input type="hidden" name="section" value="admin-users">
        <label>Name or email<input type="search" name="q" maxlength="254" value="<?= e($term) ?>"></label>
        <button type="submit">Search</button>
    </form>
    <?php if (!$rows): ?><p>No matching accounts.</p><?php else: ?>
        <div class="report-scroll">
            <table class="admin-table">
                <thead><tr><th scope="col">Account</th><th scope="col">Role</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($rows, 0, 25) as $row): ?>
                        <tr><td><a data-admin-open href="<?= e($url(['user' => $row['id']])) ?>"><?= e($row['full_name'] ?: $row['email']) ?></a>
                            <?php if ($row['full_name']): ?><small><?= e($row['email']) ?></small><?php endif ?>
                        </td><td><?= e(QUOTES_ACCOUNT_ROLES[$row['role']]) ?></td><td><?= $row['active'] ? 'Active' : 'Inactive' ?></td></tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php if ($page > 1 || count($rows) > 25): ?>
            <nav class="admin-pages" aria-label="Account pages">
                <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">Previous</a><?php endif ?>
                <span>Page <?= $page ?></span>
                <?php if (count($rows) > 25): ?><a href="<?= e($url(['page' => $page + 1])) ?>">Next</a><?php endif ?>
            </nav>
        <?php endif ?>
    <?php endif ?>
</section>
