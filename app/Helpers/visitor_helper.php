<?php

/**
 * Visitor helpers for public pages.
 *
 * Use these instead of auth()->loggedIn() / auth()->user() in public
 * views and services: they give the same answer, but never start a
 * session for a guest, so guest pages stay cookie-free and cacheable.
 */

use App\Libraries\Auth\AuthCookies;
use CodeIgniter\Shield\Entities\User;

if (! function_exists('emun_logged_in')) {
	function emun_logged_in(): bool
	{
		return AuthCookies::mayBeSignedIn() && auth()->loggedIn();
	}
}

if (! function_exists('emun_user')) {
	function emun_user(): ?User
	{
		return emun_logged_in() ? auth()->user() : null;
	}
}
