<?php
/**
 * @var array<string, mixed> $item
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $files
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= esc($item['title']) ?></title>
</head>
<body>

    <p>
        <a href="<?= route_to(
            'emun.collections.show',
            $collection['slug']
        ) ?>">
            ← <?= esc($collection['name']) ?>
        </a>
    </p>

    <h1><?= esc($item['title']) ?></h1>

    <table>

        <tr>
            <th align="left">Collection</th>
            <td><?= esc($collection['name']) ?></td>
        </tr>

        <tr>
            <th align="left">Type</th>
            <td><?= esc($item['item_type']) ?></td>
        </tr>

        <?php if (! empty($item['creator'])) : ?>

            <tr>
                <th align="left">Creator</th>
                <td><?= esc($item['creator']) ?></td>
            </tr>

        <?php endif ?>

        <?php if (! empty($item['item_date'])) : ?>

            <tr>
                <th align="left">Date</th>
                <td><?= esc($item['item_date']) ?></td>
            </tr>

        <?php endif ?>

        <tr>
            <th align="left">ULID</th>
            <td><?= esc($item['ulid']) ?></td>
        </tr>

    </table>

    <h2>Files</h2>

    <?php if ($files === []) : ?>

        <p>No files available.</p>

    <?php else : ?>

        <ul>

            <?php foreach ($files as $file) : ?>

                <li>
                    <?= esc($file['original_name']) ?>

                    <?php if (! empty($file['file_size'])) : ?>
                        (<?= number_format(
                            (int) $file['file_size']
                        ) ?> bytes)
                    <?php endif ?>
                </li>

            <?php endforeach ?>

        </ul>

    <?php endif ?>

    <?php if (! empty($item['metadata'])) : ?>

        <h2>Metadata</h2>

        <pre><?= esc(
            json_encode(
                json_decode(
                    (string) $item['metadata'],
                    true
                ),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            )
        ) ?></pre>

    <?php endif ?>

</body>
</html>