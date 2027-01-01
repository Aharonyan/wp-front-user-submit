import { track_upload } from '../inc/pending-uploads';

(($) => {
    var fe_data = window.editor_data

    function readURL(input) {
        // the server took the image (it checks the size), so it is shown whatever its size
        if (input.files && input.files[0]) {
            var reader = new FileReader();

            reader.onload = function (e) {
                $('#post_thumbnail_image').attr('style', 'background:url(' + e.target.result + ')');
                $('div.image_loader').addClass('chosen');
                document.querySelector('.fus-form .image_loader').setAttribute('thumb_exist', '1');
            }

            reader.readAsDataURL(input.files[0]); // convert to base64 string
        }
    }

    /**
     * Show why the image was not taken and let the visitor pick the same file again
     */
    function showUploadError(message) {
        const error_box = document.querySelector('.fus-form .thumb-error-message');
        if (error_box) {
            error_box.textContent = message || fe_data.post_thumb.upload_error || fe_data.translations.default_error_message;
        }
        $('#img_inp').val('');
    }

    $("#img_inp").change(function (e) {
        var img = this,
            show_loading = document.querySelector('.image_loader .fus-loader');
        if (!this.files || !this.files[0]) {
            return;
        }
        const formData = new FormData();
        formData.append('image', document.querySelector('#img_inp').files[0])
        formData.append('form_id', fe_data.form_id)

        const error_box = document.querySelector('.fus-form .thumb-error-message');
        if (error_box) {
            error_box.textContent = '';
        }
        show_loading.classList.add("active");

        formData.append('x-wp-nonce', fe_data.nonce)
        // the form waits until the image id is in the form when it is sent before the upload is done
        track_upload(fetch(fe_data.rest_url_post_thumb_uploading_image, {
            method: 'POST',
            body: formData,
            headers: {
                'X-WP-Nonce': fe_data.nonce
            }
        })
        .then(response => response.json().then(data => ({ status: response.status, data })))
        .then(({ status, data }) => {
            if (data.success) {
                $('#thumb_img_id').val(data.data.id)
                readURL(img);
            } else if (status === 200 || status === 429) {
                // the plugin's own message (image type, size, too many uploads)
                showUploadError((data.data && data.data.message) || data.message);
            } else {
                // too large for the server (it drops the whole request), session expired
                showUploadError();
            }
            show_loading.classList.remove("active");
        }).catch(() => {
            // not JSON: the web server refused the request (413) or failed
            showUploadError();
            show_loading.classList.remove("active");
        }))
    });

    $('div.image_loader .bfe-remove-image').click(() => {
        $('div.image_loader').removeClass('chosen');
        $("#img_inp").val('');

        $('#post_thumbnail_image').removeAttr('att-id');
        $('#thumb_img_id').val('')

        document.querySelector('.bfe-editor .image_loader').setAttribute('thumb_exist', '0');
    })


    /**
     * If WP Media Uploader is enabled for post thumb image
     */
    if (window.editor_data.post_thumb.wp_media_uploader) {
        // Uploading files
        var file_frame;

        $('.image_loader input').on('click', function (event) {
            event.preventDefault();

            // If the media frame already exists, reopen it.
            if (file_frame) {
                file_frame.open();
                return;
            }

            // Create the media frame.
            file_frame = wp.media.frames.file_frame = wp.media({
                title: $(this).data('uploader_title'),
                button: {
                    text: $(this).data('uploader_button_text'),
                },
                multiple: false,  // Set to true to allow multiple files to be selected
                type : 'image' //audio, video, application/pdf, ... etc
            });

            // When an image is selected, run a callback.
            file_frame.on('select', function () {
                // We set multiple to false so only get one image from the uploader
                var selection = file_frame.state().get('selection').first().toJSON(),
                    post_thumbnail_image = $('#post_thumbnail_image'),
                    thumb_img_id = $('#thumb_img_id');

                $('div.image_loader').addClass('chosen');
                post_thumbnail_image.attr('src', selection.url);
                post_thumbnail_image.attr('att-id', selection.id);
                thumb_img_id.val(selection.id)
            });
            file_frame.open();
        });
    }


})(jQuery)

