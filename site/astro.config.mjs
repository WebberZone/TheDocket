import { defineConfig } from 'astro/config';

export default defineConfig({
    site: 'https://thedocket.uk',
    output: 'static',
    build: {
        format: 'directory',
    },
});
