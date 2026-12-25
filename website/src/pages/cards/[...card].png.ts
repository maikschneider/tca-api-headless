import type { APIRoute, GetStaticPaths } from 'astro';
import { loadBuild, type Entry } from '../../lib/content';
import { cardName, renderCard } from '../../lib/cards';

// One social card per page without an authored image.
export const getStaticPaths = (async () => {
  const { entries } = await loadBuild();
  return entries.flatMap((entry) => {
    const card = cardName(entry);
    return card ? [{ params: { card }, props: { entry } }] : [];
  });
}) satisfies GetStaticPaths;

export const GET: APIRoute<{ entry: Entry }> = async ({ props }) => new Response(await renderCard(props.entry), { headers: { 'Content-Type': 'image/png' } });
