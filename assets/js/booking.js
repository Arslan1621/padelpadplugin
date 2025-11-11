jQuery(document).ready(function($) {
    let currentStep = 1;
    const totalSteps = 4;

    // Debug logging for booked slots on page load
    console.log('Initial booked slots:', bookedSlots);

    function showError(message) {
        const errorDiv = $('.pcb-error-messages');
        const errorContent = $('.pcb-error-content');
        
        // Clear previous errors and add new one
        errorContent.empty();
        const li = document.createElement('li');
        li.textContent = `🚨 ${message}`;
        errorContent[0].appendChild(li);
        
        // Reset to error styling and show
        errorDiv.css('background-color', '#fff5f5')
               .css('border-color', '#fc8181')
               .css('color', '#c53030')
               .show();
    }

    function hideError() {
        const errorDiv = $('.pcb-error-messages');
        errorDiv.hide();
    }

    function convertTimeToMinutes(timeStr) {
        const [hours, minutes] = timeStr.split(':').map(Number);
        return hours * 60 + minutes;
    }

    function isTimeSlotBooked(date, startTime, endTime, courtNumber) {
        if (!bookedSlots || !Array.isArray(bookedSlots)) return false;

        // Convert selected time slot to minutes
        const selectedStartMinutes = convertTimeToMinutes(startTime);
        const selectedEndMinutes = convertTimeToMinutes(endTime);

        // Debug logging for selected slot
        console.log('Checking availability for:', {
            date,
            courtNumber,
            startTime: `${startTime} (${selectedStartMinutes} minutes)`,
            endTime: `${endTime} (${selectedEndMinutes} minutes)`
        });

        return bookedSlots.some(booking => {
            // Only check slots for the same date and court
            if (booking.booking_date !== date || booking.court_number !== courtNumber) {
                return false;
            }

            // Convert booked slot times to minutes
            const bookedStartMinutes = convertTimeToMinutes(booking.start_time);
            const bookedEndMinutes = convertTimeToMinutes(booking.end_time);

            // Debug logging for comparison
            console.log('Comparing with booked slot:', {
                bookedStartTime: `${booking.start_time} (${bookedStartMinutes} minutes)`,
                bookedEndTime: `${booking.end_time} (${bookedEndMinutes} minutes)`
            });

            // Check if the slot falls within a booked period
            const isWithinBookedPeriod = (
                (selectedStartMinutes >= bookedStartMinutes && selectedStartMinutes < bookedEndMinutes) ||
                (selectedEndMinutes > bookedStartMinutes && selectedEndMinutes <= bookedEndMinutes) ||
                (selectedStartMinutes <= bookedStartMinutes && selectedEndMinutes >= bookedEndMinutes)
            );

            console.log('Is within booked period:', isWithinBookedPeriod);
            return isWithinBookedPeriod;
        });
    }

    function updateAvailableTimeSlots() {
        const selectedDate = $('#booking-date').val();
        const selectedCourt = $('#booking-court').val();

        // Convert dates to comparable format for accurate comparison
        const selectedDateTime = new Date(selectedDate);
        const currentDateTime = new Date(currentPakistanTime.date);

        // Reset time portions to compare dates only
        selectedDateTime.setHours(0, 0, 0, 0);
        currentDateTime.setHours(0, 0, 0, 0);

        const isToday = selectedDateTime.getTime() === currentDateTime.getTime();

        // Enhanced debug logging
        console.log('Date Comparison Details:', {
            selectedDate,
            currentDate: currentPakistanTime.date,
            selectedDateTime: selectedDateTime.toISOString(),
            currentDateTime: currentDateTime.toISOString(),
            isToday,
            isFutureDate: selectedDateTime > currentDateTime
        });

        // Clear and initialize start time dropdown
        const $startTime = $('#booking-start-time');
        $startTime.empty().append('<option value="">Select Start Time</option>');

        // Generate time slots for the entire day
        for (let hour = 0; hour < 24; hour++) {
            for (let minute = 0; minute < 60; minute += 30) {
                const timeValue = `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
                const timeMinutes = hour * 60 + minute;

                let isAvailable = true;
                let skipReason = '';

                // Only apply time restrictions for today
                if (isToday) {
                    const currentTotalMinutes = parseInt(currentPakistanTime.hour) * 60 + parseInt(currentPakistanTime.minute);
                    if (timeMinutes <= currentTotalMinutes) {
                        isAvailable = false;
                        skipReason = 'Past time (today only)';
                        console.log(`Skipping past time slot for today: ${timeValue}`);
                    }
                }

                // Check booking conflicts regardless of date
                if (isAvailable && selectedDate && selectedCourt) {
                    const nextSlotMinutes = timeMinutes + 30;
                    const endHour = Math.floor(nextSlotMinutes / 60) % 24;
                    const endMinute = nextSlotMinutes % 60;
                    const endTime = `${String(endHour).padStart(2, '0')}:${String(endMinute).padStart(2, '0')}`;

                    const isBooked = isTimeSlotBooked(selectedDate, timeValue, endTime, selectedCourt);
                    if (isBooked) {
                        isAvailable = false;
                        skipReason = 'Already booked';
                        console.log(`Time slot ${timeValue} is already booked`);
                    }
                }

                // Add available time slots
                if (isAvailable) {
                    const displayTime = formatDisplayTime(timeValue);
                    $startTime.append(`<option value="${timeValue}">${displayTime}</option>`);
                    console.log(`Added available time slot: ${timeValue} (${displayTime})`);
                } else {
                    console.log(`Skipped time slot: ${timeValue} - Reason: ${skipReason}`);
                }
            }
        }

        // Update end time options
        $('#booking-end-time').val('');
        updateEndTimeOptions($('#booking-start-time').val());
    }

    function formatDisplayTime(timeValue) {
        const [hours, minutes] = timeValue.split(':').map(Number);
        const period = hours >= 12 ? 'PM' : 'AM';
        const displayHour = hours === 0 ? 12 : hours > 12 ? hours - 12 : hours;
        return `${displayHour}:${String(minutes).padStart(2, '0')} ${period}`;
    }

    function updateEndTimeOptions(startTime) {
        if (!startTime) return;

        const selectedDate = $('#booking-date').val();
        const selectedCourt = $('#booking-court').val();
        const startMinutes = convertTimeToMinutes(startTime);

        // Convert dates to comparable format
        const selectedDateTime = new Date(selectedDate);
        const currentDateTime = new Date(currentPakistanTime.date);

        // Reset time portions to compare dates only
        selectedDateTime.setHours(0, 0, 0, 0);
        currentDateTime.setHours(0, 0, 0, 0);

        const isToday = selectedDateTime.getTime() === currentDateTime.getTime();

        console.log('End Time Options Debug:', {
            selectedDate,
            startTime,
            isToday,
            startMinutes
        });

        // Clear and initialize end time dropdown
        const $endTime = $('#booking-end-time');
        $endTime.empty().append('<option value="">Select End Time</option>');

        // Generate all possible end times (30-minute intervals)
        for (let hour = 0; hour < 24; hour++) {
            for (let minute = 0; minute < 60; minute += 30) {
                const timeValue = `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
                const timeMinutes = hour * 60 + minute;

                // Only show times after the start time
                if (timeMinutes <= startMinutes) {
                    console.log(`Skipping end time ${timeValue} - Before start time`);
                    continue;
                }

                let isAvailable = true;
                let skipReason = '';

                // Check for booking conflicts
                if (selectedDate && selectedCourt) {
                    const isBooked = isTimeSlotBooked(selectedDate, startTime, timeValue, selectedCourt);
                    if (isBooked) {
                        isAvailable = false;
                        skipReason = 'Booking conflict';
                        console.log(`End time ${timeValue} unavailable - Booking conflict`);
                    }
                }

                if (isAvailable) {
                    const displayTime = formatDisplayTime(timeValue);
                    $endTime.append(`<option value="${timeValue}">${displayTime}</option>`);
                    console.log(`Added end time option: ${timeValue} (${displayTime})`);
                } else {
                    console.log(`Skipped end time ${timeValue} - ${skipReason}`);
                }
            }
        }

        // Add last slot of the day (23:59)
        const lastTimeSlot = '23:59';
        const isBookedLastSlot = isTimeSlotBooked(selectedDate, startTime, lastTimeSlot, selectedCourt);

        if (!isBookedLastSlot) {
            $endTime.append(`<option value="${lastTimeSlot}">11:59 PM</option>`);
            console.log('Added last time slot (23:59/11:59 PM)');
        }

        // Reset end time if previously selected option is no longer available
        if ($endTime.val() === '') {
            updatePrice();
        }
    }

    function isMorningRate(time) {
        const [hours, minutes] = time.split(':').map(Number);
        const timeInMinutes = hours * 60 + minutes;
        const morningStart = 4 * 60; // 4:00 AM
        const morningEnd = 16 * 60; // 4:00 PM
        return timeInMinutes >= morningStart && timeInMinutes < morningEnd;
    }

    // Update the calculatePrice function to handle 23:59 correctly
    function calculatePrice(startTime, endTime) {
        if (!startTime || !endTime) return 0;

        const [startHours, startMinutes] = startTime.split(':').map(Number);
        let [endHours, endMinutes] = endTime.split(':').map(Number);

        let startTimeInMinutes = startHours * 60 + startMinutes;
        let endTimeInMinutes = endHours * 60 + endMinutes;

        // If end time is 23:59, treat it as end of day
        if (endTime === '23:59') {
            endTimeInMinutes = 24 * 60 - 1; // Last minute of the day
        }

        const durationInMinutes = endTimeInMinutes - startTimeInMinutes;
        const slots = Math.ceil(durationInMinutes / 30);

        let totalPrice = 0;
        let currentTimeInMinutes = startTimeInMinutes;

        for (let i = 0; i < slots; i++) {
            const currentHours = Math.floor(currentTimeInMinutes / 60) % 24;
            const currentMinutes = currentTimeInMinutes % 60;
            const currentTime = `${String(currentHours).padStart(2, '0')}:${String(currentMinutes).padStart(2, '0')}`;
            const rate = isMorningRate(currentTime) ? pcbSettings.rates.morning : pcbSettings.rates.evening;
            totalPrice += rate;
            currentTimeInMinutes += 30;
        }

        return totalPrice;
    }

    function formatPrice(price) {
        return new Intl.NumberFormat('en-PK', {
            style: 'currency',
            currency: 'PKR'
        }).format(price);
    }

    function updatePrice() {
        const startTime = $('#booking-start-time').val();
        const endTime = $('#booking-end-time').val();
        if (startTime && endTime) {
            const price = calculatePrice(startTime, endTime);
            $('#booking-price').text(formatPrice(price));
        } else {
            $('#booking-price').text(formatPrice(0));
        }
    }

    // Initialize date picker
    $('#booking-date').datepicker({
        minDate: 0,
        dateFormat: 'yy-mm-dd',
        onSelect: function(dateText) {
            console.log('Date selected:', dateText);
            updateAvailableTimeSlots();
        }
    });

    // Update time slots when court is selected
    $('#booking-court').on('change', function() {
        updateAvailableTimeSlots();
    });


    // Handle start time changes
    $('#booking-start-time').on('change', function() {
        hideError();
        const startTime = $(this).val();
        if (!startTime) {
            $('#booking-end-time').val('');
            $('#booking-end-time option').prop('disabled', true);
            updatePrice();
            return;
        }

        updateEndTimeOptions(startTime);
        updatePrice();
    });

    // Handle end time changes
    $('#booking-end-time').on('change', function() {
        hideError();
        updatePrice();
    });

    function updateSummary() {
        const startTime = $('#booking-start-time option:selected').text();
        const endTime = $('#booking-end-time option:selected').text();
        $('#summary-court').text($('#booking-court').val());
        $('#summary-date').text($('#booking-date').val());
        $('#summary-time').text(startTime + ' - ' + endTime);
        $('#summary-name').text($('#booking-name').val());
        $('#summary-email').text($('#booking-email').val());
        $('#summary-phone').text($('#booking-phone').val());
        const price = calculatePrice($('#booking-start-time').val(), $('#booking-end-time').val());
        $('#summary-price').text(formatPrice(price));
    }

    function validateStep(step) {
        hideError();
        switch(step) {
            case 1:
                if (!$('#booking-court').val()) {
                    showError('Please select a court');
                    return false;
                }
                break;
            case 2:
                if (!$('#booking-date').val()) {
                    showError('Please select a date');
                    return false;
                }
                if (!$('#booking-start-time').val()) {
                    showError('Please select a start time');
                    return false;
                }
                if (!$('#booking-end-time').val()) {
                    showError('Please select an end time');
                    return false;
                }
                break;
            case 3:
                if (!$('#booking-name').val()) {
                    showError('Please enter your name');
                    return false;
                }
                if (!$('#booking-email').val()) {
                    showError('Please enter your email');
                    return false;
                }
                if (!$('#booking-phone').val()) {
                    showError('Please enter your phone number');
                    return false;
                }
                break;
        }
        return true;
    }

    function goToStep(step) {
        $('.pcb-step').removeClass('active completed');
        $('.pcb-step-content').removeClass('active');

        // Mark previous steps as completed
        for (let i = 1; i < step; i++) {
            $(`.pcb-step[data-step="${i}"]`).addClass('completed');
        }

        // Mark current step as active
        $(`.pcb-step[data-step="${step}"]`).addClass('active');
        $(`.pcb-step-content[data-step="${step}"]`).addClass('active');

        currentStep = step;

        // Update summary if going to last step
        if (step === totalSteps) {
            updateSummary();
        }
    }

    // Handle form navigation
    $('.pcb-next-btn').on('click', function() {
        if (validateStep(currentStep)) {
            goToStep(currentStep + 1);
        }
    });

    $('.pcb-prev-btn').on('click', function() {
        goToStep(currentStep - 1);
    });

    // Handle form submission
    $('#booking-form').on('submit', function(e) {
        e.preventDefault();
        hideError();

        const formData = {
            court_number: $('#booking-court').val(),
            booking_date: $('#booking-date').val(),
            start_time: $('#booking-start-time').val(),
            end_time: $('#booking-end-time').val(),
            full_name: $('#booking-name').val(),
            email: $('#booking-email').val(),
            phone: $('#booking-phone').val(),
            total_price: calculatePrice($('#booking-start-time').val(), $('#booking-end-time').val()),
            nonce: pcbSettings.nonce
        };

        $.ajax({
            url: pcbSettings.ajaxUrl + '?action=pcb_create_booking',
            method: 'POST',
            data: formData,
            success: function(response) {
                if (response.success && response.data.id) {
                    // Hide any existing error
                    hideError();

                    // Show success message
                    const successMessage = 'Your Booking is successful, please hold on we are redirecting you on Whatsapp.';
                    const errorDiv = $('.pcb-error-messages');
                    const errorContent = $('.pcb-error-content');

                    // Clear and add success message
                    errorContent.empty();
                    const li = document.createElement('li');
                    li.textContent = `✅ ${successMessage}`;
                    errorContent[0].appendChild(li);

                    // Change the styling to success colors
                    errorDiv.css('background-color', '#d4edda')
                           .css('border-color', '#c3e6cb')
                           .css('color', '#155724')
                           .show();

                    // Redirect after 3 seconds
                    setTimeout(function() {
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        } else {
                            // Fallback to the old method if redirect URL is not provided
                            const phone = formData.phone.replace(/[^0-9]/g, '');
                            const bookingDetails = `
Court: ${formData.court_number}
Date: ${formData.booking_date}
Time: ${formatDisplayTime(formData.start_time)} - ${formatDisplayTime(formData.end_time)}
Price: ${formatPrice(formData.total_price)}
Name: ${formData.full_name}`;

                            let redirectUrl = pcbSettings.rates.redirect_url
                                .replace('{phone}', phone)
                                .replace('{booking_details}', encodeURIComponent(bookingDetails));

                            window.location.href = redirectUrl;
                        }
                    }, 3000);
                } else {
                    showError(response.data || 'Failed to create booking. Please try again.');
                }
            },
            error: function(xhr) {
                const errorMessage = xhr.responseJSON && xhr.responseJSON.data
                    ? xhr.responseJSON.data
                    : 'Failed to create booking. Please try again.';
                showError(errorMessage);
            }
        });
    });
    // Check available time slots on page load
    updateAvailableTimeSlots();
});