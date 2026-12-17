<?php
/**
 *  Change the password of the user (userspace panel)
 */
if ($action == 'change-password' && isset($_POST['currentPassword'], $_POST['newPassword'], $_POST['newPasswordConfirm'])) {
    try {
        if (!is_string($_POST['currentPassword']) || !is_string($_POST['newPassword']) || !is_string($_POST['newPasswordConfirm'])) {
            throw new Exception('Invalid password');
        }

        $userController = new \Controllers\User\User();
        $userController->changePassword((int) $_SESSION['id'], $_POST['currentPassword'], $_POST['newPassword'], $_POST['newPasswordConfirm']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'New password saved');
}

response(HTTP_BAD_REQUEST, 'Invalid action');
