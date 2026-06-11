<?php
/**
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $items
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= esc($collection['name']) ?></title>
</head>
<body>

    <p>
        <a href="<?= route_to('emun.home') ?>">
            ← Collections
        </a>
    </p>

    <h1><?= esc($collection['name']) ?></h1>

    <?php if (! empty($collection['description'])) : ?>
        <p><?= esc($collection['description']) ?></p>
    <?php endif ?>

    <h2>Items</h2>

    <?php if ($items === []) : ?>

        <p>No published items available.</p>

    <?php else : ?>

        <ul>

            <?php foreach ($items as $item) : ?>

                <li>

                    <a href="<?= route_to('emun.items.show', $item['slug']) ?: $item['ulid'] ?>">
                        <?= esc($item['title']) ?>
                    </a>

                    
                    <?php if (! empty($item['item_date'])) : ?>
                        (<?= esc($item['item_date']) ?>)
                    <?php endif ?>

                </li>

            <?php endforeach ?>

        </ul>

    <?php endif ?>

</body>
</html>