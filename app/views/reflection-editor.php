<div id="reflection-composer" data-reflection-editor<?= $inlineReflectionEditor ? ' data-inline-reflection-editor' : '' ?>
    <?= $inlineReflectionEditor || $engagement['reflected'] ? 'hidden' : '' ?>>
    <h3 data-reflection-title><?= $inlineReflectionEditor ? 'Edit your reflection' : 'What did this quote mean to you?' ?></h3>
    <p id="public-reflection-help"><?= $inlineReflectionEditor ? 'Your reflection is public. 500 characters max.'
        : 'Your reflections, replies, display name, and profile photo are public. Posts can be up to 500 characters. You can post once every 30 seconds and up to 10 times per UTC day.' ?></p>
    <div class="reflection-formatting" role="group" aria-label="Reflection formatting" data-reflection-formatting hidden>
        <button type="button" class="button" data-reflection-format="**"><strong>Bold</strong></button>
        <button type="button" class="button" data-reflection-format="*"><em>Italic</em></button>
    </div>
    <div data-helper-composer></div>
    <button type="button" class="button reflection-cancel" data-reflection-cancel hidden>Cancel edit</button>
    <noscript><p>Enable JavaScript to use the reflection editor.</p></noscript>
</div>
