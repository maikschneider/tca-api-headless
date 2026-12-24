import type { ImageMetadata } from 'astro';
import type { HeadlessContentFallbackRead, HeadlessContentRead, HeadlessImage } from '../api/schema';
import { prefix } from './config';

const images = import.meta.glob<{ default: ImageMetadata }>('../assets/**/*.{jpg,jpeg,png,webp,avif}', { eager: true });

export function imageSource(href: string): ImageMetadata {
  const key = '../assets/' + decodeURIComponent(href.slice(prefix.length + 1));
  const image = images[key]?.default;
  if (!image) throw new Error(`No localized image ${href}`);
  return image;
}

export function figures(content: HeadlessContentRead | HeadlessContentFallbackRead): HeadlessImage[] {
  if (content.CType === 'textmedia') return content.assets ?? [];
  if (content.CType === 'textpic' || content.CType === 'image') return content.image ?? [];
  return [];
}
