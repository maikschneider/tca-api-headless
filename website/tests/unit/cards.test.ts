import { describe, expect, test } from 'bun:test';
import sharp from 'sharp';
import { card, cardLayout, cardName, cardPath, renderCard } from '../../src/lib/cards';
import { prefix, type Language, type Site } from '../../src/lib/config';
import type { Entry } from '../../src/lib/content';

const entry = (site: Site, language: Language, path: string, title: string, image?: string) => ({
  site,
  language,
  output: `${prefix}/${path}`,
  page: { uid: 1, title, og_title: '', og_image: image ? [{ publicUrl: image }] : [], meta: { schema: { name: title } } },
  navigation: { uid: 0, title: site === 'website' ? 'tca-api-headless' : 'Kettenblatt', children: [] },
}) as unknown as Entry;

describe('social cards', () => {
  test('only pages without an authored image get one', () => {
    expect(cardName(entry('website', 'en', 'features/media/', 'Images', `${prefix}/fileadmin/media.jpg`))).toBeUndefined();
    expect(cardName(entry('website', 'en', '', 'tca-api-headless'))).toBe('index');
    expect(cardName(entry('website', 'de', 'de/vertrag/', 'Vertrag'))).toBe('de/vertrag');
    expect(cardName(entry('kettenblatt', 'de', 'kettenblatt/de/besuch/', 'Besuch'))).toBe('kettenblatt/de/besuch');
    expect(cardPath('de/vertrag')).toBe(`${prefix}/cards/de/vertrag.png`);
  });

  // The longest titles of both sites, then titles no editor should write.
  const titles: [Site, Language, string][] = [
    ['website', 'en', 'Images, media and files'],
    ['website', 'de', 'Bilder, Medien und Dateien'],
    ['website', 'de', 'Erweiterungspunkte'],
    ['kettenblatt', 'en', 'Book a repair'],
    ['kettenblatt', 'de', 'Reparatur buchen'],
    ['website', 'de', 'Seiten, Regionen, Inhalte, Navigation, Übersetzungen, Links, Bilder, Formulare, Login, Suche und Sitemaps'],
    ['website', 'de', 'Donaudampfschifffahrtsgesellschaftskapitänsmützenabzeichenherstellerverband'],
    ['kettenblatt', 'de', 'Lastenradreparaturterminvereinbarungsformular für Übersetzungen'],
  ];
  // Only a word too long for the smallest size breaks inside.
  const breaks = new Set(['Donaudampfschifffahrtsgesellschaftskapitänsmützenabzeichenherstellerverband', 'Lastenradreparaturterminvereinbarungsformular für Übersetzungen']);
  for (const [site, language, title] of titles) {
    test(`${site}/${language} "${title}" stays inside the card`, async () => {
      const page = entry(site, language, `${language}/x/`, title);
      const layout = await cardLayout(page);
      expect(layout.title.lines.length).toBeGreaterThan(0);
      expect(layout.title.lines.length).toBeLessThanOrEqual(3);
      for (const text of [layout.title, layout.address, layout.wordmark, ...(layout.label ? [layout.label] : [])]) {
        for (const line of text.lines) expect(line.width).toBeLessThanOrEqual(card.width - 160);
      }
      const set = layout.title.lines.map((line) => line.text).join(breaks.has(title) ? '' : ' ');
      const expected = site === 'kettenblatt' ? title.toLocaleUpperCase(language) : title;
      if (set.endsWith('…')) expect(expected.startsWith(set.slice(0, -1))).toBe(true);
      else expect(set).toBe(expected);

      // Nothing is drawn into the side margins (below the colour strip).
      const { data, info } = await sharp(await renderCard(page)).raw().toBuffer({ resolveWithObject: true });
      const ground = data.subarray(info.width * 20 * info.channels, info.width * 20 * info.channels + info.channels).join();
      const inked: number[] = [];
      for (let y = 20; y < info.height; y++) {
        for (const x of [...Array(70).keys()].flatMap((offset) => [offset, info.width - 1 - offset])) {
          const pixel = (y * info.width + x) * info.channels;
          if (data.subarray(pixel, pixel + info.channels).join() !== ground) inked.push(x);
        }
      }
      expect(inked).toEqual([]);
    });
  }

  test('a title too long for three lines ends in an ellipsis', async () => {
    const layout = await cardLayout(entry('website', 'en', 'x/', 'word '.repeat(60).trim()));
    expect(layout.title.lines).toHaveLength(3);
    expect(layout.title.lines[2].text.endsWith('…')).toBe(true);
  });

  test('renders a 1200 × 630 PNG, the same bytes every time, per language', async () => {
    const en = await renderCard(entry('website', 'en', 'contract/', 'Contract'));
    const metadata = await sharp(en).metadata();
    expect([metadata.format, metadata.width, metadata.height]).toEqual(['png', 1200, 630]);
    expect(Buffer.from(await renderCard(entry('website', 'en', 'contract/', 'Contract'))).equals(Buffer.from(en))).toBe(true);
    expect(Buffer.from(await renderCard(entry('website', 'de', 'de/vertrag/', 'Vertrag'))).equals(Buffer.from(en))).toBe(false);
  });

  test('a character the fonts lack fails the build instead of rendering a box', async () => {
    await expect(cardLayout(entry('website', 'en', 'x/', 'Tokyo 東京'))).rejects.toThrow('no glyph for "東"');
  });
});
