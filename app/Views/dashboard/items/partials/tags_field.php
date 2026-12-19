<?php
/**
 * app/Views/dashboard/items/partials/tags_field.php
 *
 * Comma-separated tag input. Works as a plain text field; tag-input.js
 * turns it into removable chips with suggestions from the tag search
 * endpoint.
 *
 * @var string $tagsValue Current comma-separated tag names.
 */

$canCreateTags = auth()->user()->can('tags.create');
?>

<p>
	<label for="tags">Tags</label>

	<input
		type="text"
		name="tags"
		id="tags"
		value="<?= esc($tagsValue) ?>"
		autocomplete="off"
		aria-describedby="tags-help"
		data-tag-input
		data-tag-search-url="<?= esc(url_to('dashboard.tags.search'), 'attr') ?>">

	<small id="tags-help">
		Separate tags with commas.
		<?= $canCreateTags
			? 'Tags that do not exist yet are created when you save.'
			: 'Only existing tags can be used.' ?>
	</small>
</p>

<script src="<?= base_url('dashboard/js/tag-input.js') ?>" defer></script>
