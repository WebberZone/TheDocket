import { getCollection } from 'astro:content';

export const sections = [
    'Getting started',
    'Saving',
    'Reading',
    'Organizing',
    'Connections',
    'Your data',
    'Running Docket',
    'Reference',
] as const;

/** Every article, in reading order: by section, then by its place in it. */
export async function sortedDocs() {
    return (await getCollection('docs')).sort(
        (a, b) => sections.indexOf(a.data.section) - sections.indexOf(b.data.section) || a.data.order - b.data.order,
    );
}
