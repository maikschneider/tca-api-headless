import type { HeadlessImage } from '../api/schema';

export type Picture = {
  sources: { type: string; srcset: string }[];
  img: { src: string; width: number; height: number; alt: string };
};

/** A crop variant of an image as `<picture>`: the API processed every file, the frontend only picks. */
export function picture(image: HeadlessImage, variant?: string): Picture | null {
  const processed = variant === undefined
    ? image.variants.default ?? Object.values(image.variants)[0]
    : image.variants[variant];
  if (!processed) return null;

  return {
    sources: processed.sources.map((source) => ({
      type: `image/${source.format}`,
      srcset: source.srcset.map((candidate) => `${candidate.url} ${candidate.width}w`).join(', '),
    })),
    img: { src: processed.fallback.url, width: processed.fallback.width, height: processed.fallback.height, alt: image.metadata.alternative ?? '' },
  };
}
