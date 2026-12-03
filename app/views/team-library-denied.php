<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Team test catalog | Quotes Library</title>
    <link rel="stylesheet" href="/assets/public-library.css?v=835.1">
    <?php require __DIR__ . '/quotation-head.php'; ?>
</head>
<body>
<main class="wrap page">
    <h1 class="page-title">Team test catalog</h1>
    <p class="lead"><?= webE($error->getMessage()) ?></p>
    <div class="actions">
        <?php if ($error->status === 401): ?>
            <a class="button primary" href="/?auth=sign-in">Sign-in</a>
        <?php endif ?>
        <a class="button" href="/">Back to the public library</a>
    </div>
</main>
</body>
</html>
