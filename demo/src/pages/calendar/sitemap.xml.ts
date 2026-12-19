import type { APIRoute } from 'astro';
import { sitemapXml, typo3Origin } from '../../lib/api';
import { calendarBase } from '../../lib/calendar';

// The sitemaps of the calendar site, its pages and the events of its record
// sitemap, on the demo's paths; never prerendered.
export const prerender = false;

export const GET: APIRoute = async ({ url }) => {
  const { status, xml } = await sitemapXml(typo3Origin + calendarBase, url.searchParams, url.origin);

  return status === 200
    ? new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=60' } })
    : new Response('Not found', { status });
};
