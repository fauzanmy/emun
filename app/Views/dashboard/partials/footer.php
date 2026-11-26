<?php

/**
 * @file app/Views/dashboard/partials/footer.php
 */
?>

<footer>
    <div class="environment">

        <p>Page rendered in {elapsed_time} seconds using {memory_usage} MB of memory.</p>

    </div>

    <div class="copyrights">

        <p>&copy; <?= date('Y') ?> <?= esc(setting('Site.siteTitle')) ?></p>

        <p>
            Emun Version: <strong>v<?= esc(config('Emun')->version) ?></strong>
        </p>

    </div>

</footer>

<script src="<?= base_url('dashboard/js/dashboard.js') ?>"></script>

<?= $this->renderSection('scripts') ?>