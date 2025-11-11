<?php
class PCB_Admin {
    private static $instance = null;
    private $items_per_page = 20;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu_pages'));
        add_action('admin_post_delete_booking', array($this, 'handle_delete_booking'));
    }

    public function add_menu_pages() {
        add_submenu_page(
            'pedal-court-settings',
            'Bookings',
            'Bookings',
            'manage_options',
            'pedal-court-bookings',
            array($this, 'render_bookings_page')
        );

        // Add new submenu for revenue tracking
        add_submenu_page(
            'pedal-court-settings',
            'Revenue Report',
            'Revenue Report',
            'manage_options',
            'pedal-court-revenue',
            array($this, 'render_revenue_page')
        );
    }

    private function get_date_wise_revenue($start_date = null, $end_date = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'pcb_bookings';

        $where_clause = "1=1";
        $query_params = array();

        if ($start_date) {
            $where_clause .= " AND booking_date >= %s";
            $query_params[] = $start_date;
        }

        if ($end_date) {
            $where_clause .= " AND booking_date <= %s";
            $query_params[] = $end_date;
        }

        $query = "SELECT booking_date, SUM(total_price) as daily_revenue, COUNT(*) as bookings_count 
                 FROM $table_name 
                 WHERE $where_clause 
                 GROUP BY booking_date 
                 ORDER BY booking_date DESC";

        if (!empty($query_params)) {
            $query = $wpdb->prepare($query, $query_params);
        }

        return $wpdb->get_results($query);
    }

    public function render_revenue_page() {
        // Get filter dates
        $start_date = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : date('Y-m-d', strtotime('-30 days'));
        $end_date = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : date('Y-m-d');

        // Get revenue data
        $revenue_data = $this->get_date_wise_revenue($start_date, $end_date);

        // Calculate totals
        $total_revenue = 0;
        $total_bookings = 0;
        foreach ($revenue_data as $data) {
            $total_revenue += $data->daily_revenue;
            $total_bookings += $data->bookings_count;
        }

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Revenue Report', 'pedal-court-booking'); ?></h1>

            <!-- Date Filter Form -->
            <div class="tablenav top">
                <form method="get" class="alignleft actions">
                    <input type="hidden" name="page" value="pedal-court-revenue">
                    <input type="date" name="start_date" value="<?php echo esc_attr($start_date); ?>">
                    <input type="date" name="end_date" value="<?php echo esc_attr($end_date); ?>">
                    <input type="submit" class="button" value="<?php esc_attr_e('Filter', 'pedal-court-booking'); ?>">
                </form>
            </div>

            <!-- Summary Box -->
            <div class="postbox">
                <div class="inside">
                    <h3><?php _e('Summary', 'pedal-court-booking'); ?></h3>
                    <p>
                        <strong><?php _e('Total Revenue:', 'pedal-court-booking'); ?></strong> 
                        PKR <?php echo number_format($total_revenue); ?>
                    </p>
                    <p>
                        <strong><?php _e('Total Bookings:', 'pedal-court-booking'); ?></strong> 
                        <?php echo number_format($total_bookings); ?>
                    </p>
                    <p>
                        <strong><?php _e('Average Revenue per Booking:', 'pedal-court-booking'); ?></strong> 
                        PKR <?php echo $total_bookings > 0 ? number_format($total_revenue / $total_bookings, 2) : 0; ?>
                    </p>
                </div>
            </div>

            <!-- Revenue Table -->
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Date', 'pedal-court-booking'); ?></th>
                        <th><?php _e('Number of Bookings', 'pedal-court-booking'); ?></th>
                        <th><?php _e('Daily Revenue', 'pedal-court-booking'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($revenue_data as $data): ?>
                        <tr>
                            <td><?php echo esc_html($data->booking_date); ?></td>
                            <td><?php echo esc_html($data->bookings_count); ?></td>
                            <td>PKR <?php echo number_format($data->daily_revenue); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($revenue_data)): ?>
                        <tr>
                            <td colspan="3"><?php _e('No revenue data found for the selected period.', 'pedal-court-booking'); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th><?php _e('Totals', 'pedal-court-booking'); ?></th>
                        <th><?php echo number_format($total_bookings); ?></th>
                        <th>PKR <?php echo number_format($total_revenue); ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php
    }

    public function handle_delete_booking() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $booking_id = isset($_GET['booking_id']) ? intval($_GET['booking_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? $_GET['_wpnonce'] : '';

        if (!wp_verify_nonce($nonce, 'delete_booking_' . $booking_id)) {
            wp_die(__('Security check failed.'));
        }

        if (PCB_Bookings::delete_booking($booking_id)) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'pedal-court-bookings', 'deleted' => '1'),
                admin_url('admin.php')
            ));
            exit;
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'pedal-court-bookings', 'error' => '1'),
                admin_url('admin.php')
            ));
            exit;
        }
    }

    private function format_time($time) {
        return date('h:i A', strtotime($time));
    }

    public function render_bookings_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'pcb_bookings';

        // Get current page number
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $items_per_page = $this->items_per_page;
        $offset = ($current_page - 1) * $items_per_page;

        // Handle filters
        $date_filter = isset($_GET['date_filter']) ? sanitize_text_field($_GET['date_filter']) : '';
        $sort_by = isset($_GET['sort_by']) ? sanitize_text_field($_GET['sort_by']) : 'booking_date';
        $sort_order = isset($_GET['sort_order']) ? sanitize_text_field($_GET['sort_order']) : 'DESC';

        // Build query
        $where_clause = "1=1"; // This will show all bookings by default
        $query_params = array();

        if (!empty($date_filter)) {
            $where_clause .= " AND booking_date = %s";
            $query_params[] = $date_filter;
        }

        // Count total items for pagination
        $total_items = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE $where_clause",
            ...$query_params
        ));

        // Get bookings with pagination and sorting
        $query = "SELECT * FROM $table_name 
                 WHERE $where_clause 
                 ORDER BY $sort_by $sort_order
                 LIMIT %d OFFSET %d";

        // Add pagination parameters to query params
        $query_params[] = $items_per_page;
        $query_params[] = $offset;

        $bookings = $wpdb->get_results($wpdb->prepare($query, ...$query_params));

        // Calculate total pages
        $total_pages = ceil($total_items / $items_per_page);

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php if (isset($_GET['deleted']) && $_GET['deleted'] === '1'): ?>
                <div class="notice notice-success">
                    <p><?php _e('Booking deleted successfully.'); ?></p>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error']) && $_GET['error'] === '1'): ?>
                <div class="notice notice-error">
                    <p><?php _e('Error deleting booking.'); ?></p>
                </div>
            <?php endif; ?>

            <!-- Optional Date Filter -->
            <form method="get" class="tablenav top">
                <input type="hidden" name="page" value="pedal-court-bookings">
                <div class="alignleft actions">
                    <input type="date" name="date_filter" value="<?php echo esc_attr($date_filter); ?>" placeholder="Filter by date">
                    <select name="sort_by">
                        <option value="booking_date" <?php selected($sort_by, 'booking_date'); ?>>Date</option>
                        <option value="start_time" <?php selected($sort_by, 'start_time'); ?>>Time</option>
                        <option value="court_number" <?php selected($sort_by, 'court_number'); ?>>Court</option>
                    </select>
                    <select name="sort_order">
                        <option value="DESC" <?php selected($sort_order, 'DESC'); ?>>Descending</option>
                        <option value="ASC" <?php selected($sort_order, 'ASC'); ?>>Ascending</option>
                    </select>
                    <input type="submit" class="button" value="Apply Filters">
                    <?php if (!empty($date_filter)): ?>
                        <a href="<?php echo admin_url('admin.php?page=pedal-court-bookings'); ?>" class="button">Show All Bookings</a>
                    <?php endif; ?>
                </div>
            </form>

            <!-- Bookings Table -->
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Court</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Customer</th>
                        <th>Contact</th>
                        <th>Price</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td><?php echo esc_html($booking->court_number); ?></td>
                            <td><?php echo esc_html($booking->booking_date); ?></td>
                            <td><?php echo esc_html($this->format_time($booking->start_time)) . ' - ' . esc_html($this->format_time($booking->end_time)); ?></td>
                            <td><?php echo esc_html($booking->full_name); ?></td>
                            <td>
                                Email: <?php echo esc_html($booking->email); ?><br>
                                Phone: <?php echo esc_html($booking->phone); ?>
                            </td>
                            <td><?php echo 'PKR ' . number_format($booking->total_price); ?></td>
                            <td>
                                <a href="<?php echo wp_nonce_url(
                                    admin_url('admin-post.php?action=delete_booking&booking_id=' . $booking->id),
                                    'delete_booking_' . $booking->id
                                ); ?>"
                                   class="button button-small button-link-delete"
                                   onclick="return confirm('Are you sure you want to delete this booking?');">
                                    Delete
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($bookings)): ?>
                        <tr>
                            <td colspan="7">No bookings found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php printf(_n('%s item', '%s items', $total_items), number_format_i18n($total_items)); ?></span>
                    <span class="pagination-links">
                        <?php
                        echo paginate_links(array(
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;'),
                            'next_text' => __('&raquo;'),
                            'total' => $total_pages,
                            'current' => $current_page
                        ));
                        ?>
                    </span>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
}