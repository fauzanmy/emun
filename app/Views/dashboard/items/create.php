<?php 
	/**
	 * @var array<int, array<string, mixed>> $collections
	 * @var array<string, string> $metadataProfiles
	 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<p>
		<a href="<?= route_to('dashboard.items.index') ?>">
			← Back to Items
		</a>
	</p>

	<h1>Create Item</h1>

	<form
		action="<?= route_to('dashboard.items.store') ?>"
		method="post"
	>

		<?= csrf_field() ?>

		<p>
			<label>Collection</label><br>

			<select name="collection_id" required>

				<option value="">
					Select Collection
				</option>

				<?php foreach ($collections as $collection): ?>

					<option value="<?= esc($collection['id']) ?>">
						<?= esc($collection['name']) ?>
					</option>

				<?php endforeach ?>

			</select>
		</p>

		<p>
			<label>
				Metadata Profile
			</label>
			<br>

			<select
				name="metadata_profile"
			>

				<?php foreach (
					$metadataProfiles as $value => $label
				) : ?>

					<option
						value="<?= esc($value) ?>"
						<?= old('metadata_profile', 'general') === $value
							? 'selected'
							: '' ?>
					>
						<?= esc($label) ?>
					</option>

				<?php endforeach ?>

			</select>
		</p>

		<p>
			<label>Title</label><br>

			<input
				type="text"
				name="title"
				value="<?= old('title') ?>"
				required
			>
		</p>

		<p>
			<label>Creator</label><br>

			<input
				type="text"
				name="creator"
				value="<?= old('creator') ?>"
			>
		</p>

		<p>
			<label>Item Type</label><br>

			<input
				type="text"
				name="item_type"
				value="file"
				readonly
			>
		</p>

		<p>
			<label>Item Date</label>
			<br>

			<input
				type="date"
				name="item_date"
				value="<?= old('item_date') ?? date('Y-m-d') ?>"
			>
		</p>

		<p>
			<label>Status</label><br>

			<select name="status">

				<option value="draft">
					Draft
				</option>

				<option value="published">
					Published
				</option>

				<option value="archived">
					Archived
				</option>

			</select>
		</p>

		<button type="submit">
			Save
		</button>

	</form>

</section>

<?= $this->endSection() ?>
