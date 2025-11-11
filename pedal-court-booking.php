<?php
/**
 * Plugin Name: Pedal Court Booking
 * Description: A booking system for Pedal Court with WhatsApp integration
 * Version: 2.1.8
 * Author: Arslan Razzaq
 * Text Domain: pedal-court-booking
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('PCB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PCB_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PCB_VERSION', '2.1.8');

// Include necessary files
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-activator.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-api.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-bookings.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-settings.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-admin.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-email-handler.php'; // Added include for email handler


class PedalCourtBooking {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_shortcode('pedal_court_booking', array($this, 'render_booking_form'));

        // Add AJAX handlers
        add_action('wp_ajax_pcb_create_booking', array($this, 'handle_create_booking'));
        add_action('wp_ajax_nopriv_pcb_create_booking', array($this, 'handle_create_booking'));
    }

    public function init() {
        // Initialize the plugin
        PCB_API::init();
        PCB_Bookings::init();
        PCB_Settings::get_instance();
        PCB_Admin::get_instance();

        // Log plugin initialization
        error_log('PCB Plugin Version ' . PCB_VERSION . ' initialized');
    }

    public function enqueue_scripts() {
        // Enqueue only on pages with our shortcode
        global $post;
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'pedal_court_booking')) {
            wp_enqueue_script('jquery');
            wp_enqueue_script('jquery-ui-core');
            wp_enqueue_script('jquery-ui-datepicker');
            wp_enqueue_style('jquery-ui', 'https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css');

            wp_enqueue_style(
                'pedal-court-booking',
                PCB_PLUGIN_URL . 'assets/css/booking.css',
                array(),
                PCB_VERSION
            );

            wp_enqueue_script(
                'pedal-court-booking',
                PCB_PLUGIN_URL . 'assets/js/booking.js',
                array('jquery', 'jquery-ui-datepicker'),
                PCB_VERSION,
                true
            );

            // Get current rates from settings
            $rates = PCB_Settings::get_rates();

            wp_localize_script('pedal-court-booking', 'pcbSettings', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('pcb_booking_nonce'),
                'rates' => $rates
            ));
        }
    }

    public function handle_create_booking() {
        try {
            error_log('PCB: Starting booking creation process');

            if (!check_ajax_referer('pcb_booking_nonce', 'nonce', false)) {
                error_log('PCB Error: Invalid nonce');
                wp_send_json_error('Security verification failed. Please refresh the page and try again.', 403);
                return;
            }

            $booking_data = array(
                'court_number' => sanitize_text_field($_POST['court_number']),
                'booking_date' => sanitize_text_field($_POST['booking_date']),
                'start_time' => sanitize_text_field($_POST['start_time']),
                'end_time' => sanitize_text_field($_POST['end_time']),
                'full_name' => sanitize_text_field($_POST['full_name']),
                'email' => sanitize_email($_POST['email']),
                'phone' => sanitize_text_field($_POST['phone']),
                'total_price' => intval($_POST['total_price'])
            );

            error_log('PCB: Received booking data - ' . print_r($booking_data, true));

            // Validate required fields
            foreach ($booking_data as $key => $value) {
                if (empty($value)) {
                    error_log('PCB Error: Missing required field - ' . $key);
                    wp_send_json_error("Missing required field: $key", 400);
                    return;
                }
            }

            // Only validate current time for today's bookings
            if ($booking_data['booking_date'] === date('Y-m-d')) {
                $current_time = current_time('H:i');
                if ($booking_data['start_time'] <= $current_time) {
                    error_log('PCB Error: Invalid time for today - Current: ' . $current_time . ', Selected: ' . $booking_data['start_time']);
                    wp_send_json_error('Cannot book past time slots for today', 400);
                    return;
                }
            }

            // Create booking
            $booking_id = PCB_Bookings::create_booking($booking_data);

            if ($booking_id) {
                // Send email notifications
                PCB_Email_Handler::send_user_confirmation($booking_data);
                PCB_Email_Handler::send_admin_notification($booking_data);

                error_log('PCB Success: Booking created successfully with ID - ' . $booking_id);
                wp_send_json_success(array(
                    'id' => $booking_id,
                    'message' => 'Booking created successfully'
                ));
            } else {
                error_log('PCB Error: Failed to create booking');
                wp_send_json_error('Failed to create booking', 500);
            }

        } catch (Exception $e) {
            error_log('PCB Error: ' . $e->getMessage());
            error_log('PCB Error Stack Trace: ' . $e->getTraceAsString());
            wp_send_json_error($e->getMessage(), 500);
        }

        wp_die();
    }

    public function render_booking_form() {
        ob_start();
        include PCB_PLUGIN_DIR . 'includes/templates/booking-form.php';
        return ob_get_clean();
    }
}

// Initialize the plugin
function pedal_court_booking() {
    return PedalCourtBooking::get_instance();
}

pedal_court_booking();

// Activation hook
register_activation_hook(__FILE__, array('PCB_Activator', 'activate'));

// Add AJAX handlers for get_bookings
add_action('wp_ajax_pcb_get_bookings', array('PCB_API', 'get_bookings'));
add_action('wp_ajax_nopriv_pcb_get_bookings', array('PCB_API', 'get_bookings'));

?>