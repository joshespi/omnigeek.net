// Keeps a post's title and body in this browser until the server has saved them.
// One entry per user and post, so accounts sharing a browser never see each other's text.
const PREFIX = 'unsaved-text:';
const MAX_AGE = 30 * 24 * 60 * 60 * 1000;
const SAVE_DELAY = 1000;

const keyFor = (user, post) => `${PREFIX}${user}:${post}`;

// Storage can be blocked or full. Losing this safety net must never break the editor.
function attempt(callback) {
    try {
        return callback();
    } catch {
        return null;
    }
}

function parseEntry(raw) {
    const entry = attempt(() => JSON.parse(raw));
    const valid =
        typeof entry?.title === 'string' &&
        typeof entry.body === 'string' &&
        Date.now() - entry.savedAt < MAX_AGE;

    return valid ? entry : null;
}

const read = (key) => attempt(() => parseEntry(localStorage.getItem(key)));
// True when the text was stored.
const write = (key, text) =>
    attempt(() => {
        localStorage.setItem(key, JSON.stringify({ ...text, savedAt: Date.now() }));
        return true;
    });
const remove = (key) => attempt(() => localStorage.removeItem(key));

function removeWhere(matches) {
    attempt(() =>
        Object.keys(localStorage)
            .filter((key) => key.startsWith(PREFIX) && matches(key))
            .forEach(remove),
    );
}

// The server trims what it saves, so outer whitespace alone is not unsaved work.
const normalize = (text) => text.replace(/\r\n/g, '\n').trim();
const same = (a, b) =>
    normalize(a.title) === normalize(b.title) && normalize(a.body) === normalize(b.body);

removeWhere((key) => !read(key));

// Keys whose stored text was offered and not answered yet. A save must not clear that text:
// it is not what the author just saved.
const unanswered = new Set();

// On window, not in the form below: a saved or logged-out form may already be off the page.
window.addEventListener('text-saved', ({ detail }) => {
    const key = keyFor(detail.user, detail.post);
    if (!unanswered.has(key)) remove(key);
});
window.addEventListener('logged-out', ({ detail }) =>
    removeWhere((key) => key.startsWith(keyFor(detail.user, ''))),
);

window.unsavedText = function (user, post) {
    const key = keyFor(user, post);
    let timer = null;
    let pending = null; // typed, not stored yet
    let kept = null; // what this form last stored, to recognise text from elsewhere
    let original = null; // what the server had when the form opened

    const forgetPending = () => {
        clearTimeout(timer);
        pending = null;
    };

    return {
        offer: null,

        // Bound to the form with x-bind, which calls these with the scope as "this".
        listeners: {
            'x-on:input'() {
                this.typed();
            },
            'x-on:pagehide.window'() {
                this.keep();
            },
            'x-on:text-saved.window'() {
                this.saved(this.$event.detail);
            },
            'x-on:logged-out.window'() {
                this.loggedOut(this.$event.detail);
            },
        },

        init() {
            original = this.formText();
            unanswered.delete(key);
            this.offerStored(original);
        },

        // Leaving within the delay still keeps the last words.
        destroy() {
            this.keep();
        },

        formText() {
            return { title: this.$wire.form.title ?? '', body: this.$wire.form.body ?? '' };
        },

        // Offers stored text this form did not write. True when there is some.
        offerStored(current) {
            const stored = read(key);
            if (!stored || same(stored, current) || (kept && same(stored, kept))) return false;
            this.offer = stored;
            unanswered.add(key);
            return true;
        },

        typed() {
            forgetPending();
            pending = this.formText();
            timer = setTimeout(() => this.keep(), SAVE_DELAY);
        },

        keep() {
            const text = pending;
            forgetPending();

            // Unanswered text, here or from another tab, is never overwritten.
            if (!text || this.offer || this.offerStored(text)) return;

            if (same(text, original)) {
                kept = null;
                remove(key);
            } else if (write(key, text)) {
                // After a failed write the entry still holds what was kept before.
                kept = text;
            }
        },

        restore() {
            const { title, body } = this.offer;
            forgetPending();
            kept = { title, body };
            this.closeOffer();
            this.$wire.set('form.title', title, false);
            this.$wire.set('form.body', body);
            this.$refs.title.focus();
        },

        discard() {
            this.closeOffer();
            remove(key);
            // Typing was on hold while the question was open.
            pending = this.formText();
            this.keep();
            this.$refs.title.focus();
        },

        // An unanswered offer stays open: its text is still stored.
        saved(detail) {
            if (keyFor(detail.user, detail.post) !== key) return;
            forgetPending();
            kept = null;
        },

        loggedOut(detail) {
            if (detail.user !== user) return;
            forgetPending();
            kept = null;
            this.closeOffer();
        },

        closeOffer() {
            this.offer = null;
            unanswered.delete(key);
        },
    };
};
