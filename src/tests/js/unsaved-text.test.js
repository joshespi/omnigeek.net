import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const NOW = new Date('2026-01-15T12:00:00Z').getTime();
const DAY = 24 * 60 * 60 * 1000;
const SERVER = { title: 'Server title', body: 'Server body' };

let listening = [];

const keyFor = (user, post) => `unsaved-text:${user}:${post}`;
const entry = (title, body, savedAt = NOW) => JSON.stringify({ title, body, savedAt });
const seed = (user, post, title = 'Stored title', body = 'Stored body', savedAt = NOW) =>
    localStorage.setItem(keyFor(user, post), entry(title, body, savedAt));
const stored = (user = 1, post = 5) => JSON.parse(localStorage.getItem(keyFor(user, post)));
const storedKeys = () => Object.keys(localStorage).sort();

// A fresh copy of the script, as on a new page load.
async function load() {
    vi.resetModules();
    await import('../../resources/js/unsaved-text.js');
}

// Livewire dispatches browser events on window, with the named arguments as detail.
const dispatch = (name, detail) => window.dispatchEvent(new CustomEvent(name, { detail }));

// Stands in for Alpine and Livewire around one form.
function open({ user = 1, post = 5, server = SERVER } = {}) {
    const form = window.unsavedText(user, post);
    const input = document.body.appendChild(document.createElement('input'));

    form.$wire = {
        form: { ...server },
        set: vi.fn((path, value) => {
            form.$wire.form[path.replace('form.', '')] = value;
        }),
    };
    form.$refs = { title: input };

    // x-bind="listeners": the .window ones are attached to window, with $event set.
    const bound = Object.keys(form.listeners)
        .filter((name) => name.endsWith('.window'))
        .map((name) => {
            const type = name.slice('x-on:'.length, -'.window'.length);
            const handler = (event) => {
                form.$event = event;
                form.listeners[name].call(form);
            };
            window.addEventListener(type, handler);

            return [type, handler];
        });

    // wire:model updates the form before the input event reaches the listener.
    form.type = (text) => {
        Object.assign(form.$wire.form, text);
        form.listeners['x-on:input'].call(form);
    };

    // Alpine removes the listeners and calls destroy() when the form leaves the page.
    form.close = () => {
        bound.forEach(([type, handler]) => window.removeEventListener(type, handler));
        form.destroy();
    };

    form.init();

    return form;
}

beforeEach(async () => {
    vi.useFakeTimers();
    vi.setSystemTime(NOW);
    localStorage.clear();
    document.body.innerHTML = '';

    const add = window.addEventListener.bind(window);
    vi.spyOn(window, 'addEventListener').mockImplementation((type, handler, options) => {
        listening.push([type, handler, options]);
        add(type, handler, options);
    });

    await load();
});

afterEach(() => {
    listening.forEach((args) => window.removeEventListener(...args));
    listening = [];
    vi.clearAllTimers();
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('keeping text', () => {
    it('stores the title and body one second after typing, not before', () => {
        const form = open();
        form.type({ title: 'New title', body: 'New body' });

        vi.advanceTimersByTime(999);
        expect(stored()).toBeNull();

        vi.advanceTimersByTime(1);
        expect(stored()).toEqual({ title: 'New title', body: 'New body', savedAt: NOW + 1000 });
    });

    it('stores only once for a burst of typing', () => {
        const write = vi.spyOn(Storage.prototype, 'setItem');
        const form = open();

        form.type({ body: 'a' });
        vi.advanceTimersByTime(900);
        form.type({ body: 'ab' });
        vi.advanceTimersByTime(900);
        form.type({ body: 'abc' });
        vi.advanceTimersByTime(999);
        expect(write).not.toHaveBeenCalled();

        vi.advanceTimersByTime(5000);
        expect(write).toHaveBeenCalledTimes(1);
        expect(stored().body).toBe('abc');
    });

    it('stores the last words on pagehide without waiting', () => {
        const form = open();
        form.type({ body: 'Last words' });

        window.dispatchEvent(new Event('pagehide'));

        expect(stored()).toMatchObject({ title: 'Server title', body: 'Last words' });
    });

    it('stores the last words on destroy() without waiting', () => {
        const form = open();
        form.type({ body: 'Last words' });

        form.close();

        expect(stored()).toMatchObject({ title: 'Server title', body: 'Last words' });
    });

    it('removes the entry when the text is typed back to what the server had', () => {
        const form = open();
        form.type({ body: 'Changed' });
        vi.advanceTimersByTime(1000);
        expect(stored()).not.toBeNull();

        form.type({ body: SERVER.body });
        vi.advanceTimersByTime(1000);

        expect(stored()).toBeNull();
    });

    it('does not count outer spaces or \\r\\n line endings as a change', () => {
        const form = open({ server: { title: 'Title', body: 'one\r\ntwo' } });

        form.type({ title: '  Title ', body: '\none\ntwo\n\n' });
        vi.advanceTimersByTime(1000);

        expect(stored()).toBeNull();
        expect(form.offer).toBeNull();
    });

    it('treats a missing title and body as empty text', () => {
        const form = open({ post: 'new', server: { title: null, body: null } });

        form.type({ body: 'First words' });
        vi.advanceTimersByTime(1000);

        expect(stored(1, 'new')).toMatchObject({ title: '', body: 'First words' });
    });
});

describe('offering text', () => {
    it('offers stored text that differs from the form', () => {
        seed(1, 5);

        const form = open();

        expect(form.offer).toEqual({ title: 'Stored title', body: 'Stored body', savedAt: NOW });
        expect(form.$wire.form).toEqual(SERVER);
        expect(form.$wire.set).not.toHaveBeenCalled();
    });

    it.each([
        ['identical', SERVER.title, SERVER.body],
        ['identical apart from outer whitespace', ` ${SERVER.title}\r\n`, `${SERVER.body}\n`],
    ])('does not offer stored text that is %s', (_, title, body) => {
        seed(1, 5, title, body);

        expect(open().offer).toBeNull();
    });

    it('does not offer another user or post their text', () => {
        seed(2, 5);
        seed(1, 6);

        expect(open().offer).toBeNull();
    });

    it('does not overwrite the stored text while an offer is open', () => {
        seed(1, 5);
        const before = localStorage.getItem(keyFor(1, 5));
        const form = open();

        form.type({ body: 'Typed over the offer' });
        vi.advanceTimersByTime(1000);
        window.dispatchEvent(new Event('pagehide'));
        form.close();

        expect(localStorage.getItem(keyFor(1, 5))).toBe(before);
    });

    it('keeps no new typing while an offer is open, even if the entry is gone', () => {
        seed(1, 5);
        const form = open();
        localStorage.removeItem(keyFor(1, 5)); // discarded in another tab

        form.type({ body: 'Typed over the offer' });
        vi.advanceTimersByTime(1000);

        expect(stored()).toBeNull();
        expect(form.offer).toMatchObject({ body: 'Stored body' });
    });

    it('offers text stored by another tab instead of overwriting it', () => {
        const form = open();
        form.type({ body: 'Mine' });
        vi.advanceTimersByTime(1000);
        seed(1, 5, 'Other tab', 'Theirs');

        form.type({ body: 'Mine, continued' });
        vi.advanceTimersByTime(1000);

        expect(form.offer).toMatchObject({ title: 'Other tab', body: 'Theirs' });
        expect(stored()).toMatchObject({ title: 'Other tab', body: 'Theirs' });
    });

    it('does not offer back text this form stored itself', () => {
        const form = open();

        form.type({ body: 'First' });
        vi.advanceTimersByTime(1000);
        form.type({ body: 'Second' });
        vi.advanceTimersByTime(1000);

        expect(form.offer).toBeNull();
        expect(stored().body).toBe('Second');
    });
});

describe('restore and discard', () => {
    it('Restore fills the title and body, clears the offer and focuses the title', () => {
        seed(1, 5);
        const form = open();

        form.restore();

        expect(form.$wire.form).toEqual({ title: 'Stored title', body: 'Stored body' });
        // The title is set without a request; the body's request carries both.
        expect(form.$wire.set.mock.calls).toEqual([
            ['form.title', 'Stored title', false],
            ['form.body', 'Stored body'],
        ]);
        expect(form.offer).toBeNull();
        expect(document.activeElement).toBe(form.$refs.title);
        expect(stored()).toMatchObject({ title: 'Stored title', body: 'Stored body' });
    });

    it('Restore cancels a pending save and lets later typing be stored', () => {
        seed(1, 5);
        const form = open();
        form.type({ body: 'Typed over the offer' });

        form.restore();
        vi.advanceTimersByTime(1000);
        expect(stored().body).toBe('Stored body');

        form.type({ body: 'Stored body and more' });
        vi.advanceTimersByTime(1000);

        expect(form.offer).toBeNull();
        expect(stored().body).toBe('Stored body and more');
    });

    it('Discard removes the stored text', () => {
        seed(1, 5);
        const form = open();

        form.discard();

        expect(stored()).toBeNull();
        expect(form.offer).toBeNull();
        expect(form.$wire.form).toEqual(SERVER);
        expect(document.activeElement).toBe(form.$refs.title);
    });

    it('Discard then keeps what was typed while the offer was open', () => {
        seed(1, 5);
        const form = open();
        form.type({ body: 'Typed over the offer' });
        vi.advanceTimersByTime(1000);

        form.discard();

        expect(stored()).toMatchObject({ title: 'Server title', body: 'Typed over the offer' });
        expect(form.offer).toBeNull();
    });
});

describe('clearing', () => {
    it('text-saved removes only that user and post, with no form on the page', () => {
        seed(1, 5);
        seed(1, 50);
        seed(1, 'new');
        seed(2, 5);
        seed(12, 5);

        dispatch('text-saved', { user: 1, post: 5 });

        expect(storedKeys()).toEqual(
            [keyFor(1, 50), keyFor(1, 'new'), keyFor(12, 5), keyFor(2, 5)].sort(),
        );
    });

    it('text-saved removes the entry after the form is gone', () => {
        const form = open({ post: 'new' });
        form.type({ body: 'Published' });
        form.close();
        expect(stored(1, 'new')).not.toBeNull();

        dispatch('text-saved', { user: 1, post: 'new' });

        expect(stored(1, 'new')).toBeNull();
    });

    it.each([
        ['text-saved', { user: 1, post: 5 }],
        ['logged-out', { user: 1 }],
    ])('a pending save does not write the text back after %s', (name, detail) => {
        const form = open();
        form.type({ body: 'Pending' });

        dispatch(name, detail);
        vi.advanceTimersByTime(1000);
        window.dispatchEvent(new Event('pagehide'));
        form.close();

        expect(stored()).toBeNull();
    });

    it.each([
        ['text-saved for another post', 'text-saved', { user: 1, post: 6 }],
        ['logged-out for user 12', 'logged-out', { user: 12 }],
    ])('%s leaves a pending save alone', (_, name, detail) => {
        const form = open();
        form.type({ body: 'Pending' });

        dispatch(name, detail);
        vi.advanceTimersByTime(1000);

        expect(stored().body).toBe('Pending');
    });

    it('logged-out closes an open offer', () => {
        seed(1, 5);
        const form = open();

        dispatch('logged-out', { user: 1 });

        expect(form.offer).toBeNull();
        expect(stored()).toBeNull();
    });

    it.each([
        ['while the form is open', false],
        ['after the form is gone', true],
    ])('text-saved keeps an unanswered offer %s', (_, closeFirst) => {
        seed(1, 'new');
        const form = open({ post: 'new' });
        form.type({ body: 'Something else, published' });
        if (closeFirst) form.close();

        dispatch('text-saved', { user: 1, post: 'new' });
        vi.advanceTimersByTime(1000);

        expect(stored(1, 'new')).toMatchObject({ body: 'Stored body' });
        expect(form.offer).toMatchObject({ body: 'Stored body' });
        expect(open({ post: 'new' }).offer).toMatchObject({ body: 'Stored body' });
    });

    it.each(['restore', 'discard'])('text-saved removes the entry once the offer was answered with %s', (answer) => {
        seed(1, 5);
        const form = open();
        form[answer]();
        form.type({ body: 'Final text' });
        vi.advanceTimersByTime(1000);

        dispatch('text-saved', { user: 1, post: 5 });

        expect(stored()).toBeNull();
    });

    it.each([
        [1, 12],
        [12, 1],
    ])('logged-out removes all of user %i\'s entries and none of user %i\'s', (out, other) => {
        for (const user of [1, 12]) {
            seed(user, 5);
            seed(user, 'new');
        }

        dispatch('logged-out', { user: out });

        expect(storedKeys()).toEqual([keyFor(other, 5), keyFor(other, 'new')].sort());
    });

    it('removes old, broken and incomplete entries on load, and nothing else', async () => {
        const bad = {
            old: entry('t', 'b', NOW - 30 * DAY - 1),
            broken: '{"title":',
            empty: 'null',
            noTitle: JSON.stringify({ body: 'b', savedAt: NOW }),
            noBody: JSON.stringify({ title: 't', savedAt: NOW }),
            noDate: JSON.stringify({ title: 't', body: 'b' }),
            wrongType: entry(1, 'b'),
        };
        for (const [post, raw] of Object.entries(bad)) {
            localStorage.setItem(keyFor(1, post), raw);
        }
        seed(1, 'recent', 't', 'b', NOW - 30 * DAY + 60_000);
        localStorage.setItem('theme', 'dark');
        localStorage.setItem('other:1:5', '{"title":');

        await load();

        expect(storedKeys()).toEqual(['other:1:5', 'theme', keyFor(1, 'recent')]);
        expect(localStorage.getItem('theme')).toBe('dark');
    });
});

describe('storage problems', () => {
    const fail = () => {
        throw new DOMException('no storage', 'QuotaExceededError');
    };

    // Everything an author can do with a form.
    function useForm() {
        const form = open();
        form.type({ body: 'Typed' });
        vi.advanceTimersByTime(1000);
        form.type({ body: SERVER.body });
        vi.advanceTimersByTime(1000);
        form.type({ body: 'Typed again' });
        window.dispatchEvent(new Event('pagehide'));
        form.discard();
        dispatch('text-saved', { user: 1, post: 5 });
        dispatch('logged-out', { user: 1 });
        form.type({ body: 'Still typing' });
        form.close();

        return form;
    }

    it.each(['getItem', 'setItem', 'removeItem'])('nothing breaks when %s throws', async (method) => {
        seed(1, 'new');
        const call = vi.spyOn(Storage.prototype, method).mockImplementation(fail);
        const errors = vi.fn();
        window.addEventListener('error', errors);

        await load();
        const form = useForm();

        expect(call).toHaveBeenCalled();
        expect(errors).not.toHaveBeenCalled();
        expect(form.$wire.form.body).toBe('Still typing');
    });

    it('nothing breaks when storage is blocked altogether', async () => {
        const blocked = vi.fn(fail);
        vi.stubGlobal('localStorage', new Proxy({}, { get: blocked, ownKeys: blocked }));
        const errors = vi.fn();
        window.addEventListener('error', errors);

        await load();
        const form = useForm();

        expect(blocked).toHaveBeenCalled();
        expect(errors).not.toHaveBeenCalled();
        expect(form.offer).toBeNull();
        expect(form.$wire.form.body).toBe('Still typing');
    });

    it('does not offer back its own older text after a failed write', () => {
        const form = open();
        form.type({ body: 'A' });
        vi.advanceTimersByTime(1000);

        const write = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(fail);
        form.type({ body: 'AB' });
        vi.advanceTimersByTime(1000);
        expect(stored().body).toBe('A');

        write.mockRestore();
        form.type({ body: 'ABC' });
        vi.advanceTimersByTime(1000);

        expect(form.offer).toBeNull();
        expect(stored().body).toBe('ABC');
    });

    it('stores text again once a full storage has room', () => {
        const write = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(fail);
        const form = open();
        form.type({ body: 'Too big' });
        vi.advanceTimersByTime(1000);
        expect(stored()).toBeNull();

        write.mockRestore();
        form.type({ body: 'Fits' });
        vi.advanceTimersByTime(1000);

        expect(stored().body).toBe('Fits');
    });
});
