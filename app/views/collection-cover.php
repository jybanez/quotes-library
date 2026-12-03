<?php $coverSrc = $coverUrl === null ? '' : htmlspecialchars($coverUrl, ENT_QUOTES, 'UTF-8'); ?>
<img class="collection-cover-art" alt="" decoding="async" data-collection-cover<?= $coverSrc === ''
    ? ' hidden' : ' src="' . $coverSrc . '"' ?>>
