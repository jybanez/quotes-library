<section class="wrap make-it-yours" aria-labelledby="make-it-yours-title">
    <h2 id="make-it-yours-title">Make it yours</h2>
    <div class="make-it-yours-grid">
        <?php if (isset($homePlanLabels['plus'])): ?>
        <article class="make-it-yours-card">
            <p class="make-it-yours-plan"><?= webE($homePlanLabels['plus']) ?> · Collections</p>
            <h3>Build a collection</h3>
            <figure class="make-it-yours-collection">
                <img src="/library/scenes/peace.webp" width="76" height="76" alt="" loading="lazy" decoding="async">
                <figcaption>
                    <strong>Quiet mornings</strong>
                    <span>3 quotes · Sample collection</span>
                </figcaption>
            </figure>
            <p class="make-it-yours-description">Create a collection, play it as a slideshow, and share it when you publish it.</p>
            <a class="button" href="/pricing/plus/">Explore <?= webE($homePlanLabels['plus']) ?></a>
        </article>
        <?php endif ?>
        <?php if (isset($homePlanLabels['pro'])): ?>
        <article class="make-it-yours-card">
            <p class="make-it-yours-plan"><?= webE($homePlanLabels['pro']) ?> · Quote cards</p>
            <h3>Make a branded quote card</h3>
            <figure class="make-it-yours-quote" aria-label="Sample branded quote card">
                <img src="/library/scenes/creativity.webp" width="480" height="128" alt="" loading="lazy" decoding="async">
                <blockquote>“A small practice makes room for a larger change.”</blockquote>
                <figcaption>
                    <span>Mara Vale</span>
                    <strong>Studio North</strong>
                </figcaption>
            </figure>
            <p class="make-it-yours-description">Add your branding and download a PNG quote card.</p>
            <a class="button" href="/pricing/pro/">Explore <?= webE($homePlanLabels['pro']) ?></a>
        </article>
        <?php endif ?>
    </div>
</section>
