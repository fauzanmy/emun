<?php

/**
 * @var string $activationUrl
 * @var string $username
 */

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Activate Your Emun Account</title>
</head>
<body>
    <h2>Welcome to Emun</h2>

    <p>Hello <?= esc($username) ?>,</p>

    <p>
        Your account has been created. Please activate your
        account by clicking the link below.
    </p>

    <p>
        <a href="<?= esc($activationUrl) ?>">
            Activate My Account
        </a>
    </p>

    <p>
        This activation link will expire in 24 hours.
    </p>

    <p>
        If you did not expect this email, you can ignore it.
    </p>
</body>
</html>
