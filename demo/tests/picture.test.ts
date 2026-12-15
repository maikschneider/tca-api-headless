import { expect, test } from 'bun:test';
import type { HeadlessImage } from '../src/api/schema';
import { picture } from '../src/lib/picture';

const hero = {
  fallback: { url: 'https://cms.example.org/hero.jpg', width: 640, height: 320 },
  sources: [{ format: 'webp' as const, srcset: [{ url: 'https://cms.example.org/hero.webp', width: 640 }] }],
};
const image: HeadlessImage = {
  uid: 1, name: 'hero.jpg', extension: 'jpg', publicUrl: hero.fallback.url,
  mimeType: 'image/jpeg', fileSize: 1,
  metadata: { title: null, alternative: 'Hero', description: null, copyright: null },
  variants: { hero },
  media: null,
};

test('renders the first available crop when there is no default variant', () => {
  expect(picture(image)).toEqual({
    sources: [{ type: 'image/webp', srcset: 'https://cms.example.org/hero.webp 640w' }],
    img: { src: hero.fallback.url, width: 640, height: 320, alt: 'Hero' },
  });
  expect(picture(image, 'missing')).toBeNull();
  expect(picture({ ...image, variants: {} })).toBeNull();
});
