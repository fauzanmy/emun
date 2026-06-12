<?php
/**
 * @file app/Views/theme/default/search.php
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= esc($title ?? 'Emun Simple Cloud Repository') ?></title>
</head>
<body>

    <?= $this->include(
        theme_view('partials/header')
    ) ?>

    <?= $this->include(
        theme_view('partials/menu')
    ) ?>

    <main>
        <?= $this->renderSection('content') ?>
    </main>

    <?= $this->include(
        theme_view('partials/footer')
    ) ?>

</body>
</html>