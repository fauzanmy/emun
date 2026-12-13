<?php

use CodeIgniter\Pager\PagerRenderer;

/**
 * @var PagerRenderer $pager
 */
$pager->setSurroundCount(2);
?>

<nav aria-label="<?= esc(lang('Pager.pageNavigation'), 'attr') ?>">
	<ul class="pagination">
		<?php if ($pager->hasPrevious()) : ?>
			<li>
				<a href="<?= esc($pager->getFirst(), 'attr') ?>" aria-label="<?= esc(lang('Pager.first'), 'attr') ?>">
					<span aria-hidden="true">«</span>
				</a>
			</li>
			<li>
				<a href="<?= esc($pager->getPrevious(), 'attr') ?>" aria-label="<?= esc(lang('Pager.previous'), 'attr') ?>">
					<span aria-hidden="true">‹</span>
				</a>
			</li>
		<?php endif ?>

		<?php foreach ($pager->links() as $link) : ?>
			<?php
				/** @var array{uri: string, title: string, active: bool} $link */
			?>
			<li <?= $link['active'] ? 'class="active"' : '' ?>>
				<a href="<?= esc($link['uri'], 'attr') ?>">
					<?= esc($link['title']) ?>
				</a>
			</li>
		<?php endforeach ?>

		<?php if ($pager->hasNext()) : ?>
			<li>
				<a href="<?= esc($pager->getNext(), 'attr') ?>" aria-label="<?= esc(lang('Pager.next'), 'attr') ?>">
					<span aria-hidden="true">›</span>
				</a>
			</li>
			<li>
				<a href="<?= esc($pager->getLast(), 'attr') ?>" aria-label="<?= esc(lang('Pager.last'), 'attr') ?>">
					<span aria-hidden="true">»</span>
				</a>
			</li>
		<?php endif ?>
	</ul>
</nav>
