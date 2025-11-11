<?php
/**
 * Email Handler Class
 */
class PCB_Email_Handler {
    /**
     * Send booking confirmation email to user
     */
    public static function send_user_confirmation($booking_data) {
        error_log('PCB: Attempting to send user confirmation email to: ' . $booking_data['email']);

        $to = $booking_data['email'];
        $subject = 'Your Court Booking Confirmation';

        // Get formatted time
        $start_time = date('h:i A', strtotime($booking_data['start_time']));
        $end_time = date('h:i A', strtotime($booking_data['end_time']));

        $message = self::get_user_email_template($booking_data, $start_time, $end_time);
        $headers = array('Content-Type: text/html; charset=UTF-8');

        $sent = wp_mail($to, $subject, $message, $headers);

        if ($sent) {
            error_log('PCB: Successfully sent confirmation email to user: ' . $booking_data['email']);
        } else {
            error_log('PCB Error: Failed to send confirmation email to user: ' . $booking_data['email']);
        }

        return $sent;
    }

    /**
     * Send notification email to admin
     */
    public static function send_admin_notification($booking_data) {
        error_log('PCB: Attempting to send admin notification email');

        $admin_email = get_option('admin_email');
        $subject = 'New Court Booking Received';

        // Get formatted time
        $start_time = date('h:i A', strtotime($booking_data['start_time']));
        $end_time = date('h:i A', strtotime($booking_data['end_time']));

        $message = self::get_admin_email_template($booking_data, $start_time, $end_time);
        $headers = array('Content-Type: text/html; charset=UTF-8');

        $sent = wp_mail($admin_email, $subject, $message, $headers);

        if ($sent) {
            error_log('PCB: Successfully sent notification email to admin: ' . $admin_email);
        } else {
            error_log('PCB Error: Failed to send notification email to admin: ' . $admin_email);
        }

        return $sent;
    }

    /**
     * Get HTML template for user email
     */
    private static function get_user_email_template($booking_data, $start_time, $end_time) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #2c5282; color: white; padding: 20px; text-align: center; }
                .booking-details { background: #f7fafc; padding: 20px; margin: 20px 0; }
                .bank-details { background: #f7fafc; padding: 20px; margin: 20px 0; }
                .footer { text-align: center; padding: 20px; font-size: 0.9em; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>Booking Confirmation</h1>
                </div>

                <p>Dear <?php echo esc_html($booking_data['full_name']); ?>,</p>

                <p>Thank you for your booking. Here are your booking details:</p>

                <div class="booking-details">
                    <p><strong>Court:</strong> <?php echo esc_html($booking_data['court_number']); ?></p>
                    <p><strong>Date:</strong> <?php echo esc_html($booking_data['booking_date']); ?></p>
                    <p><strong>Time:</strong> <?php echo esc_html($start_time); ?> - <?php echo esc_html($end_time); ?></p>
                    <p><strong>Total Price:</strong> PKR <?php echo number_format($booking_data['total_price']); ?></p>
                </div>

                <div class="bank-details">
                    <h3>Payment Instructions</h3>
                    <p>To confirm your booking, please transfer 50% advance payment to:</p>
                    <p><strong>Bank:</strong> Meezan Bank</p>
                    <p><strong>Account Title:</strong> PADEL PAD</p>
                    <p><strong>Account Number:</strong> 02530111287967</p>
                    <p><strong>IBAN:</strong> PK80MEZN0002530111287967</p>
                    <p>Please send the payment screenshot via WhatsApp for confirmation.</p>
                </div>

                <div class="footer">
                    <p>If you have any questions, please don't hesitate to contact us.</p>
                </div>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    /**
     * Get HTML template for admin email
     */
    private static function get_admin_email_template($booking_data, $start_time, $end_time) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #2c5282; color: white; padding: 20px; text-align: center; }
                .booking-details { background: #f7fafc; padding: 20px; margin: 20px 0; }
                .customer-details { background: #f7fafc; padding: 20px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>New Booking Received</h1>
                </div>

                <div class="booking-details">
                    <h3>Booking Details</h3>
                    <p><strong>Court:</strong> <?php echo esc_html($booking_data['court_number']); ?></p>
                    <p><strong>Date:</strong> <?php echo esc_html($booking_data['booking_date']); ?></p>
                    <p><strong>Time:</strong> <?php echo esc_html($start_time); ?> - <?php echo esc_html($end_time); ?></p>
                    <p><strong>Total Price:</strong> PKR <?php echo number_format($booking_data['total_price']); ?></p>
                </div>

                <div class="customer-details">
                    <h3>Customer Information</h3>
                    <p><strong>Name:</strong> <?php echo esc_html($booking_data['full_name']); ?></p>
                    <p><strong>Email:</strong> <?php echo esc_html($booking_data['email']); ?></p>
                    <p><strong>Phone:</strong> <?php echo esc_html($booking_data['phone']); ?></p>
                </div>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
}