
<?php
class PCB_API {
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }

    public static function verify_api_key($request) {
        $api_key = $request->get_header('X-API-Key');
        $stored_key = get_option('pcb_api_key');
        return $api_key === $stored_key;
        add_action('rest_api_init', array(__CLASS__, 'add_cors_security_headers'));
    }

    public static function add_cors_security_headers() {
        remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
        add_filter('rest_pre_serve_request', function($value) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            return $value;
        });
    }

    public static function register_routes() {
        // Generate API key if not exists
        if (!get_option('pcb_api_key')) {
            update_option('pcb_api_key', wp_generate_password(32, false));
        }

        // Settings endpoints
        register_rest_route('pedal-court/v1', '/settings', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array(__CLASS__, 'get_settings'),
            'permission_callback' => array(__CLASS__, 'verify_api_key'),
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array(__CLASS__, 'get_settings'),
                'permission_callback' => array(__CLASS__, 'check_admin_permissions'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array(__CLASS__, 'update_settings'),
                'permission_callback' => array(__CLASS__, 'check_admin_permissions'),
            ),
        ));

        // Get all bookings
        register_rest_route('pedal-court/v1', '/bookings', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array(__CLASS__, 'get_bookings'),
                'permission_callback' => '__return_true',
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array(__CLASS__, 'create_booking'),
                'permission_callback' => '__return_true',
            ),
        ));

        // Get available slots
        register_rest_route('pedal-court/v1', '/available-slots', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array(__CLASS__, 'get_available_slots'),
            'permission_callback' => '__return_true',
        ));

        // Get court settings
        register_rest_route('pedal-court/v1', '/courts', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array(__CLASS__, 'get_courts'),
            'permission_callback' => '__return_true',
        ));
    }

    public static function get_bookings($request) {
        $date = sanitize_text_field($request->get_param('date'));
        $bookings = PCB_Bookings::get_bookings_by_date($date);
        
        // Convert times to 12-hour format
        foreach ($bookings as &$booking) {
            $booking->display_start_time = date('h:i A', strtotime($booking->start_time));
            $booking->display_end_time = date('h:i A', strtotime($booking->end_time));
        }
        
        return new WP_REST_Response($bookings, 200);
    }

    public static function create_booking($request) {
        try {
            $data = $request->get_json_params();
            $required_fields = array('court_number', 'booking_date', 'start_time', 'end_time', 'full_name', 'email', 'phone', 'total_price');
            
            foreach ($required_fields as $field) {
                if (empty($data[$field])) {
                    return new WP_Error('missing_field', sprintf('Missing required field: %s', $field), array('status' => 400));
                }
            }

            if ($data['booking_date'] === date('Y-m-d')) {
                $current_time = current_time('H:i');
                if ($data['start_time'] <= $current_time) {
                    return new WP_Error('invalid_time', 'Cannot book past time slots for today', array('status' => 400));
                }
            }

            $booking_id = PCB_Bookings::create_booking($data);
            
            if ($booking_id) {
                return new WP_REST_Response(
                    array(
                        'id' => $booking_id,
                        'message' => 'Booking created successfully'
                    ),
                    201
                );
            }

            return new WP_Error('booking_failed', 'Failed to create booking', array('status' => 500));
        } catch (Exception $e) {
            return new WP_Error('booking_error', $e->getMessage(), array('status' => 500));
        }
    }

    public static function get_available_slots($request) {
        $date = sanitize_text_field($request->get_param('date'));
        $court = intval($request->get_param('court'));
        
        $booked_slots = PCB_Bookings::get_bookings_by_date($date);
        $all_slots = self::generate_time_slots();
        
        foreach ($booked_slots as $booking) {
            if ($booking->court_number == $court) {
                $start_idx = array_search($booking->start_time, array_column($all_slots, 'time'));
                $end_idx = array_search($booking->end_time, array_column($all_slots, 'time'));
                
                for ($i = $start_idx; $i < $end_idx; $i++) {
                    $all_slots[$i]['available'] = false;
                }
            }
        }
        
        return new WP_REST_Response($all_slots, 200);
    }

    public static function get_courts($request) {
        $settings = get_option('pcb_settings');
        $courts = array(
            array(
                'id' => 1,
                'name' => 'Court 1',
                'enabled' => !empty($settings['court_1_enabled']),
                'morning_rate' => $settings['morning_rate'] ?? 0,
                'evening_rate' => $settings['evening_rate'] ?? 0
            ),
            array(
                'id' => 2,
                'name' => 'Court 2',
                'enabled' => !empty($settings['court_2_enabled']),
                'morning_rate' => $settings['morning_rate'] ?? 0,
                'evening_rate' => $settings['evening_rate'] ?? 0
            )
        );
        
        return new WP_REST_Response($courts, 200);
    }

    public static function check_admin_permissions() {
        return current_user_can('manage_options');
    }

    public static function get_settings($request) {
        $settings = get_option('pcb_settings', array(
            'court_1_enabled' => 'yes',
            'court_2_enabled' => 'yes',
            'morning_rate' => 4000,
            'evening_rate' => 3000,
            'redirect_url' => 'https://wa.me/{phone}?text={booking_details}'
        ));
        
        return new WP_REST_Response($settings, 200);
    }

    public static function update_settings($request) {
        $data = $request->get_json_params();
        
        $valid_keys = array(
            'court_1_enabled',
            'court_2_enabled',
            'morning_rate',
            'evening_rate',
            'redirect_url'
        );

        $settings = array();
        foreach ($valid_keys as $key) {
            if (isset($data[$key])) {
                $settings[$key] = sanitize_text_field($data[$key]);
            }
        }

        if (empty($settings)) {
            return new WP_Error('invalid_settings', 'No valid settings provided', array('status' => 400));
        }

        $current_settings = get_option('pcb_settings', array());
        $updated_settings = array_merge($current_settings, $settings);
        
        if (update_option('pcb_settings', $updated_settings)) {
            return new WP_REST_Response($updated_settings, 200);
        }

        return new WP_Error('settings_update_failed', 'Failed to update settings', array('status' => 500));
    }

    private static function generate_time_slots() {
        $slots = array();
        $start = strtotime('04:00:00');
        $end = strtotime('04:00:00 +1 day');
        
        while ($start < $end) {
            $slots[] = array(
                'time' => date('H:i', $start), // Keep 24-hour format for internal use
                'display_time' => date('h:i A', $start), // Add 12-hour format for display
                'available' => true
            );
            $start = strtotime('+30 minutes', $start);
        }
        
        return $slots;
    }
}
