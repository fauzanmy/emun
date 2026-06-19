<?php

/** 
 * app/Views/dashboard/collections/index.php
 * 
 * @var array<int, array<string, mixed>> $collections 
 * @var array<int, array<string, mixed>> $collections
 * @var array<int, array<string, mixed>> $items
 */
?>

<?= $this->extend('dashboard/baseof') ?>
<?= $this->section('content') ?>

<section>

<h1>Create Collection</h1>

<p>
	<a href="<?= route_to('dashboard.collections.index') ?>">
		← Back to Collections
	</a>
</p>

	<?php if (session('errors')): ?>

		<div>

			<ul>

				<?php foreach (session('errors') as $error): ?>

					<li><?= esc($error) ?></li>

				<?php endforeach ?>

			</ul>

		</div>

	<?php endif ?>

	<form
		action="<?= route_to('dashboard.collections.store') ?>"
		method="post"
	>

		<?= csrf_field() ?>

		<p>

			<label for="name">
				Name
			</label>

			<br>

			<input
				id="name"
				type="text"
				name="name"
				value="<?= old('name') ?>"
				required
			>

		</p>

		<p>

			<label for="parent_id">
				Parent Collection
			</label>

			<br>

			<select
				id="parent_id"
				name="parent_id"
			>

				<option value="">
					--
				</option>

				<?php foreach ($collections as $parent): ?>

					<option
						value="<?= $parent['id'] ?>"
						<?= old('parent_id') == $parent['id']
							? 'selected'
							: '' ?>
					>
						<?= esc($parent['name']) ?>
					</option>

				<?php endforeach ?>

			</select>

		</p>

		<p>

			<label for="description">
				Description
			</label>

			<br>

			<textarea
				id="description"
				name="description"
				rows="5"
			><?= old('description') ?></textarea>

		</p>

		<p>

			<label for="visibility">
				Visibility
			</label>

			<br>

			<select
				id="visibility"
				name="visibility"
			>

				<option
					value="private"
					<?= old('visibility', 'private') === 'private'
						? 'selected'
						: '' ?>
				>
					Private
				</option>

				<option
					value="internal"
					<?= old('visibility') === 'internal'
						? 'selected'
						: '' ?>
				>
					Internal
				</option>

				<option
					value="public"
					<?= old('visibility') === 'public'
						? 'selected'
						: '' ?>
				>
					Public
				</option>

			</select>

		</p>

		<p>

			<label for="sort_order">
				Sort Order
			</label>

			<br>

			<input
				id="sort_order"
				type="number"
				name="sort_order"
				value="<?= old('sort_order', 0) ?>"
			>

		</p>

		<p>

			<button type="submit">
				Create Collection
			</button>

		</p>

	</form>

</section>

<?= $this->endSection() ?>