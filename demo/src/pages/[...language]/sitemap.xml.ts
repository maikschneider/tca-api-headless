import type { APIRoute } from 'astro';
import { type Language, languages, sitemapXml, typo3Origin } from '../../lib/api';

// The sitemap.xml of each language (/sitemap.xml, /de/sitemap.xml) that the
// sitemap index links to, from the XML of the API; never prerendered.
export const prerender = false;

export const GET: APIRoute = async ({ params, url }) => {
  const prefix = params.language === undefined ? '' : `/${params.language}`;
  const language = (Object.keys(languages) as Language[]).find((candidate) => languages[candidate].prefix === prefix);
  if (language === undefined) {
    return new Response('Not found', { status: 404 });
  }
  const { status, xml } = await sitemapXml(typo3Origin + languages[language].prefix, url.searchParams, url.origin);

  return status === 200
    ? new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=60' } })
    : new Response('Not found', { status });
};
