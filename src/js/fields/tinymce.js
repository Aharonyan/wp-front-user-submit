/**
 * TinyMCE fields write their HTML into their textarea, which the form sends.
 * The form also syncs them right before it sends (front-form.js).
 *
 * Only an editor that has loaded its content may write the textarea. Writing it on mouse
 * events wiped the post content when the pointer was over the form while TinyMCE was still
 * starting (getContent() is empty then). getContent() keeps the <p> markup the field always
 * saved; editor.save() would strip it (wpautop setting).
 */

const SYNC_DELAY_MS = 300;

/**
 * @param {HTMLElement} container form or document
 */
export function syncTinyMceFields(container = document) {
    if (!window.tinymce) {
        return;
    }
    container.querySelectorAll('.textarea-field.tinymce textarea').forEach((textarea) => {
        const editor = window.tinymce.get(textarea.id);
        if (editor && editor.initialized && !editor.removed && !editor.isHidden()) {
            textarea.value = editor.getContent();
        }
    });
}

/**
 * The field's placeholder as a grey hint inside the empty editor (WordPress ships TinyMCE 4,
 * which has no placeholder option). It is never part of the content.
 */
const showPlaceholder = (editor, text) => {
    const update = () => {
        const body = editor.getBody();
        if (body) {
            body.classList.toggle('fus-tinymce-empty', editor.dom.isEmpty(body));
        }
    };
    const start = () => {
        editor.getBody().setAttribute('data-placeholder', text);
        editor.dom.addStyle('body.fus-tinymce-empty::before{content:attr(data-placeholder);color:#8c8f94;position:absolute;pointer-events:none;}');
        update();
    };
    // editors that loaded before this script ran have fired "init" already
    if (editor.initialized) {
        start();
    } else {
        editor.on('init', start);
    }
    editor.on('input change keyup SetContent undo redo', update);
};

export default ($) => {
    const watch = (editor) => {
        const textarea = editor && editor.id ? document.getElementById(editor.id) : null;
        if (!textarea || !textarea.closest('.textarea-field.tinymce')) {
            return;
        }
        const placeholder = textarea.closest('.textarea-field.tinymce').dataset.placeholder;
        if (placeholder) {
            showPlaceholder(editor, placeholder);
        }
        let timer = null;
        editor.on('change input undo redo', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                syncTinyMceFields(textarea.closest('.textarea-field.tinymce'));
                // the editor is in an iframe: tell the form that the text changed
                textarea.dispatchEvent(new CustomEvent('fus-editor-changed', { bubbles: true }));
            }, SYNC_DELAY_MS);
        });
    };

    $(document).ready(function () {
        if (!window.tinymce) {
            return;
        }
        window.tinymce.editors.forEach(watch);
        window.tinymce.on('AddEditor', (event) => watch(event.editor));
    })
}
