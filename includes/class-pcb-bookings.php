<?php
class PCB_Bookings {
    private static $table_name;

    public static function init() {
        global $wpdb;
        self::$table_name = $wpdb->prefix . 'pcb_bookings';

        // Log table name for debugging
        error_log('PCB Table Name: ' . self::$table_name);
    }

    public static function create_booking($data) {
        global $wpdb;

        try {
            // Log the incoming data
            error_log('PCB Creating Booking - Data: ' . print_r($data, true));

            // Check if table exists
            $table_exists = $wpdb->get_var("SHOW TABLES LIKE '" . self::$table_name . "'");
            if (!$table_exists) {
                error_log('PCB Error: Table does not exist - ' . self::$table_name);
                throw new Exception('Booking table does not exist. Please deactivate and reactivate the plugin.');
            }

            // Check for overlapping bookings using strict comparison
            // A booking overlaps if:
            // 1. The new booking starts before an existing booking ends AND
            // 2. The new booking ends after an existing booking starts
            $existing_bookings = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM " . self::$table_name . "
                    WHERE booking_date = %s
                    AND court_number = %s
                    AND (
                        (start_time < %s AND end_time > %s) OR
                        (start_time < %s AND end_time > %s)
                    )",
                    $data['booking_date'],
                    $data['court_number'],
                    $data['end_time'],
                    $data['start_time'],
                    $data['end_time'],
                    $data['start_time']
                )
            );

            // Log the overlap check results
            error_log('PCB Overlap Check - Found bookings: ' . count($existing_bookings));
            foreach ($existing_bookings as $booking) {
                error_log('PCB Overlapping Booking: ' . print_r($booking, true));
            }

            if (!empty($existing_bookings)) {
                error_log('PCB Error: Overlapping booking detected');
                throw new Exception('This time slot is already booked');
            }

            $result = $wpdb->insert(
                self::$table_name,
                array(
                    'court_number' => $data['court_number'],
                    'booking_date' => $data['booking_date'],
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'full_name' => $data['full_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'total_price' => $data['total_price']
                ),
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d')
            );

            if ($result === false) {
                error_log('PCB Error: Database insert failed - ' . $wpdb->last_error);
                throw new Exception('Failed to save booking: ' . $wpdb->last_error);
            }

            error_log('PCB Success: Booking created with ID - ' . $wpdb->insert_id);
            return $wpdb->insert_id;
        } catch (Exception $e) {
            error_log('PCB Error: ' . $e->getMessage());
            error_log('PCB Error Stack Trace: ' . $e->getTraceAsString());
            throw $e;
        }
    }

    public static function delete_booking($booking_id) {
        global $wpdb;

        try {
            error_log('PCB: Attempting to delete booking ID - ' . $booking_id);

            $result = $wpdb->delete(
                self::$table_name,
                array('id' => $booking_id),
                array('%d')
            );

            if ($result === false) {
                error_log('PCB Error: Failed to delete booking - ' . $wpdb->last_error);
                return false;
            }

            error_log('PCB Success: Booking deleted - ID: ' . $booking_id);
            return true;
        } catch (Exception $e) {
            error_log('PCB Error: ' . $e->getMessage());
            error_log('PCB Error Stack Trace: ' . $e->getTraceAsString());
            return false;
        }
    }

    public static function get_bookings_by_date($date) {
        global $wpdb;

        try {
            return $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM " . self::$table_name . " WHERE booking_date = %s ORDER BY start_time ASC",
                    $date
                )
            );
        } catch (Exception $e) {
            error_log('PCB Error: ' . $e->getMessage());
            return array();
        }
    }
}