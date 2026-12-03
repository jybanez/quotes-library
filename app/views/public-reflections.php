<section class="reflections-section" aria-labelledby="reflections-heading">
    <div class="wrap">
        <h2 id="reflections-heading">Reader reflections</h2>
        <p class="reflection-intro">Anyone can read published reflections. New reflections are reviewed before publication.</p>
        <div class="reflections-grid">
            <?php if ($reflections): ?>
                <ul class="reflection-list" aria-label="Published reflections">
                    <?php foreach ($reflections as $item): ?>
                        <li class="reflection-entry">
                            <span class="reader-initials" aria-hidden="true"><?= webE(webInitials($item['name'])) ?></span>
                            <div><h3><?= webE($item['name']) ?></h3><p><?= webE($item['text']) ?></p></div>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php else: ?>
                <div class="reflection-empty"><h3>No reflections yet</h3><p>Be the first to share what this quote meant to you.</p></div>
            <?php endif ?>
            <div data-reflection-composer>
                <div class="reflection-panel" data-reflection-state="guest">
                    <h3>What did this quote mean to you?</h3>
                    <p>Sign in to submit a reflection for review.</p>
                    <div class="actions"><button class="button primary" type="button" data-reflection-enter>Preview signed-in view</button></div>
                </div>
                <form class="reflection-panel" data-reflection-state="draft" hidden>
                    <h3>What did this quote mean to you?</h3>
                    <label class="field" for="reflection-text">Your reflection</label>
                    <textarea id="reflection-text" rows="4" maxlength="500" required aria-describedby="reflection-help"></textarea>
                    <p id="reflection-help">Sample submission · 500 characters max</p>
                    <div class="actions"><button class="button primary" type="submit">Submit for review</button>
                        <button class="source-link" type="button" data-reflection-exit>Exit signed-in preview</button></div>
                </form>
                <div class="reflection-panel pending-reflection" data-reflection-state="pending" hidden>
                    <h3 tabindex="-1">Pending review</h3>
                    <p>The preview shows what readers see after submitting. This sample does not enter a live moderation queue.</p>
                    <button class="source-link" type="button" data-reflection-exit>Exit signed-in preview</button>
                </div>
            </div>
        </div>
    </div>
</section>
