import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';

// Built from the pages themselves and the docs collection, so a new page or
// doc appears here without anyone remembering to add it.
const pages = Object.keys(import.meta.glob('./**/*.astro'))
    .filter((file) => !file.includes('['))
    .map((file) => file.replace(/^\./, '').replace(/(\/index)?\.astro$/, '') + '/');

export const GET: APIRoute = async ({ site }) => {
    const docs = (await getCollection('docs'))
        .sort((a, b) => a.data.order - b.data.order)
        .map((entry) => `/docs/${entry.id}/`);

    const urls = [...new Set([...pages.sort(), ...docs])]
        .map((path) => `    <url>\n        <loc>${new URL(path, site).href}</loc>\n    </url>`)
        .join('\n');

    return new Response(
        `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls}\n</urlset>\n`,
        { headers: { 'Content-Type': 'application/xml; charset=utf-8' } },
    );
};
