<?php
/**
 * @file app/Helpers/ulid_helper.php
 *
 */
function generate_ulid(): string
{
    return strtoupper(bin2hex(random_bytes(13)));
}