/**
 * Emoji in EditorJS
 *
 * When the browser lacks the newest emoji, WordPress (wp-emoji.js) shows every
 * emoji on the page as <img class="emoji">, also inside the editor. EditorJS
 * removes images from text on save, so the emoji would be lost. The editor
 * holder has the wp-exclude-emoji class, which WordPress skips when it goes
 * through the page, and blocks added later get their emoji back before a save.
 */

/**
 * Put the emoji characters back in place of WordPress emoji images
 *
 * @param {HTMLElement|null} holder EditorJS holder element.
 */
export const restoreEmoji = (holder) => {
    holder?.querySelectorAll('img.emoji').forEach((image) => {
        // wp-emoji does not parse again a text node that replaced an emoji image it could not load
        image.setAttribute('data-error', 'load-failed');
        image.replaceWith(document.createTextNode(image.alt));
    });
};

/**
 * editor.save() that keeps emoji
 *
 * @param {Object}           editor EditorJS instance.
 * @param {HTMLElement|null} holder EditorJS holder element.
 * @return {Promise<Object>} saved data
 */
export const saveEditor = (editor, holder) => {
    restoreEmoji(holder);
    return editor.save();
};
