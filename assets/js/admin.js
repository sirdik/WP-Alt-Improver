(function($){
    $(document).ready(function(){
        $('.wai-process-btn').on('click', function(e){
            e.preventDefault();
            var btn = $(this);
            var att_id = btn.data('attid');
            var row = btn.closest('tr');
            btn.prop('disabled', true).text('Processing...');

            $.post(WAI.ajax_url, {
                action: 'wp_alt_improver_process',
                nonce: WAI.nonce,
                att_id: att_id,
                post_id: getParameterByName('post_id') || 0
            }).done(function(res){
                if(res.success){
                    row.find('.wai-alt').text(res.data.alt);
                    btn.text('Done').prop('disabled', false);
                } else {
                    btn.text('Error').prop('disabled', false);
                    alert('Error: ' + res.data || 'Unknown error');
                }
            }).fail(function(xhr){
                btn.text('Error').prop('disabled', false);
                var msg = 'Request failed';
                if(xhr && xhr.responseJSON && xhr.responseJSON.data) msg = xhr.responseJSON.data;
                alert(msg);
            });
        });

        // Toggle to edit mode
        $(document).on('click', '.wai-edit-alt', function(e){
            e.preventDefault();
            var btn = $(this);
            var row = btn.closest('tr');
            row.find('.wai-alt-display').hide();
            row.find('.wai-alt-edit').show();
            row.find('.wai-save-alt').show();
            row.find('.wai-cancel-alt').show();
            btn.hide();
        });

        // Cancel edit
        $(document).on('click', '.wai-cancel-alt', function(e){
            e.preventDefault();
            var btn = $(this);
            var row = btn.closest('tr');
            row.find('.wai-alt-edit').hide();
            row.find('.wai-save-alt').hide();
            row.find('.wai-cancel-alt').hide();
            row.find('.wai-alt-display').show();
            row.find('.wai-edit-alt').show();
        });

        // Save manual ALT edits
        $(document).on('click', '.wai-save-alt', function(e){
            e.preventDefault();
            var btn = $(this);
            var att_id = btn.data('attid');
            var row = btn.closest('tr');
            var alt = row.find('.wai-alt-input').val();

            btn.prop('disabled', true).text('Saving...');

            $.post(WAI.ajax_url, {
                action: 'wp_alt_improver_save_alt',
                nonce: WAI.nonce,
                att_id: att_id,
                alt: alt
            }).done(function(res){
                if(res.success){
                    row.find('.wai-alt-input').val(res.data.alt);
                    row.find('.wai-alt-display').text(res.data.alt);
                    // restore view mode
                    row.find('.wai-alt-edit').hide();
                    row.find('.wai-save-alt').hide();
                    row.find('.wai-cancel-alt').hide();
                    row.find('.wai-alt-display').show();
                    row.find('.wai-edit-alt').show();
                    btn.text('Saved').prop('disabled', false);
                } else {
                    btn.text('Error').prop('disabled', false);
                    alert('Error: ' + res.data || 'Unknown error');
                }
            }).fail(function(xhr){
                btn.text('Error').prop('disabled', false);
                var msg = 'Request failed';
                if(xhr && xhr.responseJSON && xhr.responseJSON.data) msg = xhr.responseJSON.data;
                alert(msg);
            });
        });

        $('#wai_process_all').on('click', function(e){
            e.preventDefault();
            var buttons = $('.wai-process-btn');
            buttons.each(function(i, el){
                setTimeout(function(){ $(el).trigger('click'); }, i * 500 );
            });
        });

        function getParameterByName(name) {
            name = name.replace(/[\[\]]/g, '\\$&');
            var url = window.location.href;
            var regex = new RegExp('[?&]' + name + '(=([^&#]*)|&|#|$)'),
                results = regex.exec(url);
            if (!results) return null;
            if (!results[2]) return '';
            return decodeURIComponent(results[2].replace(/\+/g, ' '));
        }
    });
})(jQuery);
