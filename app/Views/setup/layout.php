
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">

	<title><?= esc($title ?? 'Emun Installation') ?></title>

	<style>
		* {
			box-sizing: border-box;
		}

		body {
			margin: 0;
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 2rem 1rem;
			background: #f3f4f6;
			color: #1f2937;
			font-family: system-ui, sans-serif;
		}

		.installer {
			width: 100%;
			max-width: 680px;
			background: #fff;
			border: 1px solid #e5e7eb;
			border-radius: 12px;
			padding: 2.5rem;
		}

		.installer-header {
			margin-bottom: 2rem;
		}

		.installer-brand {
			font-size: 1.5rem;
			font-weight: 700;
			letter-spacing: -0.04em;
		}

		.installer-subtitle {
			margin-top: .35rem;
			color: #6b7280;
			font-size: .875rem;
		}

		.installer-content h1 {
			margin: 0 0 1rem;
			font-size: 1.75rem;
			letter-spacing: -0.035em;
		}

		.installer-content p {
			line-height: 1.7;
			color: #4b5563;
		}

		.installer-footer {
			margin-top: 2rem;
			padding-top: 1.25rem;
			border-top: 1px solid #e5e7eb;
			color: #9ca3af;
			font-size: .8rem;
		}

		.button {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			padding: .75rem 1.25rem;
			border-radius: 7px;
			background: #2563eb;
			color: #fff;
			font-size: .875rem;
			font-weight: 600;
			text-decoration: none;
		}

		.button:hover {
			background: #1d4ed8;
		}

		@media (max-width: 480px) {
			.installer {
				padding: 1.5rem;
			}
		}


		.requirements-list {
			padding-left: 1.5rem;
			margin-bottom: 1.5rem;
		}

		.requirements-list li {
			margin-bottom: .85rem;
		}

		.requirements-list li strong {
			display: block;
			margin-bottom: .2rem;
		}

		.requirements-list li div {
			color: #6b7280;
			font-size: .875rem;
		}

		.form-group {
			margin-bottom: 1.25rem;
		}

		.form-group label {
			display: block;
			margin-bottom: .45rem;
			font-size: .875rem;
			font-weight: 600;
		}

		.form-group input {
			display: block;
			width: 100%;
			padding: .75rem;
			border: 1px solid #d1d5db;
			border-radius: 7px;
			background: #fff;
			color: #1f2937;
			font: inherit;
			font-size: .9rem;
		}

		.form-group input:focus {
			outline: 2px solid #93c5fd;
			border-color: #2563eb;
		}

		.form-actions {
			display: flex;
			align-items: center;
			justify-content: space-between;
			flex-wrap: wrap;
			gap: .75rem;
			margin-top: 2rem;
		}

		.button,
		.button-secondary {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			padding: .75rem 1.25rem;
			border-radius: 7px;
			font-size: .875rem;
			font-weight: 600;
			text-decoration: none;
			cursor: pointer;
		}

		.button-secondary {
			border: 1px solid #d1d5db;
			background: #fff;
			color: #374151;
		}

		.button-secondary:hover {
			background: #f9fafb;
		}

		.alert {
			padding: .85rem 1rem;
			margin-bottom: 1.5rem;
			border-radius: 7px;
			font-size: .875rem;
		}

		.alert-error {
			border: 1px solid #fecaca;
			background: #fef2f2;
			color: #b91c1c;
		}

	</style>
</head>

<body>

	<main class="installer">

		<header class="installer-header">
			<div class="installer-brand">Emun</div>
			<div class="installer-subtitle">
				Installation Wizard
			</div>
		</header>

		<div class="installer-content">
			<?= $this->renderSection('content') ?>
		</div>

		<footer class="installer-footer">
			Emun &mdash; Cloud Repository
		</footer>

	</main>

</body>
</html>