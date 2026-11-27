<?php
/**
 * @file app/Views/themes/default/partials/footer.php
 */

$footerInfo  = site_footer_info();
$socialLinks = site_social_links();
?>
<!-- Footer -->
<footer class="site-footer pt-8">

    <?php if ($footerInfo !== '' || $socialLinks !== []) : ?>
        <div class="space-y-3 pb-6 text-sm">

            <?php if ($footerInfo !== '') : ?>
                <p><?= nl2br(esc($footerInfo)) ?></p>
            <?php endif ?>

            <?php if ($socialLinks !== []) : ?>
                <ul class="flex gap-4" style="flex-wrap:wrap">
                    <?php foreach ($socialLinks as $link) : ?>
                        <li>
                            <a
                                href="<?= esc($link['url']) ?>"
                                target="_blank"
                                rel="noopener noreferrer me"
                            ><?= esc($link['label']) ?></a>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>

        </div>
    <?php endif ?>

    <div class="border-t border-gray-500/30 pt-4 flex items-center lex-nowrap whitespace-nowrap overflow-x-auto gap-x-2">
        <p><?= esc(site_copyright()) ?> Built with EmunCMS using Default Theme.</p>
        <p class="ml-auto">Page rendered in {elapsed_time} seconds</p>
    </div>
</footer>