<?php
// Set timezone to Pakistan Standard Time
date_default_timezone_set('Asia/Karachi');

// Get current time in Pakistan timezone with detailed logging
$current_time = new DateTime('now', new DateTimeZone('Asia/Karachi'));
$current_date = $current_time->format('Y-m-d');
$current_hour = intval($current_time->format('H'));
$current_minute = intval($current_time->format('i'));

error_log('PCB Debug - Current Pakistan Time: ' . $current_time->format('Y-m-d H:i:s'));
error_log('PCB Debug - Date Format: ' . $current_date);

// Get booked time slots for validation
global $wpdb;
$table_name = $wpdb->prefix . 'pcb_bookings';
$booked_slots = $wpdb->get_results($wpdb->prepare(
    "SELECT booking_date, start_time, end_time, court_number 
     FROM $table_name 
     WHERE booking_date >= %s",
    $current_date
));

// Convert booked slots to JSON for JavaScript
$booked_slots_json = json_encode($booked_slots);

// Function to check if a time slot is in the past (only for today)
function is_past_time($time_str, $current_time, $selected_date, $current_date) {
    // Log date comparison
    error_log(sprintf(
        'PCB Debug - Date Comparison: Selected=%s, Current=%s, Equal=%s',
        $selected_date,
        $current_date,
        $selected_date === $current_date ? 'true' : 'false'
    ));

    // Never consider slots as past for future dates
    if ($selected_date !== $current_date) {
        error_log('PCB Debug - Future date detected, allowing all time slots');
        return false;
    }

    // For today, compare with current time
    $slot_time = new DateTime($selected_date . ' ' . $time_str, new DateTimeZone('Asia/Karachi'));
    $is_past = $slot_time <= $current_time;

    error_log(sprintf(
        'PCB Debug - Time Slot Check: Time=%s, IsPast=%s',
        $time_str,
        $is_past ? 'true' : 'false'
    ));

    return $is_past;
}
?>
<div class="pcb-booking-form">
  <div class="pcb-error-messages" style="display: none;">
    <ul class="pcb-error-content"></ul>
  </div>
  <div class="pcb-progress-bar">
    <div class="pcb-step active" data-step="1">
      <div class="pcb-step-number">1</div>
      <div class="pcb-step-title">Select Court</div>
    </div>
    <div class="pcb-step" data-step="2">
      <div class="pcb-step-number">2</div>
      <div class="pcb-step-title">Date & Time</div>
    </div>
    <div class="pcb-step" data-step="3">
      <div class="pcb-step-number">3</div>
      <div class="pcb-step-title">Your Details</div>
    </div>
    <div class="pcb-step" data-step="4">
      <div class="pcb-step-number">4</div>
      <div class="pcb-step-title">Confirm</div>
    </div>
  </div>

  <form id="booking-form">
    <div class="pcb-step-content active" data-step="1">
      <h2>Select Your Court</h2>
      <div class="pcb-form-group">
        <label for="booking-court">Select Court</label>
        <select id="booking-court" name="court_number" required data-error="Please select a court before proceeding.">
          <option value="">Choose a Court</option>
          <?php 
            $options = get_option('pcb_settings');
            if (!empty($options['court_1_enabled']) && $options['court_1_enabled'] === 'yes') {
                echo '<option value="Court 1">Court 1</option>';
            }
            if (!empty($options['court_2_enabled']) && $options['court_2_enabled'] === 'yes') {
                echo '<option value="Court 2">Court 2</option>';
            }
          ?>
        </select>
      </div>
      <div class="pcb-button-group">
        <button type="button" class="pcb-next-btn">Next</button>
      </div>
    </div>

    <div class="pcb-step-content" data-step="2">
      <h2>Choose Date & Time</h2>
      <div class="pcb-form-group">
        <label for="booking-date">Select Date</label>
        <input type="text" id="booking-date" name="date" required 
               data-error="Please select a date for your booking."
               readonly
               data-current-date="<?php echo esc_attr($current_date); ?>"
               data-current-hour="<?php echo esc_attr($current_hour); ?>"
               data-current-minute="<?php echo esc_attr($current_minute); ?>"
               data-timezone="Asia/Karachi">
      </div>

      <div class="pcb-form-group">
        <label for="booking-start-time">Start Time</label>
        <select id="booking-start-time" name="start_time" required data-error="Please select a start time.">
          <option value="">Select Start Time</option>
          <?php
          // Generate time slots in 30-minute intervals
          $start = strtotime('00:00');
          $end = strtotime('23:30');
          $selected_date = isset($_POST['date']) ? $_POST['date'] : $current_date;

          while ($start <= $end) {
              $time = date('h:i A', $start); // 12-hour format with AM/PM
              $value = date('H:i', $start); // 24-hour format for value

              // Skip past time slots for today
              if (!is_past_time($value, $current_time, $selected_date, $current_date)) {
                  echo '<option value="' . esc_attr($value) . '">' . esc_html($time) . '</option>';
              }
              $start = strtotime('+30 minutes', $start);
          }
          ?>
        </select>
      </div>

      <div class="pcb-form-group">
        <label for="booking-end-time">End Time</label>
        <select id="booking-end-time" name="end_time" required data-error="Please select an end time.">
          <option value="">Select End Time</option>
          <?php
          // Generate time slots for end time
          $same_day_slots = array();

          // Generate same day slots (up to 23:59)
          $start = strtotime('00:30');
          $end = strtotime('23:59');
          while ($start <= $end) {
              $time = date('h:i A', $start);
              $value = date('H:i', $start);
              if (!is_past_time($value, $current_time, $selected_date, $current_date)) {
                  $same_day_slots[] = array(
                      'value' => $value,
                      'label' => $time,
                      'timestamp' => $start
                  );
              }
              $start = strtotime('+30 minutes', $start);
          }

          // Add final slot of the day
          $same_day_slots[] = array(
              'value' => '23:59',
              'label' => '11:59 PM',
              'timestamp' => strtotime('23:59')
          );

          // Sort slots
          usort($same_day_slots, function($a, $b) {
              return $a['timestamp'] - $b['timestamp'];
          });

          // Output all slots
          foreach ($same_day_slots as $slot) {
              echo '<option value="' . esc_attr($slot['value']) . 
                   '">' . esc_html($slot['label']) . '</option>';
          }
          ?>
        </select>
      </div>

      <div id="booking-price" class="pcb-price-display">
        Price: PKR 0
      </div>

      <div class="pcb-button-group">
        <button type="button" class="pcb-prev-btn">Previous</button>
        <button type="button" class="pcb-next-btn">Next</button>
      </div>
    </div>

    <div class="pcb-step-content" data-step="3">
      <h2>Your Details</h2>
      <div class="pcb-form-group">
        <label for="booking-name">Full Name</label>
        <input type="text" id="booking-name" name="full_name" required data-error="Full Name is required.">
      </div>

      <div class="pcb-form-group">
        <label for="booking-email">Email</label>
        <input type="email" id="booking-email" name="email" required data-error="Please enter a valid email address.">
      </div>

      <div class="pcb-form-group">
        <label for="booking-phone">WhatsApp Number</label>
        <input type="tel" id="booking-phone" name="phone" placeholder="+92XXXXXXXXXX" required data-error="WhatsApp number is required.">
      </div>

      <div class="pcb-button-group">
        <button type="button" class="pcb-prev-btn">Previous</button>
        <button type="button" class="pcb-next-btn">Next</button>
      </div>
    </div>

    <div class="pcb-step-content" data-step="4">
      <h2>Booking Summary</h2>
      <div class="pcb-summary">
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Court:</span>
          <span class="pcb-summary-value" id="summary-court"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Date:</span>
          <span class="pcb-summary-value" id="summary-date"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Time:</span>
          <span class="pcb-summary-value" id="summary-time"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Name:</span>
          <span class="pcb-summary-value" id="summary-name"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Email:</span>
          <span class="pcb-summary-value" id="summary-email"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Phone:</span>
          <span class="pcb-summary-value" id="summary-phone"></span>
        </div>
        <div class="pcb-summary-item">
          <span class="pcb-summary-label">Total Price:</span>
          <span class="pcb-summary-value" id="summary-price"></span>
        </div>
      </div>

      <div class="pcb-note">
        <p><strong>Important Note:</strong> For booking confirmation please transfer 50% advance in this account and share the screenshot on WhatsApp.</p>
      </div>

      <div class="pcb-bank-details">
        <h3>Bank Account Details</h3>
        <div class="pcb-bank-info">
          <p><strong>Bank Name:</strong> Meezan Bank</p>
          <p><strong>Account Title:</strong> PADEL PAD</p>
          <p><strong>Account Number:</strong> 02530111287967</p>
          <p><strong>IBAN:</strong> PK80MEZN0002530111287967</p>
        </div>
      </div>

      <div class="pcb-button-group">
        <button type="button" class="pcb-prev-btn">Previous</button>
        <button type="submit" class="pcb-submit-button" id="confirm-booking-btn">
          <span class="button-text">Confirm Booking</span>
          <span class="button-loader" style="display: none;">
            <svg class="spinner" viewBox="0 0 50 50">
              <circle class="path" cx="25" cy="25" r="20" fill="none" stroke-width="5"></circle>
            </svg>
            Processing...
          </span>
        </button>
      </div>
    </div>
  </form>
</div>

<style>
.pcb-error-messages {
  margin-bottom: 20px;
  padding: 15px;
  border-radius: 4px;
  background-color: #fff5f5;
  border: 1px solid #fc8181;
  color: #c53030;
}

.pcb-form-group input.error,
.pcb-form-group select.error {
  border-color: #fc8181 !important;
  background-color: #fff5f5 !important;
}

.pcb-error-content {
  margin: 0;
  padding: 0;
  list-style: none;
}

.pcb-submit-button {
  position: relative;
  min-width: 150px;
}

.pcb-submit-button:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.button-loader {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.spinner {
  animation: rotate 2s linear infinite;
  width: 20px;
  height: 20px;
}

.spinner .path {
  stroke: #ffffff;
  stroke-linecap: round;
  animation: dash 1.5s ease-in-out infinite;
}

@keyframes rotate {
  100% {
    transform: rotate(360deg);
  }
}

@keyframes dash {
  0% {
    stroke-dasharray: 1, 150;
    stroke-dashoffset: 0;
  }
  50% {
    stroke-dasharray: 90, 150;
    stroke-dashoffset: -35;
  }
  100% {
    stroke-dasharray: 90, 150;
    stroke-dashoffset: -124;
  }
}
</style>

<script type="text/javascript">
// Pass current time info and booked slots to JavaScript
var bookedSlots = <?php echo $booked_slots_json; ?>;
var currentPakistanTime = {
    date: '<?php echo $current_date; ?>',
    hour: <?php echo $current_hour; ?>,
    minute: <?php echo $current_minute; ?>,
    timezone: 'Asia/Karachi'
};

document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('booking-form');
    const submitButton = document.getElementById('confirm-booking-btn');
    const buttonText = submitButton.querySelector('.button-text');
    const buttonLoader = submitButton.querySelector('.button-loader');
    const errorMessages = document.querySelector('.pcb-error-messages');
    const errorContent = document.querySelector('.pcb-error-content');

    function showErrors(errors) {
        errorContent.innerHTML = ''; // Clear previous errors
        errors.forEach(error => {
            const li = document.createElement('li');
            li.textContent = `🚨 ${error}`;
            errorContent.appendChild(li);
        });
        errorMessages.style.display = errors.length ? 'block' : 'none';
    }

    function validateStep(stepNumber) {
        const stepContent = form.querySelector(`.pcb-step-content[data-step="${stepNumber}"]`);
        const requiredFields = stepContent.querySelectorAll('[required]');
        const errors = [];

        requiredFields.forEach(field => {
            field.classList.remove('error');
            if (!field.value.trim()) {
                field.classList.add('error');
                errors.push(field.dataset.error);
            }

            // Email validation for step 3
            if (field.type === 'email' && stepNumber === 3) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(field.value.trim())) {
                    field.classList.add('error');
                    errors.push(field.dataset.error);
                }
            }
        });

        showErrors(errors);
        return errors.length === 0;
    }

    // Add validation to next button clicks
    const nextButtons = form.querySelectorAll('.pcb-next-btn');
    nextButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            const currentStep = this.closest('.pcb-step-content');
            const stepNumber = parseInt(currentStep.dataset.step, 10);

            if (!validateStep(stepNumber)) {
                e.preventDefault();
                return false;
            }

            // Clear any previous errors when moving to next step
            showErrors([]);
        });
    });

    form.addEventListener('submit', async function(e) {
        e.preventDefault();

        // Prevent double submission
        if (submitButton.disabled) {
            return;
        }

        // Show loading state
        submitButton.disabled = true;
        buttonText.style.display = 'none';
        buttonLoader.style.display = 'flex';

        try {
            const formData = new FormData(form);
            const response = await fetch(ajax_object.ajax_url, {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // Clear any previous errors
                showErrors([]);

                // Show success message and redirect if needed
                if (result.data && result.data.redirect) {
                    window.location.href = result.data.redirect;
                }
            } else {
                // Show error message
                showErrors([result.data.message || 'An error occurred during booking. Please try again.']);

                // Reset button state
                submitButton.disabled = false;
                buttonText.style.display = 'block';
                buttonLoader.style.display = 'none';
            }
        } catch (error) {
            console.error('Booking submission error:', error);
            showErrors(['An unexpected error occurred. Please try again.']);

            // Reset button state
            submitButton.disabled = false;
            buttonText.style.display = 'block';
            buttonLoader.style.display = 'none';
        }
    });
});
</script>