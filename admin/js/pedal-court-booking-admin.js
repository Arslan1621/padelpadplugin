jQuery(document).ready(function($) {
    // Handle date filter clearing
    $('.clear-filters').on('click', function(e) {
        e.preventDefault();
        window.location.href = $(this).attr('href');
    });

    // Initialize datepicker if needed
    if($('input[type="date"]').length) {
        // Only initialize if browser doesn't support native date input
        if($('input[type="date"]').prop('type') !== 'date') {
            $('input[type="date"]').datepicker({
                dateFormat: 'yy-mm-dd'
            });
        }
    }
});
