jQuery(document).ready(function($) {
    $('#send_otp_btn').on('click', function(e) {
        e.preventDefault();
        const phone = $('#otp_phone').val();
        $.post(otp_ajax.ajax_url, {
            action: 'send_otp',
            phone: phone
        }, function(response) {
            $('#otp_response_msg').text(response.message);
            if (response.success) {
                $('#otp_verification_section').show();
            }
        });
    });

    $('#verify_otp_btn').on('click', function(e) {
        e.preventDefault();
        const phone = $('#otp_phone').val();
        const otp = $('#otp_input').val();
        $.post(otp_ajax.ajax_url, {
            action: 'verify_otp',
            phone: phone,
            otp: otp
        }, function(response) {
            $('#otp_response_msg').text(response.message);
            if (response.success) {
                location.reload(); // logged in or registered
            }
        });
    });
});