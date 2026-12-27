/**
 *  Event: change the password of the user (userspace panel)
 */
$(document).on('submit','#user-change-password',function (event) {
    event.preventDefault();

    var form = $(this);

    ajaxRequest(
        // Controller:
        'user',
        // Action:
        'change-password',
        // Data:
        {
            currentPassword: form.find('input[name=current-password]').val(),
            newPassword: form.find('input[name=new-password]').val(),
            newPasswordConfirm: form.find('input[name=new-password-confirm]').val()
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(() => {
        // Do not keep the passwords in the form
        form.trigger('reset');
    }).catch(() => {
        // The error has already been printed
    });
});
