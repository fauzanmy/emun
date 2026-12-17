<?php

declare(strict_types=1);

namespace App\Libraries\Accounts;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

class AccountActivation
{
    private const IDENTITY_TYPE = 'email_activation';

    private const TOKEN_LIFETIME = 86400; // 24 hours

    private UserIdentityModel $identityModel;

    private UserModel $userModel;

    private $db;

    private string $usersTable;

    private string $identitiesTable;

    public function __construct()
    {
        $authConfig = config('Auth');

        // Use the same database group as Shield.
        $this->db = db_connect($authConfig->DBGroup);

        $this->usersTable      = $authConfig->tables['users'];
        $this->identitiesTable = $authConfig->tables['identities'];

        $this->identityModel = new UserIdentityModel();
        $this->userModel     = new UserModel();
    }

    /**
     * Create or replace an activation token.
     *
     * Locks the user row to serialize concurrent
     * activation and resend requests.
     *
     * Only the SHA-256 hash is stored in the database.
     */
    public function createToken(User $user): string
    {
        if ($user->id === null) {
            throw new InvalidArgumentException(
                'Cannot create an activation token for an unsaved user.'
            );
        }

        $transactionStarted = false;

        try {
            if (! $this->db->transBegin()) {
                throw new RuntimeException(
                    'Unable to start activation token transaction.'
                );
            }

            $transactionStarted = true;

            $userId = (int) $user->id;

            // Lock user first.
            $this->lockUserRow($userId);

            // Re-fetch user after acquiring the lock.
            $currentUser = $this->userModel->findById($userId);

            if ($currentUser === null) {
                throw new RuntimeException('User not found.');
            }

            if ($currentUser->active) {
                throw new LogicException(
                    'Cannot create an activation token for an active user.'
                );
            }

            $token = bin2hex(random_bytes(32));

            // Replace any previous activation token.
            $this->identityModel->deleteIdentitiesByType(
                $currentUser,
                self::IDENTITY_TYPE
            );

            // Store only the token hash.
            $this->identityModel->create([
                'user_id' => $currentUser->id,
                'type'    => self::IDENTITY_TYPE,
                'secret'  => hash('sha256', $token),
                'expires' => Time::now()->addSeconds(self::TOKEN_LIFETIME),
            ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException(
                    'Unable to create activation token.'
                );
            }

            if (! $this->db->transCommit()) {
                throw new RuntimeException(
                    'Unable to commit activation token transaction.'
                );
            }

            $transactionStarted = false;

            return $token;
        } catch (Throwable $e) {
            if ($transactionStarted) {
                $this->db->transRollback();
            }

            throw $e;
        }
    }

    /**
     * Find an inactive user using a valid activation token.
     *
     * Used for GET confirmation only.
     * This method does not activate the account.
     */
    public function findValidUser(string $token): ?User
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }

        $identity = $this->identityModel->getIdentityBySecret(
            self::IDENTITY_TYPE,
            hash('sha256', $token)
        );

        if ($identity === null || $identity->expires === null) {
            return null;
        }

        if ($identity->expires->getTimestamp() <= Time::now()->getTimestamp()) {
            return null;
        }

        $user = $this->userModel->findById($identity->user_id);

        if ($user === null || $user->active) {
            return null;
        }

        return $user;
    }

    /**
     * Activate an account using a valid activation token.
     *
     * Locks the user and identity rows to prevent
     * concurrent activation and token replacement.
     */
    public function activateWithToken(string $token): bool
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }

        $tokenHash          = hash('sha256', $token);
        $transactionStarted = false;

        try {
            if (! $this->db->transBegin()) {
                throw new RuntimeException(
                    'Unable to start account activation transaction.'
                );
            }

            $transactionStarted = true;

            // Initial lookup to identify the user.
            $identity = $this->identityModel->getIdentityBySecret(
                self::IDENTITY_TYPE,
                $tokenHash
            );

            if ($identity === null) {
                $this->db->transRollback();
                $transactionStarted = false;

                return false;
            }

            $userId = (int) $identity->user_id;

            // Lock order must match createToken(): user first.
            $this->lockUserRow($userId);

            // Lock the exact activation identity.
            if (! $this->lockIdentityRow($userId, $tokenHash)) {
                $this->db->transRollback();
                $transactionStarted = false;

                return false;
            }

            // Re-fetch identity after acquiring both locks.
            $identity = $this->identityModel->getIdentityBySecret(
                self::IDENTITY_TYPE,
                $tokenHash
            );

            if ($identity === null || $identity->expires === null) {
                $this->db->transRollback();
                $transactionStarted = false;

                return false;
            }

            if ($identity->expires->getTimestamp() <= Time::now()->getTimestamp()) {
                $this->db->transRollback();
                $transactionStarted = false;

                return false;
            }

            // Re-fetch user after acquiring the lock.
            $user = $this->userModel->findById($userId);

            if ($user === null || $user->active) {
                $this->db->transRollback();
                $transactionStarted = false;

                return false;
            }

            // Activate through Shield.
            $this->userModel->activate($user);

            // Consume the activation token.
            $this->consumeToken($user);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException(
                    'Account activation transaction failed.'
                );
            }

            if (! $this->db->transCommit()) {
                throw new RuntimeException(
                    'Unable to commit account activation.'
                );
            }

            $transactionStarted = false;

            return true;
        } catch (Throwable $e) {
            if ($transactionStarted) {
                $this->db->transRollback();
            }

            throw $e;
        }
    }

    /**
     * Consume activation tokens for a user.
     */
    public function consumeToken(User $user): void
    {
        if ($user->id === null) {
            throw new InvalidArgumentException(
                'Cannot consume a token for an unsaved user.'
            );
        }

        $this->identityModel->deleteIdentitiesByType(
            $user,
            self::IDENTITY_TYPE
        );
    }

    /**
     * Send an account activation email.
     *
     * Token creation is committed before sending the email.
     * A failed email delivery does not activate the account.
     */
    public function sendActivationEmail(User $user): bool
    {
        $token = $this->createToken($user);

        $activationUrl = url_to(
            'auth.activate.show',
            $token
        );

        $email = service('email');

        $email->clear(true);
        $email->setTo($user->email);
        $email->setSubject('Activate Your Emun Account');

        $message = view('emails/account_activation', [
            'username'      => $user->username,
            'activationUrl' => $activationUrl,
        ]);

        $email->setMessage($message);

        return $email->send();
    }

    /**
     * Lock a user row for the current transaction.
     */
    private function lockUserRow(int $userId): void
    {
        $table = $this->db->protectIdentifiers($this->usersTable);

        $result = $this->db->query(
            "SELECT id FROM {$table} WHERE id = ? FOR UPDATE",
            [$userId]
        );

        if ($result->getRowArray() === null) {
            throw new RuntimeException('User not found.');
        }
    }

    /**
     * Lock an activation identity row.
     *
     * Returns false if the token was already removed
     * or replaced by another request.
     */
    private function lockIdentityRow(
        int $userId,
        string $tokenHash
    ): bool {
        $table = $this->db->protectIdentifiers($this->identitiesTable);

        $result = $this->db->query(
            "SELECT id FROM {$table}
             WHERE user_id = ?
             AND type = ?
             AND secret = ?
             FOR UPDATE",
            [
                $userId,
                self::IDENTITY_TYPE,
                $tokenHash,
            ]
        );

        return $result->getRowArray() !== null;
    }
}
