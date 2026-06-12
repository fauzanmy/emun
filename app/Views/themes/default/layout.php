<?php
/**
 * @file app/Views/theme/default/layout.php
 */
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<?= $this->include(theme_view('partials/head')) ?>
</head>

<body>

	<?= $this->include(theme_view('partials/header')) ?>

	<main>
		<?= $this->renderSection('content') ?>
	</main>

	<?= $this->include(theme_view('partials/footer')) ?>

</body>
</html>