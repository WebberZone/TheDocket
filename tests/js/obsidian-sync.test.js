import assert from 'node:assert/strict';
import { mkdtemp, readdir, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { sync } from '../../clients/obsidian-sync.mjs';

test('writes one note per article, keeps it on rename and stays inside the folder', async () => {
    const folder = await mkdtemp(join(tmpdir(), 'docket-'));
    const reply = (notes) => ({ url: 'https://docket.test/', token: 't', folder, request: async () => ({ ok: true, json: async () => ({ notes, next: null }) }) });

    try {
        assert.equal(await sync(reply([{ id: 1, file: 'Old (docket-1).md', markdown: 'a' }])), 1);
        assert.equal(await sync(reply([{ id: 1, file: 'Old (docket-1).md', markdown: 'a' }])), 0);
        await sync(reply([{ id: 1, file: '../New (docket-1).md', markdown: 'b' }]));

        assert.deepEqual(await readdir(folder), ['New (docket-1).md']);
        assert.equal(await readFile(join(folder, 'New (docket-1).md'), 'utf8'), 'b');
    } finally {
        await rm(folder, { recursive: true });
    }
});
