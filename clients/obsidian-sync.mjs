#!/usr/bin/env node
/**
 * Write your Docket highlights into a folder of an Obsidian vault, one note
 * per article. Run it on the computer that holds the vault (Node 18 or later):
 *
 *   DOCKET_URL=https://docket.example DOCKET_TOKEN=... node obsidian-sync.mjs "/path/to/Vault/Docket"
 *
 * Its notes are rewritten on each run, so keep your own writing in other
 * notes and link to them. Nothing is ever deleted.
 *
 * @since 0.22.0
 */
import { mkdir, readdir, readFile, rename, writeFile } from 'node:fs/promises';
import { basename, join } from 'node:path';
import { pathToFileURL } from 'node:url';

export async function sync({ url, token, folder, request = fetch }) {
    await mkdir(folder, { recursive: true });
    let written = 0;

    for (let after = 0; after !== null; ) {
        const response = await request(`${url.replace(/\/+$/, '')}/api/highlights/notes?after=${after}`, {
            headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
            redirect: 'error',
        });

        if (!response.ok) {
            throw new Error(`The Docket answered ${response.status}. Check the address, the token, and that Obsidian is turned on under Settings, Sync.`);
        }

        const { notes, next } = await response.json();
        const existing = await readdir(folder);

        for (const note of notes) {
            const name = basename(String(note.file).replace(/\\/g, '/'));
            const suffix = `(docket-${Number(note.id)}).md`;

            if (!name.endsWith(suffix)) {
                continue;
            }

            const path = join(folder, name);
            const old = existing.find((file) => file.endsWith(suffix));

            // A renamed article keeps its one note.
            if (old && old !== name) {
                await rename(join(folder, old), path);
            }

            if ((await readFile(path, 'utf8').catch(() => null)) !== note.markdown) {
                await writeFile(path, note.markdown);
                written += 1;
            }
        }

        after = next;
    }

    return written;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const { DOCKET_URL: url, DOCKET_TOKEN: token } = process.env;
    const folder = process.argv[2];

    if (!url || !token || !folder) {
        console.error('Usage: DOCKET_URL=... DOCKET_TOKEN=... node obsidian-sync.mjs <folder>');
        process.exit(1);
    }

    sync({ url, token, folder }).then(
        (written) => console.log(`${written} notes written.`),
        (error) => {
            console.error(error.message);
            process.exit(1);
        },
    );
}
