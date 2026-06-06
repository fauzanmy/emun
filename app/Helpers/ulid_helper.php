<?php

function generate_ulid(): string
{
    return strtoupper(bin2hex(random_bytes(13)));
}