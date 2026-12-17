<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\Accounts\AccountActivation;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

class AccountActivationController extends BaseController
{
    /**
     * Display the account activation confirmation page.
     */
    public function show(string $token): string
    {
        $activation = new AccountActivation();
        $user       = $activation->findValidUser($token);

        if ($user === null) {
            return view('auth/activate-account', [
                'valid' => false,
                'token' => null,
            ]);
        }

        return view('auth/activate-account', [
            'valid'    => true,
            'token'    => $token,
            'username' => $user->username,
        ]);
    }

    /**
     * Activate an account using a valid activation token.
     */
    public function activate(): RedirectResponse
    {
        $token = (string) $this->request->getPost('token');

        try {
            $activation = new AccountActivation();

            $activated = $activation->activateWithToken($token);

            if (! $activated) {
                return redirect()
                    ->to(url_to('login'))
                    ->with('error', 'Invalid or expired activation link.');
            }

            return redirect()
                ->to(url_to('login'))
                ->with(
                    'success',
                    'Your account has been activated. You can now log in.'
                );
        } catch (Throwable $e) {
            log_message('error', 'Account activation failed: {message}', [
                'message' => $e->getMessage(),
            ]);

            return redirect()
                ->to(url_to('login'))
                ->with(
                    'error',
                    'An error occurred while activating your account.'
                );
        }
    }
}
