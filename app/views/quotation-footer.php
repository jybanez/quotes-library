<footer class="site-footer<?= !empty($footerCompact) ? ' site-footer--compact' : '' ?>">
    <div class="footer-row">
        <small>Quotes Library<?= !empty($footerResearch) ? ' · Staff research preview' : (!empty($footerPreview) ? ' · Review preview' : '') ?></small>
        <nav class="footer-links" aria-label="Footer">
            <a href="/about/">About Us</a>
            <a href="/pricing/">Pricing</a>
            <a href="/privacy/">Privacy Policy</a>
            <a href="/terms/">Terms of Service</a>
            <a href="/refund-policy/">Refund Policy</a>
            <a href="https://quotes.wizaya.com/api-manual/">API Manual</a>
            <?php if (!empty($footerTeam)): ?><a href="/">Leave team catalog</a><?php endif ?>
            <?php if ($footerSignedIn): ?>
                <a href="/dashboard/">Dashboard</a>
            <?php else: ?>
                <?php if (!empty($footerPreview)): ?>
                    <a class="sign-in" href="https://quotes.wizaya.com/?auth=sign-in">Sign-in</a>
                <?php else: ?>
                    <button type="button" class="sign-in" data-auth="sign-in">Sign-in</button>
                <?php endif ?>
                <button type="button" class="register" data-auth="register">Register</button>
            <?php endif ?>
        </nav>
    </div>
</footer>
