/**
 * Keeps the module of the media up to date until someone pauses it
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwBase
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-base
 */
const root = document.querySelector('[data-tw-base-media]');
const interval = 10000;
let timer = 0;

/**
 * Take over the parts of the module that have changed
 *
 * @return {Promise<void>}
 */
const update = async () => {
    try {
        const response = await fetch(window.location.href, { credentials: 'same-origin' });
        const page = new DOMParser().parseFromString(response.ok ? await response.text() : '', 'text/html');
        const parts = page.querySelectorAll('[data-tw-base-media-part]');
        root.querySelectorAll('[data-tw-base-media-part]').forEach((part, index) => {
            // An unchanged status stays, so that a screen reader does not announce it again
            if (parts[index] && (parts[index].innerHTML !== part.innerHTML)) {
                part.innerHTML = parts[index].innerHTML;
            }
        });
    } catch {
        // The next update tries again
    }
};

if (root !== null) {
    const button = root.querySelector('[data-tw-base-media-pause]');
    const start = () => {
        timer = window.setInterval(update, interval);
    };
    button.hidden = false;
    button.addEventListener('click', () => {
        const paused = timer === 0;
        if (paused) {
            start();
            update();
        } else {
            window.clearInterval(timer);
            timer = 0;
        }
        button.textContent = paused ? button.dataset.twBaseMediaPause : button.dataset.twBaseMediaResume;
    });
    start();
}
