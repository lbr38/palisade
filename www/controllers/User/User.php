<?php

namespace Controllers\User;

use Exception;
use Controllers\Session;

class User
{
    /**
     *  Length of the passwords (bcrypt only uses the first 72 bytes of a password)
     */
    private const PASSWORD_MIN_LENGTH = 8;
    private const PASSWORD_MAX_LENGTH = 72;

    protected $model;

    public function __construct()
    {
        $this->model = new \Models\User\User();
    }

    /**
     *  Return the fingerprint of the password of the specified user, or null if the user does not exist
     *  The fingerprint is stored in the session at login: the sessions opened before a password change are no longer valid
     */
    public function getPasswordFingerprint(int $id): string|null
    {
        $hash = $this->model->getPassword($id);

        if ($hash === null) {
            return null;
        }

        return $this->fingerprint($hash);
    }

    /**
     *  Return the fingerprint of a password hash
     */
    protected function fingerprint(string $hash): string
    {
        return hash('sha256', $hash);
    }

    /**
     *  Change the password of the specified user
     *  The current session is kept (with a new Id), the other sessions of the user are logged out
     */
    public function changePassword(int $id, string $currentPassword, string $newPassword, string $newPasswordConfirm): void
    {
        $hash = $this->model->getPassword($id);

        if ($hash === null) {
            throw new Exception('Unknown user');
        }

        if (!password_verify($currentPassword, $hash)) {
            throw new Exception('Current password is invalid');
        }

        if ($newPassword !== $newPasswordConfirm) {
            throw new Exception('New password and password confirm are different');
        }

        if (strlen($newPassword) < self::PASSWORD_MIN_LENGTH) {
            throw new Exception('New password must contain at least ' . self::PASSWORD_MIN_LENGTH . ' characters');
        }

        if (strlen($newPassword) > self::PASSWORD_MAX_LENGTH) {
            throw new Exception('New password must not exceed ' . self::PASSWORD_MAX_LENGTH . ' characters');
        }

        // bcrypt does not support the null character
        if (str_contains($newPassword, "\0")) {
            throw new Exception('New password contains an invalid character');
        }

        if (password_verify($newPassword, $hash)) {
            throw new Exception('New password must be different from the current one');
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $this->model->updatePassword($id, $newHash);

        /**
         *  Keep the current session with a new Id and the fingerprint of the new password
         *  The password is changed from the userspace panel: the anti-CSRF token of the page (logout form) remains valid
         */
        Session::regenerate(false);
        Session::set(['password_fingerprint' => $this->fingerprint($newHash)]);
    }
}
