// Social cards for pages without an authored image: the page title, set in the
// site's own fonts and colours, drawn as glyph outlines and rasterised at build
// time. Outlines instead of SVG text keep system fonts out, so every build of
// the same content gives the same bytes.
import { readFile } from 'node:fs/promises';
import * as fontkit from 'fontkit';
import sharp from 'sharp';
import { decompress } from 'wawoff2';
import type { Entry } from './content';
import { deployment, prefix } from './config';
import { t } from './i18n';
import { pageInk } from './inks';

export const card = { width: 1200, height: 630 };
const margin = 80;
const measure = card.width - 2 * margin;

interface Style { fonts: fontkit.Font[]; sizes: number[]; tracking: number; leading: number }
interface Box { width: number; lines: number; height: number }
export interface TextLayout { size: number; lines: { text: string; width: number }[] }

export const authoredImage = (entry: Entry): string | undefined => entry.page.og_image?.[0]?.publicUrl ?? undefined;
export const socialTitle = (entry: Entry): string => entry.page.og_title || entry.page.meta.schema.name;

/** The card's route below cards/, or undefined where an editor chose an image. */
export function cardName(entry: Entry): string | undefined {
  if (authoredImage(entry)) return undefined;
  return entry.output.slice(prefix.length).replace(/^\/|\/$/g, '') || 'index';
}
export const cardPath = (name: string) => `${prefix}/cards/${name}.png`;

let fonts: Promise<Record<'text' | 'display' | 'heavy' | 'wordmark' | 'mono', fontkit.Font[]>> | undefined;
const loadFonts = () => (fonts ??= (async () => {
  const open = async (file: string) => fontkit.create(Buffer.from(await decompress(await readFile(`src/fonts/${file}.woff2`)))) as fontkit.Font;
  const grotesk = await Promise.all(['schibsted-grotesk-latin', 'schibsted-grotesk-latin-ext'].map(open));
  const weight = (wght: number) => grotesk.map((font) => font.getVariation({ wght }));
  return { text: weight(400), display: weight(820), heavy: weight(850), wordmark: weight(800), mono: await Promise.all(['fragment-mono-latin', 'fragment-mono-latin-ext'].map(open)) };
})());

// Colours come from the documented tokens (light scheme; Kettenblatt's workshop palette).
let colours: Promise<Record<string, Oklch>> | undefined;
type Oklch = [number, number, number];
const loadColours = () => (colours ??= readFile('DESIGN.md', 'utf8').then((design) => {
  const block = design.split('\ncolors:\n')[1]?.split(/\n(?! )/)[0] ?? '';
  return Object.fromEntries([...block.matchAll(/^ {2}([\w-]+): "oklch\(([\d.]+) ([\d.]+) ([\d.]+)\)"$/gm)].map(([, name, l, c, h]) => [name, [Number(l), Number(c), Number(h)] as Oklch]));
}));

function hex([l, c, h]: Oklch): string {
  const a = c * Math.cos((h * Math.PI) / 180);
  const b = c * Math.sin((h * Math.PI) / 180);
  const lms = [l + 0.3963377774 * a + 0.2158037573 * b, l - 0.1055613458 * a - 0.0638541728 * b, l - 0.0894841775 * a - 1.291485548 * b].map((v) => v ** 3);
  const rgb = [
    4.0767416621 * lms[0] - 3.3077115913 * lms[1] + 0.2309699292 * lms[2],
    -1.2684380046 * lms[0] + 2.6097574011 * lms[1] - 0.3413193965 * lms[2],
    -0.0041960863 * lms[0] - 0.7034186147 * lms[1] + 1.707614701 * lms[2],
  ];
  return '#' + rgb.map((v) => Math.round(255 * Math.min(1, Math.max(0, v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055))).toString(16).padStart(2, '0')).join('');
}

// color-mix(in oklch, a share, b), as the colour bar's tints are defined.
function mix(a: Oklch, b: Oklch, share: number): Oklch {
  const turn = ((b[2] - a[2] + 540) % 360) - 180;
  return [a[0] * share + b[0] * (1 - share), a[1] * share + b[1] * (1 - share), a[2] + turn * (1 - share)];
}

function runs(text: string, fonts: fontkit.Font[]): { font: fontkit.Font; text: string }[] {
  const result: { font: fontkit.Font; text: string }[] = [];
  for (const char of text) {
    const font = fonts.find((candidate) => candidate.hasGlyphForCodePoint(char.codePointAt(0)!));
    if (!font) throw new Error(`The card fonts have no glyph for "${char}" (U+${char.codePointAt(0)!.toString(16).toUpperCase()})`);
    if (result.at(-1)?.font === font) result.at(-1)!.text += char;
    else result.push({ font, text: char });
  }
  return result;
}

function shape(text: string, style: Style, size: number, x = 0, y = 0): { width: number; d: string } {
  const outlines: string[] = [];
  let pen = 0;
  for (const run of runs(text, style.fonts)) {
    const scale = size / run.font.unitsPerEm;
    const { glyphs, positions } = run.font.layout(run.text);
    glyphs.forEach((glyph, index) => {
      outlines.push(glyph.path.scale(scale, -scale).translate(x + pen + positions[index].xOffset * scale, y - positions[index].yOffset * scale).toSVG());
      pen += positions[index].xAdvance * scale + style.tracking * size;
    });
  }
  return { width: text ? pen - style.tracking * size : 0, d: outlines.join('') };
}

const height = (style: Style, size: number, lines: number) => ((lines - 1) * style.leading + style.fonts[0].capHeight / style.fonts[0].unitsPerEm) * size;

function wrap(text: string, fits: (line: string) => boolean, breakWords: boolean): string[] | undefined {
  const lines: string[] = [];
  let line = '';
  for (const word of text.split(/\s+/).filter(Boolean)) {
    const candidate = line ? `${line} ${word}` : word;
    if (fits(candidate)) {
      line = candidate;
      continue;
    }
    if (line) lines.push(line);
    line = word;
    while (!fits(line)) {
      if (!breakWords) return undefined;
      const chars = Array.from(line);
      let cut = chars.length - 1;
      while (cut > 1 && !fits(chars.slice(0, cut).join(''))) cut--;
      lines.push(chars.slice(0, cut).join(''));
      line = chars.slice(cut).join('');
    }
  }
  if (line) lines.push(line);
  return lines;
}

/** The largest size at which the text fits the box; at the smallest, long words break and the last line ends in an ellipsis. */
export function fitText(text: string, style: Style, box: Box): TextLayout {
  const widthAt = (size: number) => (line: string) => shape(line, style, size).width;
  const layout = (size: number, lines: string[]): TextLayout => ({ size, lines: lines.map((line) => ({ text: line, width: widthAt(size)(line) })) });
  for (const size of style.sizes) {
    const lines = wrap(text, (line) => widthAt(size)(line) <= box.width, false);
    if (lines && lines.length <= box.lines && height(style, size, lines.length) <= box.height) return layout(size, lines);
  }
  const size = style.sizes.at(-1)!;
  const fits = (line: string) => widthAt(size)(line) <= box.width;
  const lines = wrap(text, fits, true) ?? [];
  if (lines.length > box.lines) {
    let last = lines[box.lines - 1];
    while (last && !fits(`${last}…`)) last = Array.from(last).slice(0, -1).join('').trimEnd();
    lines.splice(box.lines - 1, Infinity, `${last}…`);
  }
  return layout(size, lines);
}

/** Every text of the card, as laid out (exposed for overflow tests). */
export async function cardLayout(entry: Entry) {
  const font = await loadFonts();
  const specimen = entry.site === 'kettenblatt';
  const sizes = [120, 112, 104, 96, 88, 80, 72, 64];
  const title: Style = specimen ? { fonts: font.heavy, sizes, tracking: 0.02, leading: 1.02 } : { fonts: font.display, sizes, tracking: -0.038, leading: 1.02 };
  const address: Style = { fonts: font.mono, sizes: [26, 24, 22, 20], tracking: 0, leading: 1 };
  const wordmark: Style = { fonts: font.wordmark, sizes: [36, 32, 28], tracking: -0.02, leading: 1 };
  const label: Style = { fonts: font.text, sizes: [26, 24, 22], tracking: 0, leading: 1 };
  const text = specimen ? socialTitle(entry).toLocaleUpperCase(entry.language) : socialTitle(entry);
  const url = new URL(entry.output, deployment);
  const markWidth = specimen ? 0 : 60;
  const line = { width: measure, lines: 1, height: card.height };
  return {
    specimen,
    markWidth,
    styles: { title, address, wordmark, label },
    title: fitText(text, title, { width: measure, lines: 3, height: 250 }),
    address: fitText(url.host + url.pathname, address, line),
    wordmark: fitText(entry.navigation.title ?? '', wordmark, { ...line, width: measure - markWidth }),
    // Kettenblatt is made up; its cards say so, as its pages do.
    label: specimen ? fitText(t(entry.language).specimen, label, line) : undefined,
  };
}

export async function cardSvg(entry: Entry): Promise<string> {
  const colour = await loadColours();
  const tone = (name: string) => {
    const value = colour[name];
    if (!value) throw new Error(`DESIGN.md defines no colour "${name}"`);
    return value;
  };
  const layout = await cardLayout(entry);
  const ink = pageInk(entry) ?? 'blue';
  const palette = layout.specimen
    ? { ground: tone('workshop-ground'), text: tone('workshop-paper'), soft: tone('workshop-soft'), accent: tone('workshop-brass'), brand: tone('workshop-brass') }
    : { ground: tone('paper'), text: tone('ink'), soft: tone('ink-soft'), accent: ink === 'key' ? tone('ink') : tone(`${ink}-fill`), brand: tone('ink') };
  const parts: string[] = [`<rect width="${card.width}" height="${card.height}" fill="${hex(palette.ground)}"/>`];

  if (!layout.specimen) {
    // The colour control strip of the masthead: solid inks, then tints of the first four.
    const swatches = ['cyan-fill', 'magenta-fill', 'yellow-fill', 'ink', 'blue-fill', 'green-fill'].map(tone);
    const strip = [...swatches, ...swatches.slice(0, 4).map((swatch) => mix(swatch, palette.ground, 0.4))];
    const gap = 3;
    const width = (card.width - gap * (strip.length - 1)) / strip.length;
    strip.forEach((swatch, index) => parts.push(`<rect x="${(index * (width + gap)).toFixed(2)}" width="${width.toFixed(2)}" height="14" fill="${hex(swatch)}"/>`));
    // The registration mark in proof red, as in the wordmark.
    parts.push(`<g transform="translate(${margin} 78) scale(2)" fill="none" stroke="${hex(tone('proof-red'))}" stroke-width="1.5"><circle cx="12" cy="12" r="6.5"/><path d="M12 1.5v21M1.5 12h21"/><circle cx="12" cy="12" r="2.25" fill="${hex(tone('proof-red'))}" stroke="none"/></g>`);
  }
  const draw = (text: TextLayout, style: Style, colour: Oklch, x: number, baseline: number) => text.lines.forEach((line, index) => parts.push(`<path fill="${hex(colour)}" d="${shape(line.text, style, text.size, x, baseline + index * style.leading * text.size).d}"/>`));
  draw(layout.wordmark, layout.styles.wordmark, palette.brand, margin + layout.markWidth, 116);
  if (layout.label) draw(layout.label, layout.styles.label, palette.soft, margin, 158);

  const { title } = layout;
  const lastBaseline = card.height - 150;
  const firstBaseline = lastBaseline - (title.lines.length - 1) * layout.styles.title.leading * title.size;
  const capTop = firstBaseline - height(layout.styles.title, title.size, 1);
  parts.push(`<rect x="${margin}" y="${(capTop - 52).toFixed(2)}" width="120" height="12" fill="${hex(palette.accent)}"/>`);
  draw(title, layout.styles.title, palette.text, margin, firstBaseline);
  draw(layout.address, layout.styles.address, palette.soft, margin, card.height - 72);
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${card.width}" height="${card.height}" viewBox="0 0 ${card.width} ${card.height}">${parts.join('')}</svg>`;
}

export async function renderCard(entry: Entry): Promise<Uint8Array<ArrayBuffer>> {
  return new Uint8Array(await sharp(Buffer.from(await cardSvg(entry))).png({ compressionLevel: 9, adaptiveFiltering: false }).toBuffer());
}
