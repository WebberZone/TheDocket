import { copyFileSync, existsSync, mkdirSync, unlinkSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDirectory = dirname(fileURLToPath(import.meta.url));
const source = resolve(scriptDirectory, '../../resources/downloads/Share to Docket.shortcut');
const destination = resolve(scriptDirectory, '../public/downloads/Share to Docket.shortcut');
const obsolete = [
    resolve(scriptDirectory, '../public/downloads/save-to-docket.shortcut'),
    resolve(scriptDirectory, '../public/downloads/Share-to-Docket.shortcut'),
];

mkdirSync(dirname(destination), { recursive: true });
copyFileSync(source, destination);
obsolete.filter(existsSync).forEach(unlinkSync);
