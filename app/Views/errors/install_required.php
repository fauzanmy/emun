<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<title>Emun Installation Required</title>

	<style>
		body {
			font-family: sans-serif;
			max-width: 800px;
			margin: 60px auto;
			padding: 20px;
		}

		.success {
			color: green;
		}

		.failed {
			color: red;
		}

		pre {
			background: #f4f4f4;
			padding: 15px;
		}
	</style>
</head>

<body>

	<h1>Emun Installation Required</h1>

	<p>
		The application cannot start because required database
		structures are not available.
	</p>

	<h3>Environment Status</h3>

	<ul>
		<li>
			Database Connection:
			<strong class="<?= $databaseConnected ? 'success' : 'failed' ?>">
				<?= $databaseConnected ? 'OK' : 'FAILED' ?>
			</strong>
		</li>

		<li>
			Core Tables:
			<strong class="<?= $tablesInstalled ? 'success' : 'failed' ?>">
				<?= $tablesInstalled ? 'OK' : 'MISSING' ?>
			</strong>
		</li>
	</ul>

	<h3>Next Step</h3>

	<pre>php spark migrate</pre>

	<p>
		After migration completes, refresh this page.
	</p>

</body>

</html>