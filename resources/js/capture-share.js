export function initCaptureShare(root, browser = globalThis) {
    const button = root.querySelector('[data-shortcut-share]');
    const status = root.querySelector('[data-shortcut-share-status]');

    if (!button || !status) {
        return;
    }

    if (!browser.navigator?.share || !browser.navigator?.canShare || !browser.fetch || !browser.File) {
        status.textContent = 'Sharing this file is unavailable here. Use the separate download button instead.';
        return;
    }

    let file = null;
    button.disabled = true;

    browser.fetch(button.dataset.shortcutUrl, { credentials: 'same-origin' })
        .then((response) => {
            const contentType = response.headers.get('Content-Type') ?? '';

            if (!response.ok || response.redirected || !contentType.includes('application/octet-stream')) {
                throw new Error('Shortcut file unavailable');
            }

            return response.blob();
        })
        .then((blob) => {
            const shortcutFile = new browser.File([blob], `${button.dataset.shortcutTitle}.shortcut`, { type: 'application/octet-stream' });

            if (!browser.navigator.canShare({ files: [shortcutFile] })) {
                throw new Error('File sharing unavailable');
            }

            file = shortcutFile;
            button.hidden = false;
            button.disabled = false;
        })
        .catch(() => {
            button.hidden = true;
            status.textContent = 'Sharing this file is unavailable here. Use the separate download button instead.';
        });

    button.addEventListener('click', () => {
        if (!file) {
            return;
        }

        try {
            Promise.resolve(browser.navigator.share({ files: [file], title: button.dataset.shortcutTitle }))
                .then(() => {
                    status.textContent = 'The share sheet closed. Continue in Shortcuts if you selected it.';
                })
                .catch((error) => {
                    status.textContent = error.name === 'AbortError'
                        ? 'Sharing was canceled. You can use the separate download button instead.'
                        : 'Could not open sharing. Use the separate download button instead.';
                });
        } catch {
            status.textContent = 'Could not open sharing. Use the separate download button instead.';
        }
    });
}
