/**
 * Tests of the module of the media in the backend
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const markup = (open) => `<div data-tw-base-media>
    <div role="status" data-tw-base-media-part>lean-media is at work</div>
    <div data-tw-base-media-part>${open}</div>
    <button data-tw-base-media-pause="Pause" data-tw-base-media-resume="Resume" hidden>Pause</button>
</div>`;

const parts = () => [...document.querySelectorAll('[data-tw-base-media-part]')];

beforeEach(async () => {
    vi.resetModules();
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, text: async () => markup(4) })));
    document.body.innerHTML = markup(5);
    await import('../../Resources/Public/Backend/media.js');
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

describe('module of the media', () => {
    it('takes over what has changed and leaves the rest', async () => {
        const status = parts()[0].firstChild;
        await vi.advanceTimersByTimeAsync(10000);

        expect(parts()[1].textContent).toBe('4');
        expect(parts()[0].firstChild).toBe(status);
    });

    it('stops and goes on with the button', async () => {
        const button = document.querySelector('button');
        expect(button.hidden).toBe(false);
        button.click();
        await vi.advanceTimersByTimeAsync(30000);

        expect(button.textContent).toBe('Resume');
        expect(fetch).not.toHaveBeenCalled();

        button.click();
        await vi.advanceTimersByTimeAsync(0);
        expect(button.textContent).toBe('Pause');
        expect(parts()[1].textContent).toBe('4');
    });

    it('waits for an answer, rests in a hidden tab and lets the session end', async () => {
        let answer;
        fetch.mockImplementationOnce(() => new Promise((resolve) => { answer = resolve; }));
        await vi.advanceTimersByTimeAsync(40000);
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(String(fetch.mock.calls[0][0])).toContain('skipSessionUpdate=1');

        const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
        answer({ ok: false });
        await vi.advanceTimersByTimeAsync(30000);
        expect(fetch).toHaveBeenCalledTimes(1);

        hidden.mockReturnValue(false);
        await vi.advanceTimersByTimeAsync(10000);
        expect(fetch).toHaveBeenCalledTimes(2);
        hidden.mockRestore();
    });

    it('keeps the state when an update fails', async () => {
        fetch.mockRejectedValueOnce(new TypeError('offline')).mockResolvedValueOnce({ ok: false });
        await vi.advanceTimersByTimeAsync(20000);
        expect(parts()[1].textContent).toBe('5');

        await vi.advanceTimersByTimeAsync(10000);
        expect(parts()[1].textContent).toBe('4');
    });
});
