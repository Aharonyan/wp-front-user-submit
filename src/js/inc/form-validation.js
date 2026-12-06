/**
 * Required fields are checked in the browser before the form is sent, and every
 * empty one gets its message at once. The server checks them again, but it
 * stops at the first one.
 *
 * The form lists its required fields in data-required-fields (type, name and
 * message, see Editor::required_fields). A field that is not on the page (a
 * theme template without it) is skipped and left to the server.
 */

const ERROR_CLASS = 'field_error';
const MESSAGE_CLASS = 'fus-field-error';

let message_count = 0;

/**
 * Form controls with this name
 *
 * @param {HTMLFormElement} form
 * @param {string} name
 * @return {Element[]}
 */
const controls = (form, name) => {
    const item = form.elements.namedItem(name);
    if (!item) {
        return [];
    }
    return item instanceof Element ? [item] : [...item];
};

const is_blank = (control) => !control || control.value.trim() === '';

/**
 * Move into an editor that is not a form control (EditorJS, Markdown)
 *
 * @param {Element} wrap the field wrapper.
 */
export const focus_editor = (wrap) => {
    const code_mirror = wrap.querySelector('.CodeMirror');
    if (code_mirror && code_mirror.CodeMirror) {
        code_mirror.CodeMirror.focus();
        return;
    }
    wrap.querySelector('[contenteditable="true"]')?.focus();
};

/**
 * A field with one control the user types into
 */
const single = (form, name, wrap_selector) => {
    const [control] = controls(form, name);
    if (!control || control.type === 'hidden') {
        return null;
    }
    return { wrap: control.closest(wrap_selector) || control.parentElement, control, empty: is_blank(control) };
};

const choice_group = (form, name, wrap_selector) => {
    const options = controls(form, name);
    if (!options.length) {
        return null;
    }
    const wrap = options[0].closest(wrap_selector) || options[0].parentElement;
    return { wrap, control: options[0], described: wrap, empty: !options.some((option) => option.checked) };
};

const select = (form, name) => {
    const [control] = controls(form, name);
    if (!control) {
        return null;
    }
    const empty = ![...control.selectedOptions].some((option) => option.value !== '');
    return { wrap: control.closest('.select-wrap') || control.parentElement, control, empty };
};

const editor_js = (form, name) => {
    const [input] = controls(form, `editor_js[${name}]`);
    if (!input) {
        return null;
    }
    let blocks = [];
    try {
        blocks = JSON.parse(input.value || '{}').blocks || [];
    } catch (error) {
        blocks = [];
    }
    const wrap = input.closest('.fus-editor-js-field-wrap') || input.parentElement;
    return { wrap, described: wrap.querySelector('[role="group"]') || wrap, empty: !blocks.length, focus: () => focus_editor(wrap) };
};

const markdown = (form, name) => {
    const [textarea] = controls(form, `md_editor[${name}]`);
    if (!textarea) {
        return null;
    }
    const wrap = textarea.closest('.fus-md-editor-field-wrap') || textarea.parentElement;
    return { wrap, described: wrap.querySelector('[role="group"]') || wrap, empty: is_blank(textarea), focus: () => focus_editor(wrap) };
};

const tinymce = (form, name) => {
    const [textarea] = controls(form, `tinymce[${name}]`);
    if (!textarea) {
        return null;
    }
    const editor = window.tinymce?.get?.(textarea.id);
    return {
        wrap: textarea.closest('.textarea-field') || textarea.parentElement,
        control: textarea,
        empty: is_blank(textarea),
        focus: editor ? () => editor.focus() : null,
    };
};

const file = (form, name) => {
    const wrap = form.querySelector(`.file-${CSS.escape(name)}-wrap`);
    const input = wrap?.querySelector('input.file_field');
    if (!input) {
        return null;
    }
    let ids = [];
    try {
        ids = JSON.parse(input.value || '[]');
    } catch (error) {
        ids = [];
    }
    // a file that is still uploading has no id yet
    const empty = !(Array.isArray(ids) && ids.some(Boolean));
    return { wrap, control: wrap.querySelector('.filepond--browser, input[type="file"]'), described: wrap, empty };
};

const featured_image = (form) => {
    const [input] = controls(form, 'thumb_img_id');
    if (!input) {
        return null;
    }
    const wrap = input.closest('.thumb-img-wrap') || input.parentElement;
    return { wrap, control: wrap.querySelector('input[type="file"], button'), described: wrap, empty: !(Number(input.value) > 0) };
};

const google_map = (form, name) => {
    const [place] = controls(form, `google_map[${name}]`);
    if (!place) {
        return null;
    }
    const [search] = controls(form, `google_map_input[${name}]`);
    return { wrap: place.closest('.fe_custom_field') || place.parentElement, control: search, empty: is_blank(place) };
};

/**
 * The field of a rule on the page, or null when it is not there
 *
 * @param {HTMLFormElement} form
 * @param {{type: string, name: string}} rule
 * @return {object|null} wrap, control to focus, element described by the message, and whether it is empty
 */
const find_field = (form, { type, name }) => {
    if (type.indexOf('tax_') === 0) {
        return select(form, `tax[${type.slice(4)}][ids]`);
    }

    switch (type) {
        case 'post_title':
            return single(form, 'post_title', '.fus-post-title');
        case 'text':
            return single(form, `text_fields[${name}]`, '.fe_custom_field');
        case 'number':
            return single(form, `number[${name}]`, '.fe_custom_field');
        case 'date':
            return single(form, `date[${name}]`, '.fe_custom_field');
        case 'textarea':
            return single(form, `textarea[${name}]`, '.textarea-field');
        case 'tinymce':
            return tinymce(form, name);
        case 'md_editor':
            return markdown(form, name);
        case 'post_content_editor_js':
            return editor_js(form, name);
        case 'select':
            return select(form, `select[${name}][ids]`);
        case 'radio-group':
            return choice_group(form, `radio[${name}][ids]`, '.radio-wrap');
        case 'checkbox-group':
            return choice_group(form, `checkbox[${name}][ids][]`, '.checkbox-wrap');
        case 'file':
            return file(form, name);
        case 'featured_image':
            return featured_image(form);
        case 'google_map':
            return google_map(form, name);
        default:
            return null;
    }
};

const clear_error = (wrap) => {
    wrap.classList.remove(ERROR_CLASS);
    wrap.querySelectorAll(`.${MESSAGE_CLASS}`).forEach((note) => {
        const selector = `[aria-describedby~="${note.id}"]`;
        // a choice group is described as a whole
        const described = [...(wrap.matches(selector) ? [wrap] : []), ...wrap.querySelectorAll(selector)];
        described.forEach((element) => {
            const ids = element.getAttribute('aria-describedby').split(' ').filter((id) => id && id !== note.id);
            if (ids.length) {
                element.setAttribute('aria-describedby', ids.join(' '));
            } else {
                element.removeAttribute('aria-describedby');
            }
            element.removeAttribute('aria-invalid');
        });
        note.remove();
    });
};

const show_error = (field, message) => {
    const { wrap } = field;
    const note = document.createElement('p');
    message_count += 1;
    note.id = `fus-field-error-${message_count}`;
    note.className = MESSAGE_CLASS;
    note.textContent = message;
    wrap.classList.add(ERROR_CLASS);
    wrap.appendChild(note);

    const described = field.described || field.control;
    if (described && wrap.contains(described)) {
        const ids = (described.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        described.setAttribute('aria-describedby', [...ids, note.id].join(' '));
        described.setAttribute('aria-invalid', 'true');
    }

    // the message goes away as soon as the user changes the field
    const clear = () => {
        wrap.removeEventListener('input', clear);
        wrap.removeEventListener('change', clear);
        clear_error(wrap);
    };
    wrap.addEventListener('input', clear);
    wrap.addEventListener('change', clear);
};

/**
 * Remove the messages of the last check
 *
 * @param {HTMLFormElement} form
 */
export const clear_field_errors = (form) => {
    form.querySelectorAll(`.${MESSAGE_CLASS}`).forEach((note) => {
        const wrap = note.parentElement;
        if (wrap) {
            clear_error(wrap);
        }
    });
};

/**
 * Check the required fields, show a message under every empty one and move to the first
 *
 * @param {HTMLFormElement} form
 * @return {boolean} true when every required field is filled
 */
export const validate_required_fields = (form) => {
    clear_field_errors(form);

    let rules = [];
    try {
        rules = JSON.parse(form.dataset.requiredFields || '[]');
    } catch (error) {
        return true;
    }
    if (!Array.isArray(rules)) {
        return true;
    }

    const empty_fields = [];
    rules.forEach((rule) => {
        const field = rule && typeof rule.type === 'string' ? find_field(form, rule) : null;
        if (field && field.wrap && field.empty) {
            show_error(field, rule.message);
            empty_fields.push(field);
        }
    });

    if (!empty_fields.length) {
        return true;
    }

    const [first] = empty_fields;
    first.wrap.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
    if (first.focus) {
        first.focus();
    } else if (first.control && typeof first.control.focus === 'function') {
        first.control.focus({ preventScroll: true });
    }

    return false;
};
