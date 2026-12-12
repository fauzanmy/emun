<?php

/**
 * app/Views/dashboard/items/upload-result.php
 *
 * @var array<int, array<string, mixed>> $results
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
    <h1>Upload Results</h1>

    <?php
    $successCount = count(array_filter(
        $results,
        static fn ($result) => $result['success']
    ));

    $failedCount = count($results) - $successCount;
    ?>

    <p>Processed: <?= count($results) ?></p>
    <p>Successful: <?= $successCount ?></p>
    <p>Failed: <?= $failedCount ?></p>

    <hr>

    <?php foreach ($results as $result) : ?>
        <article>
            <strong><?= esc($result['name']) ?></strong>

            <?php if ($result['success']) : ?>
                <p>Draft created.</p>

                <a href="<?= url_to(
                    'dashboard.items.edit',
                    $result['item']['id']
                ) ?>">
                    Complete Item
                </a>

                |

                <a href="<?= url_to(
                    'dashboard.files.index',
                    $result['item']['id']
                ) ?>">
                    View Files
                </a>
            <?php else : ?>
                <p>Failed: <?= esc($result['message']) ?></p>
            <?php endif ?>
        </article>

        <hr>
    <?php endforeach ?>

    <a href="<?= url_to('dashboard.items.upload') ?>">
        Upload More Files
    </a>

    |

    <a href="<?= url_to('dashboard.items.index') ?>">
        Back to Items
    </a>
</section>

<?= $this->endSection() ?>