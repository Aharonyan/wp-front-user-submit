/**
 * "WordPress block" card for EditorJS
 *
 * Shows a part of the post that EditorJS cannot edit (a Gutenberg block,
 * an image, a shortcode, HTML). The author can move or delete the card;
 * its markup is saved back unchanged. The markup is never shown as HTML,
 * only its name, text and first image.
 *
 * The tool has no toolbox entry: cards come only from the post
 * (inc/fields/EditorJsBlocks.php), signed by the server, and the
 * server checks the signature on save.
 */
export const WP_BLOCK_TYPE = 'wpBlock';

const isSafeImageUrl = (url) => {
    try {
        const parsed = new URL(url, window.location.href);
        return parsed.protocol === 'https:' || parsed.protocol === 'http:';
    } catch {
        return false;
    }
};

export default class WpBlock {
    static get isReadOnlySupported() {
        return true;
    }

    constructor({ data, config }) {
        this.data = {
            html: typeof data?.html === 'string' ? data.html : '',
            title: typeof data?.title === 'string' ? data.title : '',
            text: typeof data?.text === 'string' ? data.text : '',
            url: typeof data?.url === 'string' ? data.url : '',
            // server signature: the card was shown for this post (EditorJsBlocks::sign_cards)
            sig: typeof data?.sig === 'string' ? data.sig : '',
        };
        this.config = config || {};
    }

    render() {
        const card = document.createElement('div');
        card.className = 'fus-wp-block';
        card.contentEditable = 'false';

        const title = document.createElement('div');
        title.className = 'fus-wp-block-title';
        title.textContent = this.data.title || this.config.title || 'WordPress block';
        card.appendChild(title);

        if (this.data.url && isSafeImageUrl(this.data.url)) {
            const image = document.createElement('img');
            image.className = 'fus-wp-block-image';
            image.alt = '';
            image.loading = 'lazy';
            image.src = this.data.url;
            card.appendChild(image);
        }

        if (this.data.text) {
            const text = document.createElement('div');
            text.className = 'fus-wp-block-text';
            text.textContent = this.data.text;
            card.appendChild(text);
        }

        if (this.config.note) {
            const note = document.createElement('div');
            note.className = 'fus-wp-block-note';
            note.textContent = this.config.note;
            card.appendChild(note);
        }

        return card;
    }

    save() {
        return { ...this.data };
    }

    validate(savedData) {
        return typeof savedData.html === 'string' && savedData.html.trim() !== '';
    }
}
