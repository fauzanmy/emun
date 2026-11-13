<?php

/**
 * @var bool        $valid
 * @var string|null $token
 * @var string|null $username
 */

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activate Account - Emun</title>
</head>
<body>

<main>
    <?php if ($valid): ?>

        <h1>Activate Your Account</h1>

        <p>
            Hello <?= esc($username) ?>.
            Your Emun account is ready to be activated.
        </p>

        <p>
            Click the button below to confirm your account activation.
        </p>

        <form action="<?= url_to('auth.activate') ?>" method="post">
            <?= csrf_field() ?>

            <input
                type="hidden"
                name="token"
                value="<?= esc($token) ?>"
            >

            <button type="submit">
                Activate My Account
            </button>
        </form>

    <?php else: ?>

        <h1>Activation Link Invalid</h1>

        <p>
            This activation link is invalid, expired,
            or has already been used.
        </p>

        <p>
            Please contact the administrator if you need
            a new activation link.
        </p>

    <?php endif; ?>
</main>

</body>
</html>
