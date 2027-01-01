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
    // text the visitor typed and has not saved yet: the browser asks before the page is left
    let has_unsaved_changes = false;
    // only the visitor's own input: scripts (select boxes, upload fields) also fire change while they start
    const mark_changed = (event) => {
        if (event.isTrusted) {
            has_unsaved_changes = true;
        }
    };
    currentForm.addEventListener('input', mark_changed);
    currentForm.addEventListener('change', mark_changed);
    // TinyMCE types in an iframe (tinymce.js)
    currentForm.addEventListener('fus-editor-changed', () => {
        has_unsaved_changes = true;
    });
    window.addEventListener('beforeunload', (event) => {
        if (has_unsaved_changes) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    // a visitor without an account sends each post once, the next one starts on a new page
    let sent = false;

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
        if (saving || sent) {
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
            // a file that is still uploading has no id yet: wait for it instead of leaving it out
            if (has_pending_uploads(currentForm)) {
                show_message('warning', fe_data.translations.uploads_pending)
            }
            if (!(await wait_for_uploads(currentForm))) {
                show_message('error', fe_data.translations.upload_failed)
                return;
            }
            // after the uploads: an EditorJS image block has its URL only when its upload is done
            await save_editors()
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
        let status = 0;
        try {
            const response = await fetch(fe_data.rest_url_update_form, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-WP-Nonce': fe_data.nonce
                }
            });
            status = response.status;
            // a security plugin or the host firewall may answer with its own HTML page
            data = await response.json().catch(() => null);
        } finally {
            reset_captchas();
        }

        currentForm.querySelectorAll('.field_error').forEach((elem) => { elem.classList.remove('field_error') });
        clear_field_errors(currentForm);

        if (!data || !data.success) {
            if ((status === 401 || status === 403) && ['rest_forbidden', 'rest_cookie_invalid_nonce'].includes(data?.code)) {
                // WordPress refused the request itself: logged out or the page is too old.
                // The text stays in the form, the visitor can log in in another tab and send it again.
                show_message('error', fe_data.is_user_logged_in ? fe_data.translations.session_expired : fe_data.translations.page_expired)
            } else if (!data || status === 401 || status === 403) {
                // another plugin or the host blocked the request (REST API switched off, firewall)
                show_message('error', fe_data.translations.request_blocked)
            } else {
                // the plugin sends {data: {message}}, some errors {data: "text"}, WordPress errors {message}
                show_message('error', typeof data?.data === 'string' ? data.data : (data?.data?.message || data?.message))
            }
            highlight_field(data?.data?.field)
            return false;
        }

        has_unsaved_changes = false;

        const saved = data.data;
        const redirects = window.fus_is_valid_url(saved.redirect_to);

        // A visitor without an account can never edit the post: no edit mode for them
        if (saved.is_guest && !redirects) {
            show_sent(saved);
            return false;
        }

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

        if (redirects) {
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
     * A visitor without an account sent the post: the form makes way for the message and
     * a link to an empty form. A new page load starts captchas, editors and uploads over.
     *
     * @param {Object} saved answer of the server.
     */
    function show_sent(saved) {
        sent = true;

        let message = currentForm.querySelector('#fus-message-wrap');
        if (!message) {
            // messages are set to show as pop-ups, this one has to stay on the page
            message = document.createElement('div');
            message.id = 'fus-message-wrap';
            message.setAttribute('role', 'status');
        }

        // the same markup as the form buttons, so the link looks like them in every design
        const actions = document.createElement('div');
        actions.className = 'fus-form-block-header fus-form-sent-actions';
        const bar = actions.appendChild(document.createElement('div'));
        bar.className = 'sub-header';
        const link = bar.appendChild(document.createElement('a'));
        link.className = 'editor-button big fus-submit-another fus-button-primary';
        link.href = empty_form_url();
        link.textContent = fe_data.translations.submit_another;
        // the button colors of the form
        const button_style = submit_buttons[0]?.getAttribute('style');
        if (button_style) {
            link.setAttribute('style', button_style);
        }

        currentForm.append(message, actions);
        message.classList.remove('error', 'success', 'warning');
        message.classList.add(saved.message_type || 'success');
        message.innerHTML = saved.message || fe_data.translations.post_sent;
        currentForm.classList.add('fus-sent');
        message.scrollIntoView({ block: 'center' });
        link.focus({ preventScroll: true });
    }

    /**
     * @return {string} this page without the post in its address
     */
    function empty_form_url() {
        const url = new URL(window.location.href);
        url.searchParams.delete('post_id');
        url.hash = '';
        return url.toString();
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
                timer: 2500,
                customClass: { popup: 'fus-swal-toast' }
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



