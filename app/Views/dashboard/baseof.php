<?php
/**
 * @file app/Views/dashboard/baseof.php
 */
?>
<!doctype html>
<html lang="en">

<head>
	<?= $this->include('dashboard/partials/head') ?>
</head>

<body>

	<?= $this->include('dashboard/partials/header') ?>

	<main>
		<?= $this->include('dashboard/partials/flash') ?>

		<?= $this->renderSection('content') ?>
	</main>

	<?= $this->include('dashboard/partials/footer') ?>

</body>
</html>