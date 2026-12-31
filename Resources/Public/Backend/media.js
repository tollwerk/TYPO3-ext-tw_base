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
 * The module as the server shows it now, empty if the server does not answer; the next update tries again
 *
 * @param {URL} address Address of the module
 *
 * @return {Promise<string>}
 */
const load = (address) => fetch(address, { credentials: 'same-origin' })
    .then((response) => (response.ok ? response.text() : ''))
    .catch(() => '');

/**
 * Take over the parts of the module that have changed
 *
 * @return {Promise<void>}
 */
const update = async () => {
    // Without a visit of the user, the session must end in its time
    const address = new URL(window.location.href);
    address.searchParams.set('skipSessionUpdate', '1');
    const page = new DOMParser().parseFromString(await load(address), 'text/html');
    const parts = page.querySelectorAll('[data-tw-base-media-part]');
    root.querySelectorAll('[data-tw-base-media-part]').forEach((part, index) => {
        // An unchanged status stays, so that a screen reader does not announce it again
        if (parts[index] && (parts[index].innerHTML !== part.innerHTML)) {
            part.innerHTML = parts[index].innerHTML;
        }
    });
};

if (root !== null) {
    const button = root.querySelector('[data-tw-base-media-pause]');
    // The next update waits for the answer to the last one, and a hidden tab needs none
    const start = () => {
        const current = window.setTimeout(async () => {
            if (!document.hidden) {
                await update();
            }
            if (timer === current) {
                start();
            }
        }, interval);
        timer = current;
    };
    button.hidden = false;
    button.addEventListener('click', () => {
        const paused = timer === 0;
        if (paused) {
            start();
            update();
        } else {
            window.clearTimeout(timer);
            timer = 0;
        }
        button.textContent = paused ? button.dataset.twBaseMediaPause : button.dataset.twBaseMediaResume;
    });
    start();
}
