import { syncTinyMceFields } from '../fields/tinymce';
import { clear_field_errors, focus_editor, validate_required_fields } from './form-validation';
import { has_pending_uploads, wait_for_uploads } from './pending-uploads';

export default (form, $, SlimSelect, Swal) => {
    const fe_data = window.editor_data,
        currentForm = form,
        post_form = $(form),
        // the form has two hidden inputs with this class: post_id and page_id
        post_id_input = currentForm.querySelector('input[name="post_id"]'),
        submit_buttons = currentForm.querySelectorAll('.form-submit'),
        draft_buttons = currentForm.querySelectorAll('.form-save-draft'),
        loaders = currentForm.querySelectorAll('.fus-form-block-header .fus-loader');

    let saving = false;

    // A sticky top bar (Modern design) steps back once the bottom bar is on the screen,
    // so the two never cover each other
    const top_bar = currentForm.querySelector('.fus-form-buttons-top');
    const bottom_bar = currentForm.querySelector('.fus-form-buttons-bottom');
    if (top_bar && bottom_bar && 'IntersectionObserver' in window) {
        new window.IntersectionObserver(([entry]) => {
            top_bar.classList.toggle('fus-buttons-unstuck', entry.isIntersecting);
        }).observe(bottom_bar);
    }

    // EditorJS and Markdown are not form controls: a click on their label moves into the editor
    currentForm.querySelectorAll('.fus-editor-js-field-wrap > label:not([for]), .fus-md-editor-field-wrap > label:not([for])').forEach((label) => {
        label.addEventListener('click', () => focus_editor(label.parentElement));
    });

    /**
    * Init post form hook
    */
    window.fe_hooks.do_action('init_post_form')

    /**
     * EditorJS writes its data into the hidden input asynchronously, wait for it
     */
    const save_editors = () => {
        // the TinyMCE textarea may be behind what the user just typed
        syncTinyMceFields(currentForm)
        return typeof window.fe_editorjs_save_all === 'function' ? window.fe_editorjs_save_all() : Promise.resolve()
    };

    /**
     * Both button bars (top and bottom) wait while the post is saved
     */
    const set_busy = (busy) => {
        [...submit_buttons, ...draft_buttons].forEach((button) => {
            button.disabled = busy;
        });
        loaders.forEach((loader) => loader.classList.toggle('active', busy));
        currentForm.setAttribute('aria-busy', busy ? 'true' : 'false');
    };

    /**
     * "Save Draft" takes a published post off the site: it says so and asks first
     */
    const update_draft_buttons = (is_published) => {
        draft_buttons.forEach((button) => {
            button.dataset.published = is_published ? '1' : '0';
            button.textContent = is_published ? button.dataset.switchLabel : button.dataset.draftLabel;
        });
    };

    const submit = async (save_to_draft, button) => {
        if (saving) {
            return;
        }

        if (save_to_draft && button.dataset.published === '1' && !window.confirm(button.dataset.switchConfirm)) {
            return;
        }

        saving = true;
        set_busy(true);
        let redirecting = false;

        try {
            window.fe_hooks.do_action('on_post_form_save')
            await save_editors()
            // a file that is still uploading has no id yet: wait for it instead of leaving it out
            if (has_pending_uploads(currentForm)) {
                show_message('warning', fe_data.translations.uploads_pending)
            }
            if (!(await wait_for_uploads(currentForm))) {
                show_message('error', fe_data.translations.upload_failed)
                return;
            }
            // every empty required field is shown at once, before anything is sent
            if (!validate_required_fields(currentForm)) {
                show_message('error', fe_data.translations.required_fields)
                return;
            }
            redirecting = await save_data(save_to_draft)
        } catch (error) {
            show_message('error', fe_data.translations.default_error_message)
        } finally {
            saving = false;
            // the page is about to change: keep the buttons off
            if (!redirecting) {
                set_busy(false);
            }
        }
    };

    submit_buttons.forEach((element) => {
        element.addEventListener('click', (ev) => {
            ev.preventDefault()
            submit(false, element)
        })
    });

    draft_buttons.forEach((element) => {
        element.addEventListener('click', (ev) => {
            ev.preventDefault()
            submit(true, element)
        })
    });

    /**
     * Send the form
     *
     * @param {boolean} save_to_draft
     * @return {Promise<boolean>} true when the page is redirected
     */
    async function save_data(save_to_draft = false) {
        const thumb_exist = currentForm.querySelector('.image_loader');
        const formData = new FormData(form);
        formData.append('action', 'bfe_update_post')
        formData.append('save_to_draft', save_to_draft)

        /**
         * Sending exist or not post image to understand delete or not it from post
         */
        formData.append('thumb_exist', thumb_exist ? thumb_exist.getAttribute('thumb_exist') : 0)

        /**
         * Updating taxonomy fields
         */
        post_form.find('.taxonomy-select').each((index, element) => {
            const element_val = $(element).val(),
                name = $(element).attr('name');
            formData.append(name, element_val && element_val.length ? element_val.toString() : 'null')
        })

        window.fe_hooks.do_action('before_sending_ajax_request')

        formData.append('x-wp-nonce', fe_data.nonce)

        let data;
        try {
            const response = await fetch(fe_data.rest_url_update_form, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-WP-Nonce': fe_data.nonce
                }
            });
            data = await response.json();
        } finally {
            reset_captchas();
        }

        currentForm.querySelectorAll('.field_error').forEach((elem) => { elem.classList.remove('field_error') });
        clear_field_errors(currentForm);

        if (!data || !data.success) {
            show_message('error', data?.data?.message)
            highlight_field(data?.data?.field)
            return false;
        }

        const saved = data.data;

        // the preview button appears once the post exists
        currentForm.querySelectorAll('.fus-view-page').forEach((link) => {
            link.setAttribute('href', saved.url);
            link.classList.remove('hidden');
        });

        currentForm.setAttribute('post_id', saved.post_id)
        if (post_id_input) {
            post_id_input.value = saved.post_id
        }

        show_message(saved.message_type || 'success', saved.message)

        if (window.fus_is_valid_url(saved.redirect_to)) {
            window.location.replace(saved.redirect_to);
            return true;
        }

        submit_buttons.forEach((button) => {
            button.textContent = fe_data.translations.save_button.update;
        });
        if (saved.post_status) {
            update_draft_buttons(saved.post_status === 'publish');
        }
        update_url_param('post_id', saved.post_id)

        return false;
    }

    /**
     * Mark the field the server complained about and scroll to it
     *
     * @param {string|undefined} field field name from the server.
     */
    function highlight_field(field) {
        if (!field) {
            return;
        }

        const allFields = currentForm.querySelectorAll(`.${CSS.escape(field)}`);
        if (allFields.length <= 0) {
            return;
        }

        allFields.forEach((elem) => {
            elem.classList.add('field_error')
            elem.addEventListener('click', (event) => {
                event.currentTarget.classList.remove('field_error')
            }, { once: true })
        });

        allFields[allFields.length - 1].scrollIntoView({
            behavior: 'smooth',
            block: 'center',
            inline: 'nearest'
        });
    }

    /**
     * Captcha answers can be used only once, so every submit needs a new one
     */
    function reset_captchas() {
        try {
            currentForm.querySelectorAll('.cf-turnstile').forEach((widget) => window.turnstile?.reset?.(widget));
            currentForm.querySelectorAll('.h-captcha iframe[data-hcaptcha-widget-id]').forEach((frame) => window.hcaptcha?.reset?.(frame.dataset.hcaptchaWidgetId));
            // reCAPTCHA widgets rendered from the markup are numbered in page order
            const recaptchas = [...document.querySelectorAll('.g-recaptcha')];
            currentForm.querySelectorAll('.g-recaptcha').forEach((widget) => window.grecaptcha?.reset?.(recaptchas.indexOf(widget)));
        } catch (error) {
            // a captcha script that is still loading must not block the form
            console.warn('Front User Submit: captcha reset failed', error);
        }
    }

    function update_url_param(key, value) {
        let url = new URL(window.location.href);
        let params = new URLSearchParams(url.search);

        // Add a third parameter.
        params.set(key, value);

        window.history.replaceState({}, '', `${location.pathname}?${params}`);
    }


    function show_message(type, message) {
        let place = 'bottom';

        if (!type) {
            type = 'error';
        }

        if (!message) {
            message = fe_data.translations.default_error_message
        }

        if (fe_data.form_settings.error_success_messages) {
            place = fe_data.form_settings.error_success_messages;
        }

        if (place == 'default') {
            Swal.fire({
                position: 'bottom-end',
                icon: type,
                html: message,
                showConfirmButton: false,
                timer: 2500
            })
        } else {
            // the message box of this form, there may be more forms on the page
            let message_wrapper = currentForm.querySelector('#fus-message-wrap') || document.getElementById('fus-message-wrap')
            if (!message_wrapper) {
                return;
            }
            let error_types = ['error', 'success', 'warning']
            message_wrapper.classList.remove(...error_types)
            message_wrapper.classList.add(type)
            message_wrapper.innerHTML = message
        }
    }

    function objectifyForm(formArray) {
        //serialize data function
        var returnArray = {};
        for (var i = 0; i < formArray.length; i++) {
            returnArray[formArray[i]['name']] = formArray[i]['value'];
        }
        return returnArray;
    }


}



