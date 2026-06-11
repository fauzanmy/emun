<?php
/**
 * @var array<int, array<string, mixed>> $collections
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Emun Repository</title>
</head>
<body>

    <h1>Collections</h1>

    <?php if ($collections === []) : ?>

        <p>No public collections available.</p>

    <?php else : ?>

        <ul>

            <?php foreach ($collections as $collection) : ?>

                <li>

                    <strong>
                        <a href="<?= route_to('emun.collections.show',$collection['slug']) ?>">
                            <?= esc($collection['name']) ?>
                        </a> (<?= (int) $collection['item_count'] ?>)
                    </strong>

                    <?php if (! empty($collection['description'])) : ?>

                        <br>

                        <?= esc($collection['description']) ?>

                    <?php endif ?>

                </li>

            <?php endforeach ?>

        </ul>

    <?php endif ?>

</body>
</html>