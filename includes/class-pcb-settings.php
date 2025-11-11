<?php
class PCB_Settings {
    private static $instance = null;
    private static $option_name = 'pcb_settings';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function add_settings_page() {
        add_menu_page(
            'Pedal Court Settings',
            'Pedal Court',
            'manage_options',
            'pedal-court-settings',
            array($this, 'render_settings_page'),
            'dashicons-calendar-alt'
        );
    }

    public function register_settings() {
        register_setting('pcb_settings_group', self::$option_name);

        // Courts Section
        add_settings_section(
            'pcb_courts_section',
            'Courts Settings',
            null,
            'pedal-court-settings'
        );

        add_settings_field(
            'court_1_enabled',
            'Court 1',
            array($this, 'render_court_field'),
            'pedal-court-settings',
            'pcb_courts_section',
            array('key' => 'court_1_enabled')
        );

        add_settings_field(
            'court_2_enabled',
            'Court 2',
            array($this, 'render_court_field'),
            'pedal-court-settings',
            'pcb_courts_section',
            array('key' => 'court_2_enabled')
        );

        // Pricing Section
        add_settings_section(
            'pcb_pricing_section',
            'Pricing Settings',
            null,
            'pedal-court-settings'
        );

        add_settings_field(
            'morning_rate',
            'Morning Rate (4:00 AM to 4:00 PM)',
            array($this, 'render_rate_field'),
            'pedal-court-settings',
            'pcb_pricing_section',
            array('key' => 'morning_rate')
        );

        add_settings_field(
            'evening_rate',
            'Evening Rate (4:00 PM to 4:00 AM)',
            array($this, 'render_rate_field'),
            'pedal-court-settings',
            'pcb_pricing_section',
            array('key' => 'evening_rate')
        );

        // Redirect Section
        add_settings_section(
            'pcb_redirect_section',
            'Redirect Settings',
            null,
            'pedal-court-settings'
        );

        add_settings_field(
            'redirect_url',
            'Redirect URL',
            array($this, 'render_redirect_field'),
            'pedal-court-settings',
            'pcb_redirect_section',
            array('key' => 'redirect_url')
        );
    }

    public function render_rate_field($args) {
        $options = get_option(self::$option_name, array(
            'morning_rate' => 4000,
            'evening_rate' => 3000,
            'redirect_url' => 'https://wa.me/{phone}?text={booking_details}'
        ));
        $value = isset($options[$args['key']]) ? $options[$args['key']] : '';
        ?>
        <input type="number" 
               name="<?php echo self::$option_name; ?>[<?php echo $args['key']; ?>]" 
               value="<?php echo esc_attr($value); ?>" 
               class="regular-text"
               min="0"
               step="100">
        <p class="description">Price in PKR per 30-minute slot</p>
        <?php
    }

    public function render_redirect_field($args) {
        $options = get_option(self::$option_name, array(
            'morning_rate' => 4000,
            'evening_rate' => 3000,
            'redirect_url' => 'https://wa.me/{phone}?text={booking_details}'
        ));
        $value = isset($options[$args['key']]) ? $options[$args['key']] : '';
        ?>
        <input type="text" 
               name="<?php echo self::$option_name; ?>[<?php echo $args['key']; ?>]" 
               value="<?php echo esc_attr($value); ?>" 
               class="regular-text">
        <p class="description">
            URL where users will be redirected after booking. Use these placeholders:<br>
            {phone} - Customer's phone number<br>
            {booking_details} - Booking information<br>
            Example: https://wa.me/{phone}?text={booking_details}
        </p>
        <?php
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form action="options.php" method="post">
                <?php
                settings_fields('pcb_settings_group');
                do_settings_sections('pedal-court-settings');
                submit_button('Save Settings');
                ?>
            </form>
        </div>
        <?php
    }

    public function render_court_field($args) {
        $options = get_option(self::$option_name, array(
            'court_1_enabled' => 'yes',
            'court_2_enabled' => 'yes'
        ));
        $value = isset($options[$args['key']]) ? $options[$args['key']] : 'yes';
        ?>
        <select name="<?php echo self::$option_name; ?>[<?php echo $args['key']; ?>]">
            <option value="yes" <?php selected($value, 'yes'); ?>>Enabled</option>
            <option value="no" <?php selected($value, 'no'); ?>>Disabled</option>
        </select>
        <?php
    }

    public static function get_rates() {
        $options = get_option(self::$option_name, array(
            'morning_rate' => 4000,
            'evening_rate' => 3000,
            'redirect_url' => 'https://wa.me/{phone}?text={booking_details}',
            'court_1_enabled' => 'yes',
            'court_2_enabled' => 'yes'
        ));
        return array(
            'morning' => intval($options['morning_rate']),
            'evening' => intval($options['evening_rate']),
            'redirect_url' => $options['redirect_url']
        );
    }
}