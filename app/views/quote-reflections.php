<section id="reflections-heading" class="reflections-section" aria-label="Reflections" data-quote-engagement="<?= webE(webQuotePath($quote['id']) . '/engagement') ?>">
    <div class="wrap">
        <div class="reflections-grid reflections-stack">
            <div class="reflection-panel">
                <?php if (!$scope['visitor']): ?>
                    <h3>What did this quote mean to you?</h3>
                    <p>Sign in to react or write a reflection.</p>
                    <div class="actions"><button class="button primary" type="button" data-auth="sign-in">Sign in</button></div>
                <?php else: ?>
                    <?php $inlineReflectionEditor = false; require __DIR__ . '/reflection-editor.php'; ?>
                    <p class="status" data-reflection-feedback role="status" tabindex="-1"><?= $engagement['reflected'] ? 'Your reflection is posted.' : '' ?></p>
                <?php endif ?>
            </div>
            <div>
                <ul class="reflection-list" aria-label="Posted reflections" data-published-reflections <?= !$engagement['reflections'] ? 'hidden' : '' ?>>
                    <?php foreach ($engagement['reflections'] as $reflection): ?>
                        <?= webReflectionEntry($reflection['body'], $reflection['own'], $reflection['created_at'],
                            $reflection['avatar_path'], $reflection['author_name'], $reflection, (bool) $scope['visitor']) ?>
                    <?php endforeach ?>
                </ul>
                <div class="reflection-empty" data-empty-reflections <?= $engagement['reflections'] ? 'hidden' : '' ?>>
                    <h3>No reflections yet</h3><p>Be the first to share what this quote meant to you.</p>
                </div>
            </div>
        </div>
    </div>
</section>
